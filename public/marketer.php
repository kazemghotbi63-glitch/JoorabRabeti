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
    $incomingType = (string)($_GET['type'] ?? 'marketer');
    $_SESSION['pending_marketer_type'] = in_array($incomingType, ['marketer', 'assistant'], true) ? $incomingType : 'marketer';
    $_SESSION['flash_error'] = 'برای همکاری، ابتدا وارد حساب خود شوید؛ کد معرفی و نوع همکاری شما حفظ شده است.';
    header('Location: /contact?cooperation=1');
    exit;
}
$db = db();
$userId = (int)$_SESSION['customer_id'];
$h = static function ($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$error = '';
$success = '';
$prefillCode = strtoupper(trim((string)($_GET['ref'] ?? $_SESSION['pending_marketer_ref'] ?? '')));
$requestedProfileType = (string)($_GET['type'] ?? $_SESSION['pending_marketer_type'] ?? 'marketer');
if (!in_array($requestedProfileType, ['marketer', 'assistant'], true)) $requestedProfileType = 'marketer';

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
        $lock = $db->prepare("SELECT status,profile_type FROM marketer_profiles WHERE user_id=? FOR UPDATE");
        $lock->execute([$userId]);
        $lockedProfile = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$lockedProfile || $lockedProfile['status'] !== 'active' || $lockedProfile['profile_type'] !== 'marketer') {
            throw new RuntimeException('درخواست برداشت فقط برای بازاریاب فعال مجاز است؛ دستیار از کیف پول بازاریاب اصلی استفاده نمی‌کند.');
        }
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
    $profileType = (string)($_POST['profile_type'] ?? $requestedProfileType);
    if (!in_array($profileType, ['marketer', 'assistant'], true)) $profileType = 'marketer';
    $requestedProfileType = $profileType;
    $prefillCode = $referral;
    if (($profileType === 'assistant' && $referral === '') || ($referral !== '' && !preg_match('/^[A-Z0-9]{6,24}$/', $referral))) {
        $error = $profileType === 'assistant' ? 'دستیار بازاریاب باید با کد دعوت یک بازاریاب فعال ثبت‌نام کند.' : 'کد معرف معتبر نیست.';
    } else {
        try {
            $db->beginTransaction();
            $exists = $db->prepare("SELECT user_id FROM marketer_profiles WHERE user_id=? FOR UPDATE");
            $exists->execute([$userId]);
            if ($exists->fetchColumn()) throw new RuntimeException('برای حساب شما قبلاً درخواست بازاریابی ثبت شده است.');
            $parentId = null;
            if ($referral !== '') {
                $parent = $db->prepare("SELECT user_id FROM marketer_profiles WHERE referral_code=? AND status='active' AND profile_type='marketer' LIMIT 1 FOR UPDATE");
                $parent->execute([$referral]);
                $parentId = $parent->fetchColumn();
                if (!$parentId || (int)$parentId === $userId) throw new RuntimeException('کد معرف پیدا نشد یا فعال نیست.');
                $parentId = (int)$parentId;
            }
            $code = 'RB' . strtoupper(bin2hex(random_bytes(6)));
            $insert = $db->prepare("INSERT INTO marketer_profiles (user_id, referral_code, profile_type, parent_marketer_id, status) VALUES (?, ?, ?, ?, 'pending')");
            $insert->execute([$userId, $code, $profileType, $parentId]);
            $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip) VALUES (?, 'marketer.application.created', 'marketer', ?, ?)")
                ->execute([$userId, $userId, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
            $db->commit();
            unset($_SESSION['pending_marketer_ref'], $_SESSION['pending_marketer_type']);
            $success = $profileType === 'assistant'
                ? 'درخواست همکاری به‌عنوان دستیار بازاریاب ثبت شد و پس از تأیید مدیر فعال می‌شود.'
                : 'درخواست همکاری به‌عنوان بازاریاب ثبت شد و پس از تأیید مدیر فعال می‌شود.';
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
    $stmt = $db->prepare("SELECT u.full_name, u.mobile, mp.profile_type, mp.status, mp.created_at FROM marketer_profiles mp JOIN users u ON u.id=mp.user_id WHERE mp.parent_marketer_id=? ORDER BY mp.created_at DESC LIMIT 100");
    $stmt->execute([$userId]);
    $children = $stmt->fetchAll();
}
$walletBalance = 0;
$availableBalance = 0;
$withdrawals = [];
$orders = [];
if ($profile && $profile['status'] === 'active') {
    if ($profile['profile_type'] === 'assistant') {
        $orderStmt = $db->prepare("
            SELECT o.order_number, o.status, o.total, o.created_at, o.commission_plan_id,
                   buyer.full_name AS buyer_name,
                   (SELECT operator.full_name FROM users operator WHERE operator.id=o.entered_by_marketer_id LIMIT 1) AS operator_name,
                   (SELECT i.status FROM invoices i WHERE i.order_id=o.id ORDER BY i.id DESC LIMIT 1) AS payment_status,
                   (SELECT i.paid_total FROM invoices i WHERE i.order_id=o.id ORDER BY i.id DESC LIMIT 1) AS paid_total
            FROM orders o
            JOIN users buyer ON buyer.id=o.user_id
            WHERE o.entered_by_marketer_id=? AND o.sales_marketer_id=?
            ORDER BY o.created_at DESC
            LIMIT 50
        ");
        $orderStmt->execute([$userId, (int)$profile['parent_marketer_id']]);
    } else {
        $orderStmt = $db->prepare("
            SELECT o.order_number, o.status, o.total, o.created_at, o.commission_plan_id,
                   buyer.full_name AS buyer_name,
                   (SELECT operator.full_name FROM users operator WHERE operator.id=o.entered_by_marketer_id LIMIT 1) AS operator_name,
                   (SELECT i.status FROM invoices i WHERE i.order_id=o.id ORDER BY i.id DESC LIMIT 1) AS payment_status,
                   (SELECT i.paid_total FROM invoices i WHERE i.order_id=o.id ORDER BY i.id DESC LIMIT 1) AS paid_total,
                   (SELECT COALESCE(SUM(sc.amount),0) FROM sales_commissions sc WHERE sc.order_id=o.id AND sc.marketer_id=?) AS marketer_commission
            FROM orders o
            JOIN users buyer ON buyer.id=o.user_id
            WHERE EXISTS (
                SELECT 1 FROM order_sales_network_snapshots os
                WHERE os.order_id=o.id AND os.marketer_id=?
            )
            ORDER BY o.created_at DESC
            LIMIT 50
        ");
        $orderStmt->execute([$userId, $userId]);
    }
    $orders = $orderStmt->fetchAll(PDO::FETCH_ASSOC);
}
$orderStatusLabels = [
    'awaiting_payment' => 'در انتظار پرداخت',
    'pending_review' => 'در انتظار بررسی مالی',
    'processing' => 'در حال آماده‌سازی',
    'ready_to_ship' => 'آماده ارسال',
    'shipped' => 'ارسال‌شده',
    'shipped-pik' => 'تحویل به پیک',
    'shipped-post' => 'تحویل به پست',
    'shipped-tipax' => 'تحویل به تیپاکس',
    'shipped-barbari' => 'تحویل به باربری',
    'delivered' => 'تحویل‌شده',
    'cancelled' => 'لغوشده',
    'expired' => 'منقضی‌شده',
];
$paymentStatusLabels = [
    'unpaid' => 'پرداخت‌نشده',
    'partial' => 'پرداخت ناقص',
    'paid' => 'پرداخت کامل',
    'void' => 'باطل‌شده',
    'pending' => 'در انتظار تأیید',
    'rejected' => 'ردشده',
];

if ($profile && $profile['profile_type'] === 'marketer') {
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
      <h2>درخواست همکاری با رابطی</h2><p>بازاریاب می‌تواند با یا بدون معرف درخواست همکاری بدهد؛ دستیار بازاریاب فقط با کد دعوت بازاریاب فعال ثبت‌نام می‌کند.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="apply">
        <label for="profile_type">نوع همکاری</label>
        <select id="profile_type" name="profile_type" required style="display:block;width:100%;max-width:360px;padding:13px;border:1px solid #d8d0c4;border-radius:10px;margin:8px 0 16px">
          <option value="marketer" <?= $requestedProfileType === 'marketer' ? 'selected' : '' ?>>بازاریاب</option>
          <option value="assistant" <?= $requestedProfileType === 'assistant' ? 'selected' : '' ?>>دستیار بازاریاب</option>
        </select>
        <label for="referral_code">کد معرفی / دعوت <?= $requestedProfileType === 'assistant' ? '(الزامی)' : '(اختیاری)' ?></label>
        <input id="referral_code" name="referral_code" value="<?= $h($prefillCode) ?>" maxlength="24" autocomplete="off" style="display:block;width:100%;max-width:360px;padding:13px;border:1px solid #d8d0c4;border-radius:10px;margin:8px 0 16px">
        <button type="submit" style="padding:13px 22px;border:0;border-radius:11px;background:#9a7842;color:#fff;font-weight:800">ثبت درخواست همکاری</button>
      </form>
    </section>
  <?php else: ?>
    <section style="padding:22px;border:1px solid #e8dfd1;border-radius:18px;background:#fff;margin-bottom:18px">
      <h2>وضعیت همکاری: <?= $h(['pending'=>'در انتظار تأیید مدیر','active'=>'فعال','suspended'=>'معلق','closed'=>'بسته'][$profile['status']] ?? $profile['status']) ?> — <?= $profile['profile_type'] === 'assistant' ? 'دستیار بازاریاب' : 'بازاریاب' ?></h2>
      <p>بازاریاب اصلی / معرف: <?= $h($profile['parent_name'] ?: 'بدون معرف') ?></p>
      <?php if ($profile['profile_type'] === 'marketer'): ?><p>کد اختصاصی شما: <strong dir="ltr"><?= $h($profile['referral_code']) ?></strong></p><?php endif; ?>
      <?php if($profile['status']==='active'): ?>
        <p><a href="/marketer/order" style="display:inline-flex;align-items:center;gap:8px;padding:12px 18px;border-radius:11px;background:#9a7842;color:#fff;text-decoration:none;font-weight:800">ثبت سفارش برای مشتری</a></p>
        <?php if ($profile['profile_type'] === 'marketer'): ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px">
          <div>
            <label for="sales-link">پیوند معرفی برای خرید مشتری</label>
            <input id="sales-link" readonly value="<?= $h(SITE_URL . '/referral?code=' . rawurlencode($profile['referral_code'])) ?>" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin:8px 0">
            <button type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('sales-link').value)" style="padding:10px 16px;border:0;border-radius:10px;background:#9a7842;color:#fff">کپی لینک خرید</button>
          </div>
          <div>
            <label for="assistant-invite-link">پیوند دعوت دستیار بازاریاب</label>
            <input id="assistant-invite-link" readonly value="<?= $h(SITE_URL . '/marketer?ref=' . rawurlencode($profile['referral_code']) . '&type=assistant') ?>" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin:8px 0">
            <button type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('assistant-invite-link').value)" style="padding:10px 16px;border:0;border-radius:10px;background:#9a7842;color:#fff">کپی لینک دعوت دستیار</button>
          </div>
          <div>
            <label for="marketer-invite-link">پیوند دعوت بازاریاب زیرمجموعه</label>
            <input id="marketer-invite-link" readonly value="<?= $h(SITE_URL . '/marketer?ref=' . rawurlencode($profile['referral_code']) . '&type=marketer') ?>" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin:8px 0">
            <button type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('marketer-invite-link').value)" style="padding:10px 16px;border:0;border-radius:10px;background:#9a7842;color:#fff">کپی لینک دعوت بازاریاب</button>
          </div>
        </div>
        <p>خرید مشتری از لینک معرفی به نام شما ثبت می‌شود. دستیار فقط سفارش را از طرف شما ثبت می‌کند؛ پورسانت مستقیم به حساب بازاریاب اصلی تعلق می‌گیرد و بابت عضوگیری پورسانتی پرداخت نمی‌شود.</p>
        <?php else: ?>
          <p>دسترسی دستیار محدود به ثبت سفارش برای مشتری است. پورسانت فروش به بازاریاب اصلی منتسب می‌شود و دستیار امکان برداشت یا دعوت زیرمجموعه ندارد.</p>
        <?php endif; ?>
      <?php else: ?><p>پس از تأیید مدیر، امکانات متناسب با نقش همکاری فعال می‌شود.</p><?php endif; ?>
    </section>
    <?php if($profile['status']==='active'): ?>
    <section style="padding:22px;border:1px solid #e8dfd1;border-radius:18px;background:#fff;margin-bottom:18px">
      <h2><?= $profile['profile_type'] === 'assistant' ? 'سفارش‌هایی که ثبت کرده‌اید' : 'سفارش‌های منتسب به شبکه فروش شما' ?></h2>
      <p>در این فهرست، دستیار فقط سفارش‌های ثبت‌شده توسط خودش و بازاریاب سفارش‌های منتسب به زنجیره فروش خودش را می‌بیند.</p>
      <div style="overflow:auto">
        <table style="width:100%;border-collapse:collapse;min-width:760px">
          <thead><tr><th>شماره سفارش</th><th>مشتری</th><th>ثبت‌کننده</th><th>مبلغ (تومان)</th><th>وضعیت سفارش</th><th>پرداخت</th><th>پورسانت</th><th>تاریخ</th></tr></thead>
          <tbody>
          <?php foreach($orders as $order): ?>
            <tr>
              <td dir="ltr"><?= $h($order['order_number']) ?></td>
              <td><?= $h($order['buyer_name']) ?></td>
              <td><?= $h($order['operator_name'] ?? '—') ?></td>
              <td><?= number_format((int)$order['total']) ?></td>
              <td><?= $h($orderStatusLabels[$order['status']] ?? $order['status']) ?></td>
              <td><?= $h($paymentStatusLabels[$order['payment_status'] ?? ''] ?? 'ثبت‌نشده') ?></td>
              <td>
                <?php if ($profile['profile_type'] === 'assistant'): ?>
                  —
                <?php elseif ((int)$order['commission_plan_id'] < 1): ?>
                  <small>طرح پورسانت فعال نبود</small>
                <?php elseif ((int)($order['marketer_commission'] ?? 0) > 0): ?>
                  <?= number_format((int)$order['marketer_commission']) ?>
                <?php else: ?>
                  <small>پس از تحویل و پرداخت کامل</small>
                <?php endif; ?>
              </td>
              <td><?= $h(to_jalali((string)$order['created_at'], true)) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$orders): ?><tr><td colspan="8">هنوز سفارشی برای نمایش وجود ندارد.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
    <?php endif; ?>
    <?php if($profile['status']==='active' && $profile['profile_type'] === 'marketer'): ?>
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
      <?php foreach($withdrawals as $w): ?><tr><td>#<?= (int)$w['id'] ?></td><td><?= number_format((int)$w['amount']) ?></td><td><?= $h(['pending'=>'در انتظار بررسی','approved'=>'تأیید شده','rejected'=>'رد شده','paid'=>'پرداخت شده'][$w['status']] ?? $w['status']) ?></td><td><?= $h(to_jalali((string)$w['requested_at'], true)) ?></td><td><?= $h($w['payment_reference'] ?: $w['admin_note'] ?: '—') ?></td></tr><?php endforeach; ?>
      <?php if(!$withdrawals): ?><tr><td colspan="5">هنوز درخواست برداشتی ثبت نشده است.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
    <?php if ($profile['profile_type'] === 'marketer'): ?>
    <section style="padding:22px;border:1px solid #e8dfd1;border-radius:18px;background:#fff">
      <h2>زیرمجموعه‌های مستقیم (<?= count($children) ?>)</h2>
      <div style="overflow:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th>نام</th><th>موبایل</th><th>وضعیت</th></tr></thead><tbody>
      <?php foreach($children as $child): ?><tr><td><?= $h($child['full_name']) ?></td><td dir="ltr"><?= $h($child['mobile']) ?></td><td><?= $child['profile_type'] === 'assistant' ? 'دستیار' : 'بازاریاب' ?> — <?= $h(['pending'=>'در انتظار','active'=>'فعال','suspended'=>'معلق','closed'=>'بسته'][$child['status']] ?? $child['status']) ?></td></tr><?php endforeach; ?>
      <?php if(!$children): ?><tr><td colspan="3">هنوز زیرمجموعه‌ای ثبت نشده است.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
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
