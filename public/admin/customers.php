<?php
declare(strict_types=1);

/* Bootstrap (local + host) */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        break;
    }
}
unset($__bp, $__b);

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';

require_admin();

$db = db();
/* باز کردن صفحه مشتریان، اعلان‌های فعلی را دیده‌شده علامت می‌زند؛ وضعیت تأیید تغییر نمی‌کند. */
try {
    $seenCustomerId = (int)$db->query("SELECT COALESCE(MAX(id), 0) FROM companies")->fetchColumn();
    $_SESSION['admin_seen_customer_id'] = max(
        (int)($_SESSION['admin_seen_customer_id'] ?? 0),
        $seenCustomerId
    );
} catch (Throwable $e) {
    error_log('[admin-customers-seen] ' . $e->getMessage());
}
$newCustomerCount = 0;
try {
    $seenStmt = $db->prepare("SELECT value FROM settings WHERE `key` = ? LIMIT 1");
    $seenStmt->execute(['admin.customers_last_seen_at']);
    $lastSeenAt = (string)($seenStmt->fetchColumn() ?: '1970-01-01 00:00:00');
    $countStmt = $db->prepare("SELECT COUNT(*) FROM users WHERE role = 'customer' AND created_at > ?");
    $countStmt->execute([$lastSeenAt]);
    $newCustomerCount = (int)$countStmt->fetchColumn();
} catch (Throwable $e) {
    error_log('[admin/customers] unread customer count failed: ' . $e->getMessage());
}
$adminId = (int)$_SESSION['admin_id'];
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

$groupLabels = [
    'regular' => 'عادی',
    'bronze'  => 'برنزی',
    'silver'  => 'نقره‌ای',
    'gold'    => 'طلایی',
];

$statusLabels = [
    'pending' => 'در انتظار تأیید',
    'active' => 'فعال',
    'suspended' => 'معلق',
    'rejected' => 'رد شده',
];
$groupBadges = [
    'regular' => '#e0e0e0',
    'bronze' => '#cd7f32',
    'silver' => '#a8a8a8',
    'gold' => '#d4af37',
];

/* ─── عملیات مدیریتی ─── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string)($_POST['do'] ?? '');

    if ($action === 'mark_customers_seen') {
        try {
            $db->prepare("
                INSERT INTO settings (`key`, `value`) VALUES ('admin.customers_last_seen_at', NOW())
                ON DUPLICATE KEY UPDATE `value` = NOW()
            ")->execute();
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'admin.customers_marked_seen', 'customers', NULL, ?)
            ")->execute([$adminId, $ip]);
            $_SESSION['flash_success'] = 'ثبت‌نام‌های جدید تا این لحظه به‌عنوان دیده‌شده علامت‌گذاری شدند.';
        } catch (Throwable $e) {
            error_log('[admin/customers] mark-seen failed: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'ثبت وضعیت دیده‌شدن انجام نشد؛ دوباره تلاش کنید.';
        }
        header('Location: /admin/customers');
        exit;
    }

    /* مدیریت وضعیت و شرایط همکاری شرکت‌ها */
    $companyId = (int)($_POST['id'] ?? 0);
    $companyStatusMap = [
        'approve' => 'active',
        'reject' => 'rejected',
        'suspend' => 'suspended',
        'activate' => 'active',
    ];
    if ($companyId > 0 && isset($companyStatusMap[$action])) {
        $db->beginTransaction();
        try {
            $lock = $db->prepare("SELECT id FROM companies WHERE id=? FOR UPDATE");
            $lock->execute([$companyId]);
            if (!$lock->fetchColumn()) throw new RuntimeException('شرکت موردنظر پیدا نشد.');
            $db->prepare("UPDATE companies SET status=?, approved_at=NOW() WHERE id=?")
                ->execute([$companyStatusMap[$action], $companyId]);
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, ?, 'company', ?, ?)
            ")->execute([$adminId, 'customer.company_' . $action, $companyId, $ip]);
            $db->commit();
            $_SESSION['flash_success'] = 'وضعیت شرکت به‌روزرسانی شد.';
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('[admin/customers] company status update failed: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'تغییر وضعیت شرکت انجام نشد.';
        }
        header('Location: /admin/customers');
        exit;
    }

    if ($companyId > 0 && $action === 'update_company') {
        $group = (string)($_POST['customer_group'] ?? 'regular');
        if (!array_key_exists($group, $groupLabels)) $group = 'regular';
        $creditLimit = max(0, (int)($_POST['credit_limit'] ?? 0));
        $dueDays = max(0, (int)($_POST['due_days'] ?? 0));
        $paymentTerms = trim((string)($_POST['payment_terms'] ?? 'prepaid'));
        if (mb_strlen($paymentTerms) > 30) $paymentTerms = mb_substr($paymentTerms, 0, 30);
        $internalNotes = trim((string)($_POST['internal_notes'] ?? ''));
        if (mb_strlen($internalNotes) > 5000) $internalNotes = mb_substr($internalNotes, 0, 5000);

        $db->beginTransaction();
        try {
            $lock = $db->prepare("SELECT id FROM companies WHERE id=? FOR UPDATE");
            $lock->execute([$companyId]);
            if (!$lock->fetchColumn()) throw new RuntimeException('شرکت موردنظر پیدا نشد.');
            $db->prepare("
                UPDATE companies
                SET customer_group=?, credit_limit=?, due_days=?, payment_terms=?, internal_notes=?
                WHERE id=?
            ")->execute([$group, $creditLimit, $dueDays, $paymentTerms, $internalNotes !== '' ? $internalNotes : null, $companyId]);
            // Keep every customer account attached to this company aligned with the company pricing tier.
            $db->prepare("
                UPDATE users u
                INNER JOIN company_users cu ON cu.user_id=u.id
                SET u.customer_group=?, u.group_upgraded_at=NOW()
                WHERE cu.company_id=? AND u.role='customer'
            ")->execute([$group, $companyId]);
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'company.update_terms', 'company', ?, ?)
            ")->execute([$adminId, $companyId, $ip]);
            $db->commit();
            $_SESSION['flash_success'] = 'سطح، سقف اعتبار و شرایط پرداخت شرکت ذخیره شد.';
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('[admin/customers] company terms update failed: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'ذخیره شرایط شرکت انجام نشد.';
        }
        header('Location: /admin/customers?updated=' . $companyId);
        exit;
    }

    if ($action === 'toggle_user_active') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId > 0) {
            $stmt = $db->prepare("SELECT is_active FROM users WHERE id=? AND role='customer' LIMIT 1");
            $stmt->execute([$userId]);
            $current = $stmt->fetchColumn();
            if ($current !== false) {
                $newActive = (int)$current ? 0 : 1;
                $db->prepare("UPDATE users SET is_active=? WHERE id=? AND role='customer'")->execute([$newActive, $userId]);
                $db->prepare("
                    INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                    VALUES (?, ?, 'user', ?, ?)
                ")->execute([$adminId, $newActive ? 'customer.activate_user' : 'customer.deactivate_user', $userId, $ip]);
                $_SESSION['flash_success'] = $newActive ? 'ورود مشتری فعال شد.' : 'ورود مشتری غیرفعال شد.';
            }
        }
        header('Location: /admin/customers');
        exit;
    }

    /* تعیین دستی سطح هر حساب مشتری؛ مستقل از حداقل خرید */
    if ($action === 'update_customer_group') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $group = (string)($_POST['customer_group'] ?? '');

        if ($userId < 1 || !array_key_exists($group, $groupLabels)) {
            $_SESSION['flash_error'] = 'اطلاعات سطح مشتری نامعتبر است.';
            header('Location: /admin/customers');
            exit;
        }

        if ($group !== 'regular') {
            $checkGroup = $db->prepare("
                SELECT 1 FROM customer_groups
                WHERE code = ? AND is_active = 1
                LIMIT 1
            ");
            $checkGroup->execute([$group]);

            if (!$checkGroup->fetchColumn()) {
                $_SESSION['flash_error'] = 'این سطح در تنظیمات فعال نیست.';
                header('Location: /admin/customers');
                exit;
            }
        }

        $db->beginTransaction();
        try {
            $checkUser = $db->prepare("
                SELECT id
                FROM users
                WHERE id = ? AND role = 'customer'
                LIMIT 1
                FOR UPDATE
            ");
            $checkUser->execute([$userId]);

            if (!$checkUser->fetchColumn()) {
                throw new RuntimeException('مشتری موردنظر پیدا نشد.');
            }

            // منبع اصلی سطحی که در قیمت‌گذاری حساب مشتری خوانده می‌شود.
            $db->prepare("
                UPDATE users
                SET customer_group = ?, group_upgraded_at = NOW()
                WHERE id = ?
            ")->execute([$group, $userId]);

            // اگر این حساب مالک یک شرکت حقوقی باشد، سطح شرکت را نیز همسان نگه می‌داریم.
            $db->prepare("
                UPDATE companies c
                INNER JOIN company_users cu ON cu.company_id = c.id
                SET c.customer_group = ?
                WHERE cu.user_id = ? AND cu.role = 'owner'
            ")->execute([$group, $userId]);

            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, ?, 'user', ?, ?)
            ")->execute([
                $adminId,
                'customer.manual_group_change:' . $group,
                $userId,
                $ip,
            ]);

            $db->commit();
            $_SESSION['flash_success'] = 'سطح مشتری ذخیره شد و در قیمت‌گذاری حساب اعمال می‌شود.';
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[admin/customers] customer group update failed: ' . $e->getMessage());
            $_SESSION['flash_error'] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'ذخیره سطح مشتری انجام نشد.';
        }

        header('Location: /admin/customers');
        exit;
    }

    /* تنظیم حداقل خرید و درصد تخفیف سطوح */
    if ($action === 'update_thresholds') {
        $thresholds = [
            'customer_group.bronze_min_jin' => max(0, (int)($_POST['bronze_min_jin'] ?? 100)),
            'customer_group.silver_min_jin' => max(0, (int)($_POST['silver_min_jin'] ?? 500)),
            'customer_group.gold_min_jin'   => max(0, (int)($_POST['gold_min_jin'] ?? 1000)),
        ];

        $bronzeThreshold = $thresholds['customer_group.bronze_min_jin'];
        $silverThreshold = $thresholds['customer_group.silver_min_jin'];
        $goldThreshold = $thresholds['customer_group.gold_min_jin'];
        if ($bronzeThreshold < 1 || $silverThreshold <= $bronzeThreshold || $goldThreshold <= $silverThreshold) {
            $_SESSION['flash_error'] = 'حداقل خرید سطوح باید صعودی باشد: برنزی بیشتر از صفر، نقره‌ای بیشتر از برنزی و طلایی بیشتر از نقره‌ای.';
            header('Location: /admin/customers');
            exit;
        }

        $discounts = [
            'bronze' => max(0, min(99.99, (float)($_POST['bronze_discount_percent'] ?? 0))),
            'silver' => max(0, min(99.99, (float)($_POST['silver_discount_percent'] ?? 0))),
            'gold'   => max(0, min(99.99, (float)($_POST['gold_discount_percent'] ?? 0))),
        ];

        $db->beginTransaction();
        try {
            $settingStmt = $db->prepare("
                INSERT INTO settings (`key`, `value`) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
            ");
            foreach ($thresholds as $key => $value) {
                $settingStmt->execute([$key, (string)$value]);
            }

            $thresholdStmt = $db->prepare("
                UPDATE customer_groups SET min_purchase_jin = ? WHERE code = ?
            ");
            $thresholdStmt->execute([$thresholds['customer_group.bronze_min_jin'], 'bronze']);
            $thresholdStmt->execute([$thresholds['customer_group.silver_min_jin'], 'silver']);
            $thresholdStmt->execute([$thresholds['customer_group.gold_min_jin'], 'gold']);

            $discountStmt = $db->prepare("
                UPDATE customer_groups SET discount_percent = ? WHERE code = ?
            ");
            foreach ($discounts as $code => $percent) {
                $discountStmt->execute([number_format($percent, 2, '.', ''), $code]);
            }

            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'settings.update_thresholds', 'settings', NULL, ?)
            ")->execute([$adminId, $ip]);

            $db->commit();
            $_SESSION['flash_success'] = 'حداقل خرید و درصد تخفیف سطوح ذخیره شد.';
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[admin/customers] tier settings update failed: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'ذخیره تنظیمات سطوح انجام نشد.';
        }

        header('Location: /admin/customers');
        exit;
    }
}

/* شرکت‌ها، مدیران، اعضا و شرایط اعتبار/پرداخت */
$companies = $db->query("
    SELECT c.*,
        (SELECT u.full_name FROM company_users cu JOIN users u ON u.id=cu.user_id
         WHERE cu.company_id=c.id AND cu.role='owner' LIMIT 1) AS owner_name,
        (SELECT u.id FROM company_users cu JOIN users u ON u.id=cu.user_id
         WHERE cu.company_id=c.id AND cu.role='owner' LIMIT 1) AS owner_user_id,
        (SELECT u.mobile FROM company_users cu JOIN users u ON u.id=cu.user_id
         WHERE cu.company_id=c.id AND cu.role='owner' LIMIT 1) AS owner_mobile,
        (SELECT u.is_active FROM company_users cu JOIN users u ON u.id=cu.user_id
         WHERE cu.company_id=c.id AND cu.role='owner' LIMIT 1) AS owner_is_active,
        (SELECT COUNT(*) FROM company_users cu WHERE cu.company_id=c.id) AS user_count
    FROM companies c
    ORDER BY (c.status='pending') DESC, c.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* همه حساب‌های مشتریان حقیقی و حقوقی در یک فهرست */
$customers = $db->query("
    SELECT
        u.id,
        u.full_name,
        u.company_name,
        u.mobile,
        u.customer_type,
        u.customer_group,
        u.total_purchased_jin,
        u.created_at,
        u.is_active
    FROM users u
    WHERE u.role = 'customer'
    ORDER BY u.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* تنظیمات ارتقای خودکار */
$thresholds = [
    'bronze' => (int)get_setting('customer_group.bronze_min_jin', 100),
    'silver' => (int)get_setting('customer_group.silver_min_jin', 500),
    'gold'   => (int)get_setting('customer_group.gold_min_jin', 1000),
];

$customerGroups = $db->query("
    SELECT code, discount_percent
    FROM customer_groups
    WHERE is_active = 1
")->fetchAll(PDO::FETCH_KEY_PAIR);

$activeMenu = 'customers';
$pageTitle = 'مشتریان';

ob_start();
?>

<?php if (!empty($_SESSION['flash_success'])): ?>
    <div class="alert alert-success" style="background:#e8f5ee;color:#1a7f4b;padding:12px 16px;border-radius:8px;margin-bottom:16px;">
        <?= htmlspecialchars((string)$_SESSION['flash_success']) ?>
    </div>
    <?php unset($_SESSION['flash_success']); ?>
<?php endif; ?>

<?php if (!empty($_SESSION['flash_error'])): ?>
    <div class="alert alert-danger" style="background:#fff0f0;color:#a32020;padding:12px 16px;border-radius:8px;margin-bottom:16px;">
        <?= htmlspecialchars((string)$_SESSION['flash_error']) ?>
    </div>
    <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>

<section class="admin-card" style="margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
    <div>
        <h2 style="font-size:1rem;margin:0 0 6px;">مدیریت مشتریان</h2>
        <p style="font-size:.78rem;color:var(--admin-text-soft);margin:0;">
            فهرست مشتریان حقیقی و حقوقی، سطح همکاری و تخفیف‌ها. ثبت‌نام‌های جدید تا زمان علامت‌گذاری مدیر در شمارنده باقی می‌مانند.
        </p>
    </div>
    <form method="post" style="margin:0;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="mark_customers_seen">
        <span style="font-size:.76rem;color:var(--admin-text-soft);">ثبت‌نام‌های جدید: <strong style="color:var(--admin-accent);"><?= number_format($newCustomerCount) ?></strong></span>
        <button type="submit" class="btn btn-orange" style="padding:9px 14px;font-size:.76rem;">علامت‌گذاری به‌عنوان دیده‌شده</button>
    </form>
</section>

<style>
.customers-table-wrap{width:100%;overflow-x:auto}
.customers-admin-table{width:100%;min-width:0!important;table-layout:fixed}
.customers-admin-table th,.customers-admin-table td{padding:8px 7px!important;white-space:normal;overflow-wrap:anywhere;vertical-align:middle}
.customers-admin-table th:nth-child(1){width:16%}.customers-admin-table th:nth-child(2){width:7%}.customers-admin-table th:nth-child(3){width:10%}.customers-admin-table th:nth-child(4){width:14%}.customers-admin-table th:nth-child(5){width:10%}.customers-admin-table th:nth-child(6){width:12%}.customers-admin-table th:nth-child(7){width:15%}.customers-admin-table th:nth-child(8){width:16%}
.customer-group-form{display:flex;gap:5px;align-items:center;flex-wrap:wrap;min-width:0}
.customer-group-form select{min-width:0;max-width:100%;flex:1 1 90px}
.customer-group-form .btn{flex:0 0 auto}
@media(max-width:720px){.customers-admin-table{font-size:10px}.customers-admin-table th,.customers-admin-table td{padding:6px 4px!important}.customer-group-form{flex-direction:column;align-items:stretch}.customer-group-form select,.customer-group-form .btn{width:100%}}
</style>
<?php if (!empty($companies)): ?>
<section class="admin-card" style="margin-bottom:20px;">
    <h2 style="font-size:1rem;margin:0 0 12px;">شرکت‌ها، اعتبار و شرایط پرداخت</h2>
    <div class="admin-table-wrap" style="overflow-x:auto;">
        <table class="admin-table" style="min-width:1120px;">
            <thead><tr>
                <th>شرکت / فروشگاه</th><th>مدیر و اعضا</th><th>گروه قیمت</th>
                <th>سقف اعتبار</th><th>مهلت و شرایط پرداخت</th><th>وضعیت</th><th>عملیات</th>
            </tr></thead>
            <tbody>
            <?php foreach ($companies as $company): ?>
                <?php $companyGroup = array_key_exists((string)$company['customer_group'], $groupLabels) ? (string)$company['customer_group'] : 'regular'; ?>
                <tr>
                    <td>
                        <b><?= htmlspecialchars((string)$company['name']) ?></b><br>
                        <small><?= function_exists('to_jalali') ? htmlspecialchars(fa_digits(to_jalali((string)$company['created_at']))) : htmlspecialchars((string)$company['created_at']) ?></small>
                    </td>
                    <td>
                        <?= htmlspecialchars((string)($company['owner_name'] ?? '—')) ?>
                        <div dir="ltr"><?= htmlspecialchars((string)($company['owner_mobile'] ?? '')) ?></div>
                        <small><?= number_format((int)$company['user_count']) ?> عضو</small>
                        <?php if (!empty($company['owner_user_id'])): ?>
                            <form method="post" style="margin-top:5px;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="do" value="toggle_user_active">
                                <input type="hidden" name="user_id" value="<?= (int)$company['owner_user_id'] ?>">
                                <button class="btn" type="submit" style="padding:4px 8px;font-size:.68rem;">
                                    <?= !empty($company['owner_is_active']) ? 'غیرفعال‌کردن ورود مدیر' : 'فعال‌کردن ورود مدیر' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td colspan="3">
                        <form method="post" class="customer-group-form" style="display:grid;grid-template-columns:110px 110px 90px 110px minmax(160px,1fr) auto;gap:6px;align-items:center;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="do" value="update_company">
                            <input type="hidden" name="id" value="<?= (int)$company['id'] ?>">
                            <select name="customer_group" aria-label="گروه قیمت شرکت">
                                <?php foreach ($groupLabels as $key => $label): ?>
                                    <option value="<?= htmlspecialchars($key) ?>" <?= $companyGroup === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" name="credit_limit" min="0" value="<?= (int)$company['credit_limit'] ?>" aria-label="سقف اعتبار">
                            <input type="number" name="due_days" min="0" value="<?= (int)$company['due_days'] ?>" aria-label="مهلت پرداخت به روز">
                            <input type="text" name="payment_terms" maxlength="30" value="<?= htmlspecialchars((string)($company['payment_terms'] ?? 'prepaid')) ?>" aria-label="شرایط پرداخت">
                            <textarea name="internal_notes" rows="1" maxlength="5000" aria-label="یادداشت داخلی"><?= htmlspecialchars((string)($company['internal_notes'] ?? '')) ?></textarea>
                            <button class="btn btn-orange" type="submit" style="padding:6px 10px;">ذخیره</button>
                        </form>
                    </td>
                    <td><span class="admin-nav-badge"><?= htmlspecialchars($statusLabels[(string)$company['status']] ?? (string)$company['status']) ?></span></td>
                    <td style="white-space:nowrap;">
                        <?php if ($company['status'] === 'pending'): ?>
                            <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="<?= (int)$company['id'] ?>"><button class="btn btn-orange" type="submit">تأیید</button></form>
                            <form method="post" style="display:inline;" onsubmit="return confirm('درخواست شرکت رد شود؟');"><?= csrf_field() ?><input type="hidden" name="do" value="reject"><input type="hidden" name="id" value="<?= (int)$company['id'] ?>"><button class="btn" type="submit">رد</button></form>
                        <?php elseif ($company['status'] === 'active'): ?>
                            <form method="post" style="display:inline;" onsubmit="return confirm('شرکت تعلیق شود؟');"><?= csrf_field() ?><input type="hidden" name="do" value="suspend"><input type="hidden" name="id" value="<?= (int)$company['id'] ?>"><button class="btn" type="submit">تعلیق</button></form>
                        <?php else: ?>
                            <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="do" value="activate"><input type="hidden" name="id" value="<?= (int)$company['id'] ?>"><button class="btn" type="submit">فعال‌سازی</button></form>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="admin-nav-badge" style="background:<?= !empty($customer['is_active']) ? '#e8f5ee' : '#fff0f0' ?>;color:<?= !empty($customer['is_active']) ? '#1a7f4b' : '#a32020' ?>;">
                            <?= !empty($customer['is_active']) ? 'فعال' : 'غیرفعال' ?>
                        </span>
                        <form method="post" style="margin-top:5px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="do" value="toggle_user_active">
                            <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
                            <button class="btn" type="submit" style="padding:5px 8px;font-size:.68rem;">
                                <?= !empty($customer['is_active']) ? 'غیرفعال‌کردن' : 'فعال‌کردن' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<div class="admin-table-wrap customers-table-wrap">
    <table class="admin-table customers-admin-table">
        <thead>
            <tr>
                <th>مشتری</th>
                <th>نوع</th>
                <th>موبایل</th>
                <th>تاریخ ثبت‌نام</th>
                <th>خرید تجمعی (جین)</th>
                <th>سطح و تخفیف</th>
                <th>تغییر سطح</th>
                <th>وضعیت ورود</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($customers as $customer): ?>
                <?php
                    $currentGroup = (string)($customer['customer_group'] ?? 'regular');
                    if (!array_key_exists($currentGroup, $groupLabels)) {
                        $currentGroup = 'regular';
                    }
                    $typeLabel = ($customer['customer_type'] ?? '') === 'legal' ? 'حقوقی' : 'حقیقی';
                    $discount = (float)($customerGroups[$currentGroup] ?? 0);
                    $storeName = trim((string)($customer['company_name'] ?? ''));
                ?>
                <tr>
                    <td>
                        <b><?= htmlspecialchars((string)$customer['full_name']) ?></b>
                        <?php if ($storeName !== ''): ?>
                            <br><span style="font-size:.72rem;color:var(--muted);"><?= htmlspecialchars($storeName) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= $typeLabel ?></td>
                    <td dir="ltr"><?= htmlspecialchars((string)$customer['mobile']) ?></td>
                    <td>
                        <?= function_exists('to_jalali') ? htmlspecialchars(fa_digits(to_jalali((string)$customer['created_at']))) : htmlspecialchars((string)$customer['created_at']) ?>
                        <?php if (isset($lastSeenAt) && strtotime((string)$customer['created_at']) > strtotime($lastSeenAt)): ?>
                            <span class="admin-nav-badge" style="display:inline-flex;background:var(--admin-accent-soft);color:var(--admin-primary);margin-right:5px;">جدید</span>
                        <?php endif; ?>
                    </td>
                    <td><?= number_format((int)$customer['total_purchased_jin']) ?></td>
                    <td>
                        <b><?= htmlspecialchars($groupLabels[$currentGroup]) ?></b>
                        <br><span style="font-size:.72rem;color:var(--muted);">تخفیف <?= number_format($discount, 2) ?>٪</span>
                    </td>
                    <td>
                        <form method="post" class="customer-group-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="do" value="update_customer_group">
                            <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
                            <select name="customer_group" style="font-size:.75rem;padding:6px;border:1px solid #ddd;border-radius:6px;">
                                <?php foreach ($groupLabels as $key => $label): ?>
                                    <option value="<?= htmlspecialchars($key) ?>" <?= $currentGroup === $key ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-orange" style="padding:6px 10px;font-size:.7rem;">ثبت</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<details style="margin-top:20px;background:#f8fafc;border:1px solid var(--card-border);border-radius:12px;padding:14px;">
    <summary style="cursor:pointer;font-weight:700;font-size:.82rem;">⚙️ تنظیم حداقل خرید و درصد تخفیف سطوح</summary>
    <form method="post" style="margin-top:12px;">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="update_thresholds">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;align-items:end;">
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">حداقل خرید برنزی (جین)</label>
                <input type="number" name="bronze_min_jin" value="<?= $thresholds['bronze'] ?>" min="1" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">حداقل خرید نقره‌ای (جین)</label>
                <input type="number" name="silver_min_jin" value="<?= $thresholds['silver'] ?>" min="1" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">حداقل خرید طلایی (جین)</label>
                <input type="number" name="gold_min_jin" value="<?= $thresholds['gold'] ?>" min="1" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">تخفیف برنزی (٪)</label>
                <input type="number" name="bronze_discount_percent" value="<?= htmlspecialchars((string)($customerGroups['bronze'] ?? 0)) ?>" min="0" max="99.99" step="0.01" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">تخفیف نقره‌ای (٪)</label>
                <input type="number" name="silver_discount_percent" value="<?= htmlspecialchars((string)($customerGroups['silver'] ?? 0)) ?>" min="0" max="99.99" step="0.01" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">تخفیف طلایی (٪)</label>
                <input type="number" name="gold_discount_percent" value="<?= htmlspecialchars((string)($customerGroups['gold'] ?? 0)) ?>" min="0" max="99.99" step="0.01" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
        </div>
        <button type="submit" class="btn btn-orange" style="margin-top:12px;padding:8px 20px;font-size:.78rem;">ذخیره تنظیمات</button>
    </form>
</details>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
