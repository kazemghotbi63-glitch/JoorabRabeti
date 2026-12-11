<?php
/* Customer-facing marketer application and referral dashboard. */
$__bp = [__DIR__ . '/../sock-b2b/config/bootstrap.php', __DIR__ . '/../config/bootstrap.php'];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';

if (!is_customer_logged_in()) {
    $incomingReferral = strtoupper(trim((string)($_GET['ref'] ?? '')));
    if ($incomingReferral !== '' && preg_match('/^[A-Z0-9]{6,24}$/', $incomingReferral)) {
        $_SESSION['pending_marketer_ref'] = $incomingReferral;
    }
    $_SESSION['flash_error'] = 'برای درخواست همکاری ابتدا وارد حساب مشتری خود شوید؛ کد معرف شما حفظ شده است.';
    header('Location: /');
    exit;
}
$db = db();
$userId = (int)$_SESSION['customer_id'];
$h = static function ($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$error = '';
$success = '';
$prefillCode = strtoupper(trim((string)($_GET['ref'] ?? $_SESSION['pending_marketer_ref'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['do'] ?? '') === 'request_withdrawal') {
    verify_csrf();
    $amountRaw = strtr(trim((string)($_POST['amount'] ?? '')), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٬'=>'',','=>'']);
    $amount = filter_var($amountRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $iban = strtoupper(preg_replace('/\s+/', '', (string)($_POST['iban'] ?? '')) ?? '');
    $holder = trim((string)($_POST['account_holder'] ?? ''));
    try {
        if ($amount < 1 || !preg_match('/^IR\d{24}$/', $iban) || $holder === '' || mb_strlen($holder) > 150) {
            throw new InvalidArgumentException('مبلغ، شماره شبای ۲۶ کاراکتری و نام صاحب حساب را صحیح وارد کنید.');
        }
        $db->beginTransaction();
        $lock = $db->prepare("SELECT status FROM marketer_profiles WHERE user_id=? FOR UPDATE");
        $lock->execute([$userId]);
        if ($lock->fetchColumn() !== 'active') throw new RuntimeException('فقط بازاریاب فعال می‌تواند درخواست برداشت ثبت کند.');
        $balanceStmt = $db->prepare("SELECT COALESCE(SUM(CASE WHEN entry_type IN ('commission_credit','manual_adjustment') THEN amount ELSE -amount END),0) FROM marketer_wallet_entries WHERE marketer_id=?");
        $balanceStmt->execute([$userId]);
        $balance = (int)$balanceStmt->fetchColumn();
        $reservedStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM marketer_withdrawal_requests WHERE marketer_id=? AND status IN ('pending','approved')");
        $reservedStmt->execute([$userId]);
        $available = $balance - (int)$reservedStmt->fetchColumn();
        if ($amount > $available) throw new RuntimeException('موجودی قابل برداشت کافی نیست. مانده قابل درخواست: ' . number_format(max(0, $available)) . ' تومان.');
        $db->prepare("INSERT INTO marketer_withdrawal_requests (marketer_id,amount,iban,account_holder) VALUES (?,?,?,?)")
            ->execute([$userId,$amount,$iban,$holder]);
        $requestId = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO audit_logs (user_id,action,entity,entity_id,ip) VALUES (?, 'marketer.withdrawal.requested', 'marketer_withdrawal', ?, ?)")
            ->execute([$userId,$requestId,(string)($_SERVER['REMOTE_ADDR'] ?? '')]);
        $db->commit();
        $success = 'درخواست برداشت ثبت شد و پس از بررسی مدیر در صف پرداخت قرار می‌گیرد.';
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $error = $e instanceof InvalidArgumentException || $e instanceof RuntimeException ? $e->getMessage() : 'ثبت درخواست برداشت انجام نشد.';
        if (!($e instanceof InvalidArgumentException || $e instanceof RuntimeException)) error_log('[marketer-withdrawal] ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['do'] ?? '') === 'apply') {
    verify_csrf();
    $referral = strtoupper(trim((string)($_POST['referral_code'] ?? '')));
    if ($referral !== '' && !preg_match('/^[A-Z0-9]{6,24}$/', $referral)) {
        $error = 'کد معرف معتبر نیست.';
    } else {
        try {
            $db->beginTransaction();
            $exists = $db->prepare("SELECT user_id FROM marketer_profiles WHERE user_id=? FOR UPDATE");
            $exists->execute([$userId]);
            if ($exists->fetchColumn()) throw new RuntimeException('برای حساب شما قبلاً درخواست بازاریابی ثبت شده است.');
            $parentId = null;
            if ($referral !== '') {
                $parent = $db->prepare("SELECT user_id FROM marketer_profiles WHERE referral_code=? AND status='active' LIMIT 1 FOR UPDATE");
                $parent->execute([$referral]);
                $parentId = $parent->fetchColumn();
                if (!$parentId || (int)$parentId === $userId) throw new RuntimeException('کد معرف پیدا نشد یا فعال نیست.');
                $parentId = (int)$parentId;
            }
            $code = 'RB' . strtoupper(bin2hex(random_bytes(6)));
            $insert = $db->prepare("INSERT INTO marketer_profiles (user_id, referral_code, parent_marketer_id, status) VALUES (?, ?, ?, 'pending')");
            $insert->execute([$userId, $code, $parentId]);
            $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip) VALUES (?, 'marketer.application.created', 'marketer', ?, ?)")
                ->execute([$userId, $userId, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
            $db->commit();
            unset($_SESSION['pending_marketer_ref']);
            $success = 'درخواست همکاری ثبت شد و پس از تأیید مدیر فعال می‌شود.';
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'ثبت درخواست انجام نشد. لطفاً دوباره تلاش کنید.';
            if (!($e instanceof RuntimeException)) error_log('[marketer-application] ' . $e->getMessage());
        }
    }
}
$stmt = $db->prepare("SELECT mp.*, parent.full_name AS parent_name FROM marketer_profiles mp LEFT JOIN marketer_profiles pp ON pp.user_id=mp.parent_marketer_id LEFT JOIN users parent ON parent.id=pp.user_id WHERE mp.user_id=? LIMIT 1");
$stmt->execute([$userId]);
$profile = $stmt->fetch();
$children = [];
if ($profile) {
    $stmt = $db->prepare("SELECT u.full_name, u.mobile, mp.status, mp.created_at FROM marketer_profiles mp JOIN users u ON u.id=mp.user_id WHERE mp.parent_marketer_id=? ORDER BY mp.created_at DESC LIMIT 100");
    $stmt->execute([$userId]);
    $children = $stmt->fetchAll();
}
$walletBalance = 0;
$availableBalance = 0;
$withdrawals = [];
if ($profile) {
    $balanceStmt = $db->prepare("SELECT COALESCE(SUM(CASE WHEN entry_type IN ('commission_credit','manual_adjustment') THEN amount ELSE -amount END),0) FROM marketer_wallet_entries WHERE marketer_id=?");
    $balanceStmt->execute([$userId]);
    $walletBalance = (int)$balanceStmt->fetchColumn();
    $reservedStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM marketer_withdrawal_requests WHERE marketer_id=? AND status IN ('pending','approved')");
    $reservedStmt->execute([$userId]);
    $availableBalance = max(0, $walletBalance - (int)$reservedStmt->fetchColumn());
    $historyStmt = $db->prepare("SELECT id,amount,status,requested_at,paid_at,admin_note,payment_reference FROM marketer_withdrawal_requests WHERE marketer_id=? ORDER BY id DESC LIMIT 10");
    $historyStmt->execute([$userId]);
    $withdrawals = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
}
$pageTitle = 'دعوت به همکاری';
$activeMenu = '';
ob_start();
?>
<main class="container" style="max-width:980px;margin:36px auto;padding:0 16px;direction:rtl">
  <header style="margin-bottom:22px"><p style="color:#9a7842;font-weight:800">همکاری با رابطی</p><h1>دعوت به همکاری و بازاریابی</h1><p>با فروش واقعی محصولات رابطی پورسانت دریافت کنید. عضویت افراد جدید به‌تنهایی هیچ پورسانتی ندارد.</p></header>
  <?php if($error!==''): ?><div role="alert" style="padding:12px;background:#fff0ed;border-radius:12px;color:#963c31"><?= $h($error) ?></div><?php endif; ?>
  <?php if($success!==''): ?><div role="status" style="padding:12px;background:#edf8f0;border-radius:12px;color:#236b40"><?= $h($success) ?></div><?php endif; ?>
  <?php if(!$profile): ?>
    <section style="padding:22px;border:1px solid #e8dfd1;border-radius:18px;background:#fff">
      <h2>درخواست عضویت در شبکه فروش</h2><p>اگر از طرف بازاریاب دیگری دعوت شده‌اید، کد معرف او را وارد کنید. در غیر این صورت این قسمت را خالی بگذارید.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="apply">
        <label for="referral_code">کد معرف (اختیاری)</label>
        <input id="referral_code" name="referral_code" value="<?= $h($prefillCode) ?>" maxlength="24" autocomplete="off" style="display:block;width:100%;max-width:360px;padding:13px;border:1px solid #d8d0c4;border-radius:10px;margin:8px 0 16px">
        <button type="submit" style="padding:13px 22px;border:0;border-radius:11px;background:#9a7842;color:#fff;font-weight:800">ثبت درخواست همکاری</button>
      </form>
    </section>
  <?php else: ?>
    <section style="padding:22px;border:1px solid #e8dfd1;border-radius:18px;background:#fff;margin-bottom:18px">
      <h2>وضعیت همکاری: <?= $h(['pending'=>'در انتظار تأیید مدیر','active'=>'فعال','suspended'=>'معلق','closed'=>'بسته'][$profile['status']] ?? $profile['status']) ?></h2>
      <p>معرف بالادست: <?= $h($profile['parent_name'] ?: 'بدون معرف') ?></p>
      <p>کد اختصاصی شما: <strong dir="ltr"><?= $h($profile['referral_code']) ?></strong></p>
      <?php if($profile['status']==='active'): ?>
        <p><a href="/marketer/order" style="display:inline-flex;align-items:center;gap:8px;padding:12px 18px;border-radius:11px;background:#9a7842;color:#fff;text-decoration:none;font-weight:800">ثبت سفارش برای مشتری</a></p>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px">
          <div>
            <label for="sales-link">پیوند معرفی برای خرید مشتری</label>
            <input id="sales-link" readonly value="<?= $h(SITE_URL . '/referral?code=' . rawurlencode($profile['referral_code'])) ?>" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin:8px 0">
            <button type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('sales-link').value)" style="padding:10px 16px;border:0;border-radius:10px;background:#9a7842;color:#fff">کپی لینک خرید</button>
          </div>
          <div>
            <label for="invite-link">پیوند دعوت دستیار / بازاریاب</label>
            <input id="invite-link" readonly value="<?= $h(SITE_URL . '/marketer?ref=' . rawurlencode($profile['referral_code'])) ?>" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin:8px 0">
            <button type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('invite-link').value)" style="padding:10px 16px;border:0;border-radius:10px;background:#9a7842;color:#fff">کپی لینک همکاری</button>
          </div>
        </div>
        <p>خرید مشتری از لینک اول به نام شما ثبت می‌شود. ثبت‌نام بازاریاب از لینک دوم فقط ساختار زیرمجموعه را مشخص می‌کند و بابت عضوگیری پورسانتی پرداخت نمی‌شود.</p>
      <?php else: ?><p>پس از تأیید مدیر، امکان دعوت زیرمجموعه و معرفی خرید فعال می‌شود.</p><?php endif; ?>
    </section>
    <?php if($profile['status']==='active'): ?>
    <section style="padding:22px;border:1px solid #e8dfd1;border-radius:18px;background:#fff;margin-bottom:18px">
      <h2>کیف پول و درخواست برداشت</h2>
      <p>موجودی دفترکل: <strong><?= number_format($walletBalance) ?> تومان</strong> — قابل درخواست: <strong><?= number_format($availableBalance) ?> تومان</strong></p>
      <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;align-items:end">
        <?= csrf_field() ?><input type="hidden" name="do" value="request_withdrawal">
        <label>مبلغ برداشت (تومان)<input name="amount" required inputmode="numeric" min="1" max="<?= (int)$availableBalance ?>" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
        <label>شماره شبا (IR...)<input name="iban" required maxlength="26" dir="ltr" placeholder="IR000000000000000000000000" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
        <label>نام صاحب حساب<input name="account_holder" required maxlength="150" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
        <button type="submit" style="padding:12px 18px;border:0;border-radius:10px;background:#9a7842;color:#fff;font-weight:800">ثبت درخواست برداشت</button>
      </form>
      <p style="font-size:12px;color:#786d5d">درخواست‌های در انتظار و تأییدشده از موجودی قابل درخواست کسر می‌شوند. پرداخت نهایی فقط پس از ثبت سند پرداخت توسط مدیر انجام می‌شود.</p>
      <div style="overflow:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th>شماره</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ</th><th>پیگیری</th></tr></thead><tbody>
      <?php foreach($withdrawals as $w): ?><tr><td>#<?= (int)$w['id'] ?></td><td><?= number_format((int)$w['amount']) ?></td><td><?= $h(['pending'=>'در انتظار بررسی','approved'=>'تأیید شده','rejected'=>'رد شده','paid'=>'پرداخت شده'][$w['status']] ?? $w['status']) ?></td><td><?= $h($w['requested_at']) ?></td><td><?= $h($w['payment_reference'] ?: $w['admin_note'] ?: '—') ?></td></tr><?php endforeach; ?>
      <?php if(!$withdrawals): ?><tr><td colspan="5">هنوز درخواست برداشتی ثبت نشده است.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
    <section style="padding:22px;border:1px solid #e8dfd1;border-radius:18px;background:#fff">
      <h2>زیرمجموعه‌های مستقیم (<?= count($children) ?>)</h2>
      <div style="overflow:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th>نام</th><th>موبایل</th><th>وضعیت</th></tr></thead><tbody>
      <?php foreach($children as $child): ?><tr><td><?= $h($child['full_name']) ?></td><td dir="ltr"><?= $h($child['mobile']) ?></td><td><?= $h(['pending'=>'در انتظار','active'=>'فعال','suspended'=>'معلق','closed'=>'بسته'][$child['status']] ?? $child['status']) ?></td></tr><?php endforeach; ?>
      <?php if(!$children): ?><tr><td colspan="3">هنوز زیرمجموعه‌ای ثبت نشده است.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
  <?php endif; ?>
</main>
<?php
$pageContent = ob_get_clean();
$styles = <<<'STYLE'
<style>
.marketer-wrap{max-width:980px;margin:32px auto;padding:0 16px;direction:rtl}
.marketer-head{margin-bottom:22px}.marketer-head p:first-child{color:#9a7842;font-weight:800}
.marketer-panel{padding:22px;border:1px solid #e8dfd1;border-radius:18px;background:#fff;margin-bottom:18px;box-shadow:0 12px 35px rgba(67,50,24,.04)}
.marketer-panel h2{margin-top:0}.marketer-input{display:block;width:100%;max-width:420px;padding:13px;border:1px solid #d8d0c4;border-radius:10px;margin:8px 0 16px;font:inherit}
.marketer-btn{padding:12px 20px;border:0;border-radius:11px;background:#9a7842;color:#fff;font:inherit;font-weight:800;cursor:pointer}
.marketer-alert{padding:12px;border-radius:12px;margin-bottom:14px}.marketer-error{background:#fff0ed;color:#963c31}.marketer-success{background:#edf8f0;color:#236b40}
.marketer-table{width:100%;border-collapse:collapse;min-width:420px}.marketer-table th,.marketer-table td{padding:11px;border-bottom:1px solid #eee7dc;text-align:right}
@media(max-width:600px){.marketer-wrap{margin:18px auto}.marketer-panel{padding:16px;border-radius:14px}.marketer-head h1{font-size:23px}}
</style>
STYLE;
$content = $styles . $pageContent;
require ROOT_PATH . '/views/layouts/main.php';
