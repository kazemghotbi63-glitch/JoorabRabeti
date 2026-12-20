<?php
/* [FILE] public/admin/report-inventory.php — گزارش موجودی و فروش محصولات */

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
require_once __DIR__ . '/financial-helpers.php';

require_admin();

$db = db();
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$money = static fn($v): string => number_format((int)$v) . ' تومان';

fin_applyPreset();
$finRange = fin_dateRange();
[$from, $to] = $finRange;

/* فیلتر دسته */
$catId = (int)($_GET['cat'] ?? 0);

$categories = $db->query("SELECT id, name FROM categories WHERE is_active=1 ORDER BY sort_order")->fetchAll();

/* ═══ کوئری اصلی: هر محصول = موجودی فعلی + فروش در بازه ═══ */
$sql = "
    SELECT p.id, p.code, p.name,
           c.name AS cat_name,
           (SELECT spec_value FROM product_specs 
            WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
           GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS stock,
           COALESCE((
               SELECT SUM(oi.qty)
               FROM order_items oi
               INNER JOIN orders o ON o.id = oi.order_id
               WHERE oi.product_id = p.id
                 AND o.status NOT IN ('cancelled')
                 AND o.created_at BETWEEN ? AND ?
           ), 0) AS sold_qty,
           COALESCE((
               SELECT SUM(oi.line_total)
               FROM order_items oi
               INNER JOIN orders o ON o.id = oi.order_id
               WHERE oi.product_id = p.id
                 AND o.status NOT IN ('cancelled')
                 AND o.created_at BETWEEN ? AND ?
           ), 0) AS sold_amount
    FROM products p
    INNER JOIN categories c ON c.id = p.category_id
    LEFT JOIN inventory inv ON inv.product_id = p.id
    WHERE p.is_active = 1
";
$params = [$from, $to, $from, $to];

if ($catId > 0) {
    $sql .= " AND p.category_id = ? ";
    $params[] = $catId;
}

/* جستجوی نام/کد */
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $sql .= " AND (p.name LIKE ? OR p.code LIKE ?) ";
    array_push($params, '%' . $q . '%', '%' . $q . '%');
}

$sql .= " ORDER BY sold_qty DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalStock = 0;
$totalSold = 0;
$totalAmount = 0;
foreach ($rows as $r) {
    $totalStock  += (int)$r['stock'];
    $totalSold   += (int)$r['sold_qty'];
    $totalAmount += (int)$r['sold_amount'];
}

/* ═══ خروجی CSV ═══ */
if (($_GET['export'] ?? '') === 'csv') {
    require_once ROOT_PATH . '/app/services/CsvExporter.php';
    $csv = new CsvExporter('inventory-sales-' . date('Y-m-d'));
    $csv->header(['#', 'باشگاه', 'دسته', 'محصول', 'موجودی', 'فروش', 'مبلغ']);
    $i = 1;
    foreach ($rows as $r) {
        $csv->row([
            $i++,
            $r['code'],
            $r['cat_name'],
            $r['name'],
            (int)$r['stock'],
            (int)$r['sold_qty'],
            (int)$r['sold_amount'],
        ]);
    }
    $csv->row(['', '', '', 'جمع جل', $totalStock, $totalSold, $totalAmount]);
    $csv->end();
}

$pageTitle  = 'گزارش موجودی و فروش';
$activeMenu = 'reports';

ob_start();
?>

<nav class="breadcrumb"><a href="/">خانه</a> › <span>گزارش موجودی و فروش</span></nav>

<section class="catalog-head">
    <h1 class="catalog-title">موجودی و فروش محصولات</h1>
    <p class="catalog-sub">بازه: <?= $h(fin_jalali($from)) ?> تا <?= $h(fin_jalali($to)) ?></p>
</section>

<?php fin_rangeForm('/admin/report-inventory', ['cat' => $catId, 'q' => $q]); ?>

<!-- دکمه خروجی CSV -->
<div class="admin-report__period-caption">
    <a href="?export=csv&from=<?= $h($from) ?>&to=<?= $h($to) ?>&cat=<?= (int)$catId ?>&q=<?= $h($q) ?>" class="btn btn-orange admin-report__export-action">
        ⬇ خروجی CSV
    </a>
</div>

<!-- ═══ فیلتر دسته + جستجو ═══ -->
<div class="admin-card admin-report__filter-panel">
    <form class="admin-report__filter-form" method="get">
        <input type="hidden" name="from" value="<?= $h($from) ?>">
        <input type="hidden" name="to" value="<?= $h($to) ?>">

        <div class="admin-report__filter-field">
            <label class="admin-report__field-label">دسته‌بندی</label>
            <select class="admin-report__field-control" name="cat">
                <option value="0">همه دسته‌ها</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $catId === (int)$c['id'] ? 'selected' : '' ?>>
                        <?= $h($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="admin-report__filter-field">
            <label class="admin-report__field-label">جستجوی نام یا کد</label>
            <input class="admin-report__field-control" type="text" name="q" value="<?= $h($q) ?>"
               >
        </div>

        <button type="submit" class="btn btn-orange admin-report__apply-action">اعمال</button>
    </form>
</div>

<!-- ═══ آمار کلی ═══ -->
<div class="stat-cards admin-report__stat-grid--three">
    <div class="stat-card stat-card-accent">
        <div class="stat-card-top"><span class="stat-card-label">موجودی کل انبار</span><span class="stat-card-icon">📦</span></div>
        <div class="num"><?= number_format($totalStock) ?></div>
        <div class="stat-card-note">واحد</div>

    </div>
    <div class="stat-card">
        <div class="stat-card-top"><span class="stat-card-label">فروش بازه</span><span class="stat-card-icon">🧦</span></div>
        <div class="num"><?= number_format($totalSold) ?></div>
        <div class="stat-card-note">از <?= count($rows) ?> محصول</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top"><span class="stat-card-label">مبلغ فروش بازه</span><span class="stat-card-icon">💰</span></div>
        <div class="num"><?= $money($totalAmount) ?></div>
        <div class="stat-card-note">بدون احتساب برگشتی</div>
    </div>
</div>

<!-- ═══ جدول ═══ -->
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th>#</th>
                <th>کد محصول</th>
                <th>دسته محصول</th>
                <th>نام محصول</th>
                <th>تعداد مانده</th>
                <th>تعداد فروش رفته</th>
                <th>مبلغ فروش بازه</th>
            </tr>
        </thead>
        <tbody>
            <?php $i = 1;
            foreach ($rows as $r): ?>
                <tr>
                    <td><?= $i++ ?></td>
                    <td dir="ltr"><b><?= $h($r['code']) ?></b></td>
                    <td><?= $h($r['cat_name']) ?></td>
                    <td><?= $h($r['name']) ?></td>
                    <td>
                        <b class="admin-inventory-stock <?= (int)$r['stock'] > 0 ? 'is-positive' : 'is-negative' ?>">
                            <?= number_format((int)$r['stock']) ?>
                        </b>
                        <?= htmlspecialchars(unit_label($r['unit_code'] ?? 'جفتی')) ?>

                    </td>
                    <td><?= number_format((int)$r['sold_qty']) ?> <?= htmlspecialchars(unit_label($r['unit_code'] ?? 'جفتی')) ?></td>
                    <td><?= $money((int)$r['sold_amount']) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="admin-report__total-row">
                <td class="admin-report__total-label" colspan="4">جمع کل</td>
                <td><?= number_format($totalStock) ?> واحد</td>
                <td><?= number_format($totalSold) ?> واحد</td>
                <td><?= $money($totalAmount) ?></td>
            </tr>
        </tbody>
    </table>
</div>

<?php
$content = ob_get_clean();
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-reports.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-reports.css') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
