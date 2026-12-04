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
$adminId = (int)$_SESSION['admin_id'];
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

$groupLabels = [
    'regular' => 'عادی',
    'bronze'  => 'برنزی',
    'silver'  => 'نقره‌ای',
    'gold'    => 'طلایی',
];

/* ─── عملیات مدیریتی ─── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string)($_POST['do'] ?? '');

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

        $discounts = [
            'bronze' => max(0, min(100, (float)($_POST['bronze_discount_percent'] ?? 0))),
            'silver' => max(0, min(100, (float)($_POST['silver_discount_percent'] ?? 0))),
            'gold'   => max(0, min(100, (float)($_POST['gold_discount_percent'] ?? 0))),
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

/* همه حساب‌های مشتریان حقیقی و حقوقی در یک فهرست */
$customers = $db->query("
    SELECT
        u.id,
        u.full_name,
        u.company_name,
        u.mobile,
        u.customer_type,
        u.customer_group,
        u.total_purchased_jin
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

<section style="margin-bottom:20px;">
    <h2 style="font-size:1rem;margin:0 0 6px;">سطح‌بندی مشتریان</h2>
    <p style="font-size:.78rem;color:var(--muted);margin:0;">
        همه مشتریان حقیقی و حقوقی در یک فهرست نمایش داده می‌شوند. مدیر می‌تواند سطح هر مشتری را مستقل از حداقل خرید تعیین کند؛ ارتقای خودکار بر اساس خرید نیز فعال است.
    </p>
</section>

<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th>مشتری</th>
                <th>نوع</th>
                <th>موبایل</th>
                <th>خرید تجمعی (جین)</th>
                <th>سطح و تخفیف</th>
                <th>تغییر سطح</th>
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
                    <td><?= number_format((int)$customer['total_purchased_jin']) ?></td>
                    <td>
                        <b><?= htmlspecialchars($groupLabels[$currentGroup]) ?></b>
                        <br><span style="font-size:.72rem;color:var(--muted);">تخفیف <?= number_format($discount, 2) ?>٪</span>
                    </td>
                    <td>
                        <form method="post" style="display:flex;gap:6px;align-items:center;min-width:160px;">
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
                <input type="number" name="bronze_min_jin" value="<?= $thresholds['bronze'] ?>" min="0" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">حداقل خرید نقره‌ای (جین)</label>
                <input type="number" name="silver_min_jin" value="<?= $thresholds['silver'] ?>" min="0" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">حداقل خرید طلایی (جین)</label>
                <input type="number" name="gold_min_jin" value="<?= $thresholds['gold'] ?>" min="0" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">تخفیف برنزی (٪)</label>
                <input type="number" name="bronze_discount_percent" value="<?= htmlspecialchars((string)($customerGroups['bronze'] ?? 0)) ?>" min="0" max="100" step="0.01" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">تخفیف نقره‌ای (٪)</label>
                <input type="number" name="silver_discount_percent" value="<?= htmlspecialchars((string)($customerGroups['silver'] ?? 0)) ?>" min="0" max="100" step="0.01" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
            <div>
                <label style="font-size:.72rem;color:var(--muted);display:block;margin-bottom:4px;">تخفیف طلایی (٪)</label>
                <input type="number" name="gold_discount_percent" value="<?= htmlspecialchars((string)($customerGroups['gold'] ?? 0)) ?>" min="0" max="100" step="0.01" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:6px;">
            </div>
        </div>
        <button type="submit" class="btn btn-orange" style="margin-top:12px;padding:8px 20px;font-size:.78rem;">ذخیره تنظیمات</button>
    </form>
</details>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
