<?php
/* Sales network administration: marketer approvals, immutable commission plans and ledger visibility. */
$__bp = [__DIR__ . '/../../sock-b2b/config/bootstrap.php', __DIR__ . '/../../config/bootstrap.php'];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_admin();

$db = db();
$adminId = (int)($_SESSION['admin_id'] ?? 0);
$h = static function ($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['do'] ?? '');
    try {
        if ($action === 'change_status') {
            $marketerId = (int)($_POST['marketer_id'] ?? 0);
            $newStatus = (string)($_POST['status'] ?? '');
            if ($marketerId < 1 || !in_array($newStatus, ['active', 'suspended', 'closed'], true)) {
                throw new InvalidArgumentException('درخواست تغییر وضعیت معتبر نیست.');
            }
            $stmt = $db->prepare("UPDATE marketer_profiles SET status = ?, approved_by = ?, approved_at = CASE WHEN ? = 'active' THEN NOW() ELSE approved_at END, updated_at = NOW() WHERE user_id = ?");
            $stmt->execute([$newStatus, $adminId, $newStatus, $marketerId]);
            if ($stmt->rowCount() < 1) throw new RuntimeException('بازاریاب موردنظر پیدا نشد یا تغییری اعمال نشد.');
            $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip) VALUES (?, ?, 'marketer', ?, ?)")
                ->execute([$adminId, 'marketer.status.' . $newStatus, $marketerId, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
            $success = 'وضعیت بازاریاب به‌روزرسانی شد.';
        } elseif ($action === 'create_plan') {
            $title = trim((string)($_POST['title'] ?? ''));
            $rawRates = $_POST['rates'] ?? [];
            if ($title === '' || mb_strlen($title, 'UTF-8') > 120) throw new InvalidArgumentException('عنوان طرح باید بین ۱ تا ۱۲۰ نویسه باشد.');
            if (!is_array($rawRates) || count($rawRates) > 10) throw new InvalidArgumentException('حداکثر ۱۰ سطح پورسانت قابل تعریف است.');
            $rates = [];
            $sum = 0;
            foreach ($rawRates as $level => $rawRate) {
                $level = (int)$level;
                $rawRate = trim((string)$rawRate);
                if ($level < 1 || $level > 10 || !preg_match('/^(?:[0-4](?:\.\d{1,2})?|5(?:\.0{1,2})?)$/', $rawRate)) {
                    throw new InvalidArgumentException('نرخ هر سطح باید عددی بین صفر تا پنج درصد با حداکثر دو رقم اعشار باشد.');
                }
                $parts = explode('.', $rawRate, 2);
                $rate = ((int)$parts[0] * 100) + (int)str_pad($parts[1] ?? '0', 2, '0');
                if ($rate > 500) throw new InvalidArgumentException('سهم هر سطح نمی‌تواند بیش از ۵ درصد باشد.');
                if ($rate > 0) { $rates[$level] = $rate; $sum += $rate; }
            }
            if ($sum > 500) throw new InvalidArgumentException('مجموع سهم تمام سطوح بالادستی نباید از ۵ درصد بیشتر شود.');
            $db->beginTransaction();
            $version = (int)$db->query("SELECT COALESCE(MAX(version_no), 0) + 1 FROM commission_plans FOR UPDATE")->fetchColumn();
            $db->exec("UPDATE commission_plans SET status = 'retired' WHERE status = 'active'");
            $insert = $db->prepare("INSERT INTO commission_plans (version_no, title, direct_rate_bps, upline_cap_bps, status, effective_from, created_by) VALUES (?, ?, 500, 500, 'active', NOW(), ?)");
            $insert->execute([$version, $title, $adminId]);
            $planId = (int)$db->lastInsertId();
            $levelInsert = $db->prepare("INSERT INTO commission_plan_levels (plan_id, level_no, rate_bps, is_active) VALUES (?, ?, ?, 1)");
            foreach ($rates as $level => $rate) $levelInsert->execute([$planId, $level, $rate]);
            $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip) VALUES (?, 'commission_plan.activated', 'commission_plan', ?, ?)")
                ->execute([$adminId, $planId, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
            $db->commit();
            $success = 'طرح پورسانت نسخه ' . $version . ' فعال شد. سفارش‌های قبلی به نسخه قبلی خود متصل می‌مانند.';
        } elseif ($action === 'withdrawal_action') {
            $requestId = (int)($_POST['request_id'] ?? 0);
            $decision = (string)($_POST['decision'] ?? '');
            $note = trim((string)($_POST['admin_note'] ?? ''));
            $reference = trim((string)($_POST['payment_reference'] ?? ''));
            if ($requestId < 1 || !in_array($decision, ['approve','reject','pay'], true)) {
                throw new InvalidArgumentException('عملیات درخواست برداشت معتبر نیست.');
            }
            $db->beginTransaction();
            $lock = $db->prepare("SELECT * FROM marketer_withdrawal_requests WHERE id=? FOR UPDATE");
            $lock->execute([$requestId]);
            $request = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$request) throw new RuntimeException('درخواست برداشت پیدا نشد.');
            if ($decision === 'approve' || $decision === 'reject') {
                if ($request['status'] !== 'pending') throw new RuntimeException('فقط درخواست در انتظار بررسی قابل تصمیم‌گیری است.');
                if ($decision === 'approve') {
                    $balanceStmt = $db->prepare("SELECT COALESCE(SUM(CASE WHEN entry_type IN ('commission_credit','manual_adjustment') THEN amount ELSE -amount END),0) FROM marketer_wallet_entries WHERE marketer_id=?");
                    $balanceStmt->execute([(int)$request['marketer_id']]);
                    $balance = (int)$balanceStmt->fetchColumn();
                    $reservedStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM marketer_withdrawal_requests WHERE marketer_id=? AND status IN ('pending','approved')");
                    $reservedStmt->execute([(int)$request['marketer_id']]);
                    if ($balance < (int)$reservedStmt->fetchColumn()) throw new RuntimeException('موجودی دفترکل برای پوشش درخواست‌های رزروشده کافی نیست.');
                    $newStatus = 'approved';
                } else {
                    $newStatus = 'rejected';
                }
                $db->prepare("UPDATE marketer_withdrawal_requests SET status=?,admin_note=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?")
                    ->execute([$newStatus,$note !== '' ? $note : null,$adminId,$requestId]);
            } else {
                if ($request['status'] !== 'approved') throw new RuntimeException('پرداخت فقط برای درخواست تأییدشده مجاز است.');
                if ($reference === '' || mb_strlen($reference) > 120) throw new InvalidArgumentException('شماره سند یا پیگیری پرداخت الزامی است.');
                $balanceStmt = $db->prepare("SELECT COALESCE(SUM(CASE WHEN entry_type IN ('commission_credit','manual_adjustment') THEN amount ELSE -amount END),0) FROM marketer_wallet_entries WHERE marketer_id=?");
                $balanceStmt->execute([(int)$request['marketer_id']]);
                $balance = (int)$balanceStmt->fetchColumn();
                $reservedStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM marketer_withdrawal_requests WHERE marketer_id=? AND status IN ('pending','approved') AND id<>?");
                $reservedStmt->execute([(int)$request['marketer_id'],$requestId]);
                $availableForPayment = $balance - (int)$reservedStmt->fetchColumn();
                if ($availableForPayment < (int)$request['amount']) throw new RuntimeException('پس از کسر سایر درخواست‌های رزروشده، موجودی کافی برای پرداخت وجود ندارد.');
                $db->prepare("INSERT INTO marketer_wallet_entries (marketer_id,entry_type,amount,idempotency_key,description,created_by) VALUES (?,'withdrawal_debit',?,?,?,?)")
                    ->execute([(int)$request['marketer_id'],(int)$request['amount'],'withdrawal:' . $requestId . ':debit','تسویه درخواست برداشت #' . $requestId,$adminId]);
                $db->prepare("UPDATE marketer_withdrawal_requests SET status='paid',payment_reference=?,admin_note=?,paid_by=?,paid_at=NOW(),reviewed_by=?,reviewed_at=COALESCE(reviewed_at,NOW()) WHERE id=?")
                    ->execute([$reference,$note !== '' ? $note : null,$adminId,$adminId,$requestId]);
            }
            $db->prepare("INSERT INTO audit_logs (user_id,action,entity,entity_id,ip) VALUES (?, ?, 'marketer_withdrawal', ?, ?)")
                ->execute([$adminId,'marketer.withdrawal.' . ($decision === 'pay' ? 'paid' : $decision),$requestId,(string)($_SERVER['REMOTE_ADDR'] ?? '')]);
            $db->commit();
            $success = $decision === 'pay' ? 'پرداخت برداشت ثبت و از دفترکل کسر شد.' : ($decision === 'approve' ? 'درخواست برداشت تأیید شد.' : 'درخواست برداشت رد شد.');
        } else {
            throw new InvalidArgumentException('عملیات ناشناخته است.');
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $error = $e instanceof InvalidArgumentException || $e instanceof RuntimeException
            ? $e->getMessage() : 'عملیات انجام نشد؛ جزئیات در گزارش خطای سرور ثبت شد.';
        if (!($e instanceof InvalidArgumentException || $e instanceof RuntimeException)) error_log('[sales-network-admin] ' . $e->getMessage());
    }
}

$stats = $db->query("SELECT COUNT(*) total, SUM(status='pending') pending, SUM(status='active') active, SUM(status='suspended') suspended FROM marketer_profiles")->fetch() ?: [];
$marketers = $db->query("
    SELECT mp.user_id, mp.referral_code, mp.profile_type, mp.parent_marketer_id, mp.status, mp.created_at,
           u.full_name, u.mobile, parent.full_name AS parent_name,
           COALESCE(w.balance,0) AS wallet_balance
    FROM marketer_profiles mp
    JOIN users u ON u.id=mp.user_id
    LEFT JOIN marketer_profiles p ON p.user_id=mp.parent_marketer_id
    LEFT JOIN users parent ON parent.id=p.user_id
    LEFT JOIN (
        SELECT marketer_id,
          SUM(CASE WHEN entry_type IN ('commission_credit','manual_adjustment') THEN amount ELSE -amount END) balance
        FROM marketer_wallet_entries GROUP BY marketer_id
    ) w ON w.marketer_id=mp.user_id
    ORDER BY FIELD(mp.status,'pending','active','suspended','closed'), mp.created_at DESC
    LIMIT 200
")->fetchAll();
$activePlan = $db->query("SELECT * FROM commission_plans WHERE status='active' ORDER BY version_no DESC LIMIT 1")->fetch();
$planLevels = [];
if ($activePlan) {
    $stmt = $db->prepare("SELECT level_no, rate_bps FROM commission_plan_levels WHERE plan_id=? AND is_active=1 ORDER BY level_no");
    $stmt->execute([(int)$activePlan['id']]);
    $planLevels = $stmt->fetchAll();
}
$commissions = $db->query("
    SELECT sc.id, sc.order_id, sc.marketer_id, sc.level_no, sc.eligible_base_amount, sc.rate_bps, sc.amount, sc.status, sc.created_at,
           u.full_name, o.order_number
    FROM sales_commissions sc
    JOIN users u ON u.id=sc.marketer_id
    JOIN orders o ON o.id=sc.order_id
    ORDER BY sc.id DESC LIMIT 50
")->fetchAll();

$withdrawals = $db->query("
    SELECT wr.*, u.full_name, u.mobile
    FROM marketer_withdrawal_requests wr
    JOIN users u ON u.id=wr.marketer_id
    ORDER BY FIELD(wr.status,'pending','approved','rejected','paid'), wr.requested_at DESC
    LIMIT 100
")->fetchAll(PDO::FETCH_ASSOC);
$labels = ['pending'=>'در انتظار تأیید','active'=>'فعال','suspended'=>'معلق','closed'=>'بسته'];
$activeMenu = 'sales-network';
$pageTitle = 'شبکه فروش و بازاریابان';
ob_start();
?>
<div class="admin-page-intro">
  <div><span class="admin-kicker">بازاریابی و فروش همکاران</span><h1>شبکه فروش</h1><p>مدیریت بازاریاب‌ها، دعوت زیرمجموعه، طرح پورسانت و سوابق مالی.</p></div>
</div>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= $h($error) ?></div><?php endif; ?>
<?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?= $h($success) ?></div><?php endif; ?>
<div class="stat-cards">
  <div class="stat-card"><div class="stat-card-label">کل بازاریابان</div><div class="num"><?= number_format((int)($stats['total']??0)) ?></div></div>
  <div class="stat-card"><div class="stat-card-label">در انتظار تأیید</div><div class="num"><?= number_format((int)($stats['pending']??0)) ?></div></div>
  <div class="stat-card"><div class="stat-card-label">فعال</div><div class="num"><?= number_format((int)($stats['active']??0)) ?></div></div>
  <div class="stat-card"><div class="stat-card-label">معلق</div><div class="num"><?= number_format((int)($stats['suspended']??0)) ?></div></div>
</div>
<section class="admin-card rbt-u-mt-20px-f4v9hz">
  <h2>طرح پورسانت فعال</h2>
  <?php if ($activePlan): ?>
    <p><strong><?= $h($activePlan['title']) ?></strong> — نسخه <?= (int)$activePlan['version_no'] ?> | بازاریاب مستقیم: ۵٪ | سقف کل سطوح بالادستی: ۵٪ | سقف کل شبکه: ۱۰٪</p>
    <p>سطوح فعال:
      <?php if ($planLevels): foreach ($planLevels as $level): ?><span class="st-badge st-quoted">سطح <?= (int)$level['level_no'] ?>: <?= number_format((int)$level['rate_bps']/100, 2) ?>٪</span> <?php endforeach; else: ?>بدون پورسانت بالادستی<?php endif; ?>
    </p>
  <?php else: ?><p>هنوز طرح پورسانت فعالی وجود ندارد. تا زمان فعال‌سازی طرح، هیچ پورسانت خودکاری محاسبه نمی‌شود.</p><?php endif; ?>
  <details class="rbt-u-mt-14px-1bzpq1k"><summary class="rbt-u-cursor-pointer-fw-800-1nindxd">تعریف و فعال‌سازی نسخه جدید طرح پورسانت</summary>
    <form class="rbt-u-mt-14px-1bzpq1k" method="post">
      <?= csrf_field() ?><input type="hidden" name="do" value="create_plan">
      <label>عنوان طرح <input class="form-control" name="title" maxlength="120" required placeholder="مثلاً طرح فروش زمستان ۱۴۰۵"></label>
      <p class="admin-muted">درصد هر سطح را به‌صورت درصد وارد کنید؛ مجموع سطوح بالادستی حداکثر ۵٪ است. فعال‌سازی، نسخه قبلی را بازنشسته می‌کند اما سوابق سفارش‌ها و پورسانت‌های قبلی تغییر نمی‌کند.</p>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px">
      <?php for($level=1;$level<=10;$level++): ?>
        <label>سطح <?= $level ?> (%)
          <input class="form-control" type="number" name="rates[<?= $level ?>]" min="0" max="5" step="0.01" value="0" inputmode="decimal">
        </label>
      <?php endfor; ?>
      </div>
      <button class="btn btn-primary rbt-u-mt-12px-jm24uy" type="submit">فعال‌سازی نسخه جدید</button>
    </form>
  </details>
</section>
<section class="admin-card rbt-u-mt-20px-f4v9hz">
  <h2>بازاریابان و ساختار زیرمجموعه</h2>
  <p class="admin-muted">تأیید عضویت فقط دسترسی بازاریابی را فعال می‌کند؛ عضوگیری به‌تنهایی پورسانت ندارد.</p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>همکار</th><th>نوع همکاری</th><th>موبایل</th><th>کد معرفی</th><th>معرف بالادست</th><th>کیف پول (تومان)</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
  <?php foreach($marketers as $m): ?><tr>
    <td><?= $h($m['full_name']) ?> <small>#<?= (int)$m['user_id'] ?></small></td><td><?= $m['profile_type'] === 'assistant' ? 'دستیار بازاریاب' : 'بازاریاب' ?></td><td dir="ltr"><?= $h($m['mobile']) ?></td><td dir="ltr"><?= $h($m['referral_code']) ?></td><td><?= $h($m['parent_name'] ?: '—') ?></td><td><?= $m['profile_type'] === 'assistant' ? '—' : number_format((int)$m['wallet_balance']) ?></td><td><?= $h($labels[$m['status']] ?? $m['status']) ?></td>
    <td><form method="post" style="display:flex;gap:6px;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="do" value="change_status"><input type="hidden" name="marketer_id" value="<?= (int)$m['user_id'] ?>">
      <?php if($m['status']==='pending' || $m['status']==='suspended'): ?><button class="btn btn-primary" name="status" value="active" type="submit">تأیید / فعال</button><?php endif; ?>
      <?php if($m['status']==='active'): ?><button class="btn btn-secondary" name="status" value="suspended" type="submit">تعلیق</button><?php endif; ?>
      <?php if($m['status']!=='closed'): ?><button class="btn btn-secondary" name="status" value="closed" type="submit">بستن</button><?php endif; ?>
    </form></td>
  </tr><?php endforeach; ?>
  <?php if(!$marketers): ?><tr><td colspan="7">هنوز درخواست بازاریابی ثبت نشده است.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="admin-card rbt-u-mt-20px-f4v9hz">
  <h2>درخواست‌های برداشت و تسویه کیف پول</h2>
  <p class="admin-muted">تأیید درخواست فقط مبلغ را رزرو می‌کند؛ کسر از دفترکل فقط هنگام ثبت شماره سند پرداخت انجام می‌شود.</p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>بازاریاب</th><th>مبلغ</th><th>شبا</th><th>صاحب حساب</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
  <?php foreach($withdrawals as $w): ?><tr>
    <td><?= $h($w['full_name']) ?> <small>#<?= (int)$w['marketer_id'] ?></small><br><small><?= $h($w['mobile']) ?></small></td>
    <td><?= number_format((int)$w['amount']) ?> تومان</td><td dir="ltr"><?= $h($w['iban']) ?></td><td><?= $h($w['account_holder']) ?></td>
    <td><?= $h(['pending'=>'در انتظار بررسی','approved'=>'تأییدشده / آماده پرداخت','rejected'=>'ردشده','paid'=>'پرداخت‌شده'][$w['status']] ?? $w['status']) ?></td>
    <td>
      <?php if($w['status']==='pending'): ?>
        <form method="post" style="display:grid;gap:5px;min-width:180px"><?= csrf_field() ?><input type="hidden" name="do" value="withdrawal_action"><input type="hidden" name="request_id" value="<?= (int)$w['id'] ?>"><input name="admin_note" maxlength="500" placeholder="یادداشت (اختیاری)" class="form-control"><button class="btn btn-primary" name="decision" value="approve">تأیید</button><button class="btn btn-secondary" name="decision" value="reject">رد</button></form>
      <?php elseif($w['status']==='approved'): ?>
        <form method="post" style="display:grid;gap:5px;min-width:180px"><?= csrf_field() ?><input type="hidden" name="do" value="withdrawal_action"><input type="hidden" name="request_id" value="<?= (int)$w['id'] ?>"><input name="payment_reference" required maxlength="120" placeholder="شماره سند / پیگیری" class="form-control"><input name="admin_note" maxlength="500" placeholder="یادداشت (اختیاری)" class="form-control"><button class="btn btn-primary" name="decision" value="pay">ثبت پرداخت و کسر از کیف پول</button></form>
      <?php else: ?><?= $h($w['payment_reference'] ?: '—') ?><?php endif; ?>
    </td>
  </tr><?php endforeach; ?>
  <?php if(!$withdrawals): ?><tr><td colspan="6">درخواستی برای برداشت ثبت نشده است.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="admin-card rbt-u-mt-20px-f4v9hz">
  <h2>آخرین ریزپورسانت‌ها</h2><p class="admin-muted">این جدول فقط ردیف‌های ثبت‌شده را نمایش می‌دهد؛ تا زمان اتصال چرخه سفارش و تسویه، محاسبه/پرداخت خودکار فعال نیست.</p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>سفارش</th><th>بازاریاب</th><th>سطح</th><th>مبنای محاسبه</th><th>نرخ</th><th>مبلغ</th><th>وضعیت</th></tr></thead><tbody>
  <?php foreach($commissions as $c): ?><tr><td><?= $h($c['order_number']) ?></td><td><?= $h($c['full_name']) ?></td><td><?= (int)$c['level_no']===0?'مستقیم':'سطح '.(int)$c['level_no'] ?></td><td><?= number_format((int)$c['eligible_base_amount']) ?></td><td><?= number_format((int)$c['rate_bps']/100,2) ?>٪</td><td><?= number_format((int)$c['amount']) ?></td><td><?= $h($c['status']) ?></td></tr><?php endforeach; ?>
  <?php if(!$commissions): ?><tr><td colspan="7">هنوز پورسانتی ثبت نشده است.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
