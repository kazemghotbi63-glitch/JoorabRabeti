<?php
/* [FILE] public/admin/price-update.php — افزایش/کاهش گروهی قیمت */

/* Auto-detect bootstrap (local + host) */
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
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$toEn = static function (string $raw): int {
    $clean = trim(str_replace([',', '٬', ' '], '', strtr(
        $raw,
        ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']
    )));
    return filter_var($clean, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) ?: 0;
};

$categories = $db->query("SELECT id, name FROM categories WHERE is_active=1 ORDER BY sort_order")->fetchAll();

$preview = null;
$applied = false;

/* ═══ پیش‌نمایش تغییرات (بدون ذخیره) ═══ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'preview') {
    verify_csrf();

    $mode     = $_POST['mode'] ?? 'percent';           // percent | amount
    $value    = (int)($_POST['value'] ?? 0);
    $sign     = ($_POST['sign'] ?? 'increase') === 'decrease' ? -1 : 1;
    $scope    = $_POST['scope'] ?? 'all';              // all | category
    $catId    = (int)($_POST['category_id'] ?? 0);
    $round    = (int)($_POST['round_digits'] ?? 4);    // 4 = چهار رقم آخر صفر

    if ($value <= 0) {
        $preview = ['error' => 'مقدار تغییر را وارد کنید.'];
    } elseif ($scope === 'category' && $catId < 1) {
        $preview = ['error' => 'دسته را انتخاب کنید.'];
    } else {
        /* گرد کردن: ۴ رقم آخر صفر (به تومان) */
        $roundFactor = (int)pow(10, $round);

        $sql = "
    SELECT p.id, p.base_price, p.code, p.name, c.name AS cat_name
    FROM products p
    INNER JOIN categories c ON c.id = p.category_id
    WHERE p.base_price > 0
      AND p.is_active = 1
";
        $params = [];
        if ($scope === 'category') {
            $sql .= " AND p.category_id = ? ";
            $params[] = $catId;
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll();

        $list = [];
        $roundFactor = (int)pow(10, $round);

        foreach ($items as $it) {
            $old = (int)$it['base_price'];

            if ($mode === 'percent') {
                $raw = $old + ($sign * (int)round($old * $value / 100));
            } else {
                $raw = $old + ($sign * $value);
            }

            if ($raw < 1000) $raw = 1000;

            $new = (int)(round($raw / $roundFactor) * $roundFactor);
            if ($new < $roundFactor) $new = $roundFactor;

            if ($new !== $old) {
                $list[] = [
                    'id'         => (int)$it['id'],         // ← product_id (نه pp.id)
                    'product_id' => (int)$it['id'],
                    'code'       => $it['code'],
                    'name'       => $it['name'],
                    'cat'        => $it['cat_name'],
                    'old'        => $old,
                    'new'        => $new,
                    'diff'       => $new - $old,
                ];
            }
        }

        $preview = [
            'items' => $list,
            'mode' => $mode,
            'value' => $value,
            'sign' => $sign,
            'scope' => $scope,
            'catId' => $catId,
            'round' => $round
        ];

        // Keep the approved preview on the server; never trust editable hidden price JSON.
        unset($_SESSION['price_update_preview']);
        if ($list) {
            $_SESSION['price_update_preview'] = [
                'token' => bin2hex(random_bytes(32)),
                'items' => $list,
                'created_at' => time(),
            ];
        }
    }
}

/* ═══ اعمال نهایی ═══ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'apply') {
    verify_csrf();

    $previewState = $_SESSION['price_update_preview'] ?? null;
    $previewToken = (string)($_POST['preview_token'] ?? '');
    if (
        !is_array($previewState)
        || empty($previewState['token'])
        || !is_string($previewState['token'])
        || !hash_equals($previewState['token'], $previewToken)
        || (int)($previewState['created_at'] ?? 0) < time() - 600
        || empty($previewState['items'])
        || !is_array($previewState['items'])
    ) {
        unset($_SESSION['price_update_preview']);
        header('Location: /admin/price-update?error=' . urlencode('پیش‌نمایش قیمت منقضی یا نامعتبر است؛ دوباره پیش‌نمایش بگیرید.'));
        exit;
    }

    // Consume preview to prevent replay. The actual price values come only from server-side session.
    $itemsToApply = $previewState['items'];
    unset($_SESSION['price_update_preview']);

    try {
        $db->beginTransaction();

        $lockProduct = $db->prepare("SELECT id, base_price FROM products WHERE id = ? AND is_active = 1 LIMIT 1 FOR UPDATE");
        $updProduct = $db->prepare("UPDATE products SET base_price = ? WHERE id = ?");
        $updLegacy = $db->prepare("
            UPDATE product_prices
            SET price = ?
            WHERE product_id = ? AND customer_group = 'wholesale' AND min_qty = 1
        ");

        $applied = 0;
        $seen = [];
        foreach ($itemsToApply as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $oldPrice = (int)($item['old'] ?? -1);
            $newPrice = (int)($item['new'] ?? 0);

            if (
                $productId <= 0 || isset($seen[$productId])
                || $oldPrice < 0 || $newPrice < 1000 || $newPrice > 100000000000
            ) {
                throw new RuntimeException('داده پیش‌نمایش قیمت نامعتبر است.');
            }
            $seen[$productId] = true;

            $lockProduct->execute([$productId]);
            $current = $lockProduct->fetch(PDO::FETCH_ASSOC);
            if (!$current || (int)$current['base_price'] !== $oldPrice) {
                throw new RuntimeException('قیمت یکی از محصولات پس از پیش‌نمایش تغییر کرده است؛ پیش‌نمایش جدید بگیرید.');
            }

            $updProduct->execute([$newPrice, $productId]);
            $applied += $updProduct->rowCount();
            $updLegacy->execute([$newPrice, $productId]);

            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, context, ip)
                VALUES (?, 'prices.bulk_update_item', 'product', ?, ?, ?)
            ")->execute([
                $adminId,
                $productId,
                json_encode(['old_base_price' => $oldPrice, 'new_base_price' => $newPrice], JSON_UNESCAPED_UNICODE),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        }

        $db->prepare("
            INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
            VALUES (?, 'prices.bulk_update', 'products', NULL, ?)
        ")->execute([$adminId, $_SERVER['REMOTE_ADDR'] ?? null]);

        $db->commit();

        header('Location: /admin/price-update?success=' . urlencode(
            'قیمت ' . $applied . ' محصول به‌روزرسانی شد.'
        ));
        exit;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('PRICE UPDATE ERROR: ' . $e->getMessage());
        header('Location: /admin/price-update?error=' . urlencode('خطا در به‌روزرسانی قیمت‌ها؛ هیچ تغییری ثبت نشد.'));
        exit;
    }
}

$pageTitle  = 'تغییر گروهی قیمت';
$activeMenu = 'price-update';

ob_start();
?>

<nav class="breadcrumb"><a href="/">خانه</a> › <span>تغییر گروهی قیمت</span></nav>

<section class="catalog-head">
    <h1 class="catalog-title">افزایش / کاهش گروهی قیمت</h1>
    <p class="catalog-sub">بر اساس درصد یا مبلغ — برای همه محصولات یا یک دسته — با پیش‌نمایش قبل از اعمال</p>
</section>

<?php if (isset($_GET['success'])): ?>
    <div class="form-alert" style="display:block;margin-bottom:16px;background:#e8f7f3;color:var(--teal-800);">
        ✅ <?= $h($_GET['success']) ?>
    </div>
<?php endif; ?>
<?php if (isset($_GET['error'])): ?>
    <div class="form-alert error" style="display:block;margin-bottom:16px;">⚠️ <?= $h($_GET['error']) ?></div>
<?php endif; ?>

<!-- ═══ فرم تنظیم تغییر ═══ -->
<div class="admin-card" style="padding:18px;margin-bottom:20px;">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="preview">

        <div style="display:grid;grid-template-columns:repeat(4,minmax(150px,1fr));gap:12px;margin-bottom:14px;">

            <div class="form-field">
                <label>نوع تغییر</label>
                <select name="mode">
                    <option value="percent">بر اساس درصد (٪)</option>
                    <option value="amount">بر اساس مبلغ (تومان)</option>
                </select>
            </div>

            <div class="form-field">
                <label>جهت تغییر</label>
                <select name="sign">
                    <option value="increase">↑ افزایش</option>
                    <option value="decrease">↓ کاهش</option>
                </select>
            </div>

            <div class="form-field">
                <label>مقدار</label>
                <input type="number" name="value" min="1" value="5" required>
                <span class="field-hint">درصد یا تومان</span>
            </div>

            <div class="form-field">
                <label>گرد کردن — ارقام آخر صفر</label>
                <select name="round_digits">
                    <option value="4" selected>۴ رقم آخر صفر (۱۰,۰۰۰)</option>
                    <option value="5">۵ رقم آخر صفر (۱۰۰,۰۰۰)</option>
                    <option value="3">۳ رقم آخر صفر (۱,۰۰۰)</option>
                </select>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr auto;gap:12px;align-items:end;">
            <div class="form-field">
                <label>دامنه تغییر</label>
                <div style="display:flex;gap:14px;">
                    <label style="display:flex;align-items:center;gap:6px;font-size:.82rem;">
                        <input type="radio" name="scope" value="all" checked> همه محصولات
                    </label>
                    <label style="display:flex;align-items:center;gap:6px;font-size:.82rem;">
                        <input type="radio" name="scope" value="category"> فقط دسته:
                    </label>
                    <select name="category_id" style="min-width:180px;padding:8px 10px;
                        border:1px solid #dbe2ea;border-radius:9px;font-family:inherit;">
                        <option value="0">— انتخاب دسته —</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= $h($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <button type="submit" class="btn btn-orange" style="padding:11px 24px;font-size:.82rem;">
                👁 نمایش پیش‌نمایش
            </button>
        </div>
    </form>
</div>

<!-- ═══ پیش‌نمایش ═══ -->
<?php if (is_array($preview)): ?>
    <?php if (isset($preview['error'])): ?>
        <div class="form-alert error" style="display:block;">⚠️ <?= $h($preview['error']) ?></div>
    <?php elseif (empty($preview['items'])): ?>
        <div class="form-alert" style="display:block;background:#e8f7f3;color:var(--teal-800);">
            با این تنظیمات هیچ قیمتی تغییر نمی‌کند (همه گرد شده‌اند به همان مقدار قبلی).
        </div>
    <?php else: ?>

        <div class="form-alert" style="display:block;background:#e8f7f3;color:var(--teal-800);margin-bottom:14px;">
            ✅ <?= count($preview['items']) ?> محصول تغییر می‌کند — بررسی کنید و تأیید نهایی را بزنید
        </div>

        <div class="admin-table-wrap" style="margin-bottom:16px;">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>کد</th>
                        <th>محصول</th>
                        <th>دسته</th>
                        <th>قیمت فعلی</th>
                        <th>قیمت جدید</th>
                        <th>تغییر</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($preview['items'] as $it): ?>
                        <tr>
                            <td dir="ltr"><b><?= $h($it['code']) ?></b></td>
                            <td><?= $h($it['name']) ?></td>
                            <td><?= $h($it['cat']) ?></td>
                            <td><?= number_format($it['old']) ?></td>
                            <td style="color:<?= $it['diff'] > 0 ? 'var(--admin-success)' : 'var(--admin-danger)' ?>;font-weight:800;">
                                <?= number_format($it['new']) ?>
                            </td>
                            <td style="color:<?= $it['diff'] > 0 ? 'var(--admin-success)' : 'var(--admin-danger)' ?>;">
                                <?= $it['diff'] > 0 ? '+' : '' ?><?= number_format($it['diff']) ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- فرم تأیید نهایی — تغییرات در فیلد مخفی -->
        <form method="post" onsubmit="return confirm('قیمت <?= count($preview['items']) ?> محصول اعمال شود؟ این عملیات قابل بازگشت فوری نیست.');">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="apply">
            <input type="hidden" name="preview_token" value="<?= $h($_SESSION['price_update_preview']['token'] ?? '') ?>">
            <button type="submit" class="btn btn-orange" style="padding:12px 28px;font-size:.85rem;">
                ✓ تأیید و اعمال تغییرات (<?= count($preview['items']) ?> محصول)
            </button>
        </form>

    <?php endif; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
