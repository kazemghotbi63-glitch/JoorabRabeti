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
    SELECT mp.user_id, mp.referral_code, mp.parent_marketer_id, mp.status, mp.created_at,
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
<section class="admin-card" style="margin-top:20px">
  <h2>طرح پورسانت فعال</h2>
  <?php if ($activePlan): ?>
    <p><strong><?= $h($activePlan['title']) ?></strong> — نسخه <?= (int)$activePlan['version_no'] ?> | بازاریاب مستقیم: ۵٪ | سقف کل سطوح بالادستی: ۵٪ | سقف کل شبکه: ۱۰٪</p>
    <p>سطوح فعال:
      <?php if ($planLevels): foreach ($planLevels as $level): ?><span class="st-badge st-quoted">سطح <?= (int)$level['level_no'] ?>: <?= number_format((int)$level['rate_bps']/100, 2) ?>٪</span> <?php endforeach; else: ?>بدون پورسانت بالادستی<?php endif; ?>
    </p>
  <?php else: ?><p>هنوز طرح پورسانت فعالی وجود ندارد. تا زمان فعال‌سازی طرح، هیچ پورسانت خودکاری محاسبه نمی‌شود.</p><?php endif; ?>
  <details style="margin-top:14px"><summary style="cursor:pointer;font-weight:800">تعریف و فعال‌سازی نسخه جدید طرح پورسانت</summary>
    <form method="post" style="margin-top:14px">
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
      <button class="btn btn-primary" type="submit" style="margin-top:12px">فعال‌سازی نسخه جدید</button>
    </form>
  </details>
</section>
<section class="admin-card" style="margin-top:20px">
  <h2>بازاریابان و ساختار زیرمجموعه</h2>
  <p class="admin-muted">تأیید عضویت فقط دسترسی بازاریابی را فعال می‌کند؛ عضوگیری به‌تنهایی پورسانت ندارد.</p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>بازاریاب</th><th>موبایل</th><th>کد معرف</th><th>معرف بالادست</th><th>کیف پول (تومان)</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
  <?php foreach($marketers as $m): ?><tr>
    <td><?= $h($m['full_name']) ?> <small>#<?= (int)$m['user_id'] ?></small></td><td dir="ltr"><?= $h($m['mobile']) ?></td><td dir="ltr"><?= $h($m['referral_code']) ?></td><td><?= $h($m['parent_name'] ?: '—') ?></td><td><?= number_format((int)$m['wallet_balance']) ?></td><td><?= $h($labels[$m['status']] ?? $m['status']) ?></td>
    <td><form method="post" style="display:flex;gap:6px;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="do" value="change_status"><input type="hidden" name="marketer_id" value="<?= (int)$m['user_id'] ?>">
      <?php if($m['status']==='pending' || $m['status']==='suspended'): ?><button class="btn btn-primary" name="status" value="active" type="submit">تأیید / فعال</button><?php endif; ?>
      <?php if($m['status']==='active'): ?><button class="btn btn-secondary" name="status" value="suspended" type="submit">تعلیق</button><?php endif; ?>
      <?php if($m['status']!=='closed'): ?><button class="btn btn-secondary" name="status" value="closed" type="submit">بستن</button><?php endif; ?>
    </form></td>
  </tr><?php endforeach; ?>
  <?php if(!$marketers): ?><tr><td colspan="7">هنوز درخواست بازاریابی ثبت نشده است.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="admin-card" style="margin-top:20px">
  <h2>آخرین ریزپورسانت‌ها</h2><p class="admin-muted">این جدول فقط ردیف‌های ثبت‌شده را نمایش می‌دهد؛ تا زمان اتصال چرخه سفارش و تسویه، محاسبه/پرداخت خودکار فعال نیست.</p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>سفارش</th><th>بازاریاب</th><th>سطح</th><th>مبنای محاسبه</th><th>نرخ</th><th>مبلغ</th><th>وضعیت</th></tr></thead><tbody>
  <?php foreach($commissions as $c): ?><tr><td><?= $h($c['order_number']) ?></td><td><?= $h($c['full_name']) ?></td><td><?= (int)$c['level_no']===0?'مستقیم':'سطح '.(int)$c['level_no'] ?></td><td><?= number_format((int)$c['eligible_base_amount']) ?></td><td><?= number_format((int)$c['rate_bps']/100,2) ?>٪</td><td><?= number_format((int)$c['amount']) ?></td><td><?= $h($c['status']) ?></td></tr><?php endforeach; ?>
  <?php if(!$commissions): ?><tr><td colspan="7">هنوز پورسانتی ثبت نشده است.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
