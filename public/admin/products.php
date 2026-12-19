<?php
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
$adminId = (int)($_SESSION['admin_id'] ?? 0);

/* حذف نرم — محصول هرگز از DB پاک نمی‌شود */
$flashSuccess = trim((string)($_GET['success'] ?? ''));
$flashError = trim((string)($_GET['error'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'deactivate') {
    verify_csrf();
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($id <= 0) {
            throw new RuntimeException('شناسه محصول نامعتبر است.');
        }
        $db = db();
        $db->beginTransaction();
        $stmt = $db->prepare("UPDATE products SET is_active=0 WHERE id=? AND is_active=1");
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('محصول فعال پیدا نشد یا قبلاً غیرفعال شده است.');
        }
        $db->prepare("
            INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
            VALUES (?, 'product.deactivated', 'product', ?, ?)
        ")->execute([$adminId, $id, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
        $db->commit();
        header('Location: /admin/products?success=' . urlencode('محصول غیرفعال شد.'));
        exit;
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
        header('Location: /admin/products?error=' . urlencode($e->getMessage()));
        exit;
    }
}

/* فیلتر و مرتب‌سازی فقط با ستون‌های مجاز؛ مقادیر جست‌وجو پارامتری هستند. */
$search = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'newest');
$direction = strtolower((string)($_GET['direction'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

$sortColumns = [
    'price' => 'p.base_price',
    'name' => 'p.name',
    'code' => 'p.code',
    'newest' => 'p.id',
];
if (!isset($sortColumns[$sort])) {
    $sort = 'newest';
}

$where = '';
$params = [];
if ($search !== '') {
    $where = "WHERE (p.name LIKE ? OR p.brand LIKE ? OR p.code LIKE ?)";
    $needle = '%' . $search . '%';
    $params = [$needle, $needle, $needle];
}

$sql = "
    SELECT
        p.id,
        p.code,
        p.name,
        p.slug,
        p.brand,
        p.base_moq,
        p.is_active,
        p.base_price,
        p.status,
        GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS qty_available
    FROM products p
    LEFT JOIN inventory inv ON inv.product_id = p.id
    {$where}
    ORDER BY {$sortColumns[$sort]} {$direction}, p.id DESC
";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalProducts = (int)db()->query("SELECT COUNT(*) FROM products")->fetchColumn();
$filteredCount = count($products);

$activeMenu = 'products';
$pageTitle  = 'مدیریت محصولات';
ob_start();
?>

<style>
.products-page { --pp-ink:#263840; --pp-muted:#7b8a90; --pp-line:#e7ecee; --pp-soft:#f7f9fa; color:var(--pp-ink); }
.products-head { display:flex; align-items:center; justify-content:space-between; gap:16px; margin:2px 0 18px; }
.products-heading { display:flex; align-items:center; gap:12px; min-width:0; }
.products-heading-mark { width:42px; height:42px; display:grid; place-items:center; flex:0 0 42px; border-radius:13px; background:#eaf1f3; color:#173e4a; }
.products-heading-mark svg { width:21px; height:21px; fill:none; stroke:currentColor; stroke-width:1.7; stroke-linecap:round; stroke-linejoin:round; }
.products-heading h2 { margin:0; color:#173e4a; font-size:1.08rem; font-weight:850; }
.products-heading p { margin:3px 0 0; color:var(--pp-muted); font-size:.74rem; }
.products-add { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:42px; padding:0 18px!important; border-radius:11px!important; white-space:nowrap; box-shadow:0 5px 14px rgba(226,138,67,.16); }
.products-toolbar { padding:17px; margin-bottom:15px; border:1px solid var(--pp-line); border-radius:16px; background:linear-gradient(135deg,#fff 0%,#fbfcfc 100%); box-shadow:0 3px 14px rgba(30,55,64,.035); }
.products-toolbar-top { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:12px; }
.products-toolbar-title { display:flex; align-items:center; gap:8px; color:#173e4a; font-size:.82rem; font-weight:800; }
.products-toolbar-title svg { width:17px; height:17px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
.products-result-count { color:var(--pp-muted); font-size:.72rem; white-space:nowrap; }
.products-result-count strong { color:#173e4a; font-size:.9rem; }
.products-filter-form { display:grid; grid-template-columns:minmax(220px,1.8fr) minmax(150px,.8fr) minmax(125px,.65fr) auto; gap:9px; align-items:end; }
.products-field { min-width:0; display:flex; flex-direction:column; gap:6px; }
.products-field label { color:#65767d; font-size:.69rem; font-weight:750; }
.products-control { width:100%; min-width:0; height:42px; padding:0 12px; border:1px solid #e1e8ea; border-radius:10px; outline:none; background:#fff; color:#263840; font:inherit; font-size:.78rem; transition:border-color .18s,box-shadow .18s; }
.products-control:focus { border-color:#6d929d; box-shadow:0 0 0 3px rgba(23,62,74,.08); }
.products-search-wrap { position:relative; }
.products-search-wrap input { padding-right:39px; }
.products-search-wrap svg { position:absolute; right:12px; top:12px; width:17px; height:17px; fill:none; stroke:#8a999e; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; pointer-events:none; }
.products-filter-actions { display:flex; gap:7px; }
.products-filter-submit,.products-filter-reset { height:42px; display:inline-flex; align-items:center; justify-content:center; padding:0 14px; border-radius:10px; font:inherit; font-size:.75rem; font-weight:800; cursor:pointer; white-space:nowrap; }
.products-filter-submit { border:1px solid #173e4a; background:#173e4a; color:#fff; }
.products-filter-submit:hover { background:#123640; }
.products-filter-reset { border:1px solid var(--pp-line); background:#fff; color:#687980; }
.products-filter-reset:hover { background:var(--pp-soft); color:#263840; }
.products-table-card { overflow:hidden; border:1px solid var(--pp-line); border-radius:15px; background:#fff; box-shadow:0 3px 14px rgba(30,55,64,.035); }
.products-table-card .admin-table-wrap { border:0; border-radius:0; }
.products-table-card .admin-table { width:100%; min-width:0 !important; table-layout:fixed; margin:0; }
.products-table-card .admin-table thead th { padding-top:14px; padding-bottom:14px; background:#f8fafb; color:#708087; font-size:.69rem; font-weight:800; white-space:nowrap; }
.products-table-card .admin-table tbody td { padding:10px 7px; font-size:.72rem; white-space:normal; overflow-wrap:anywhere; }
.products-table-card .admin-table th:nth-child(1), .products-table-card .admin-table td:nth-child(1) { width:12%; }
.products-table-card .admin-table th:nth-child(2), .products-table-card .admin-table td:nth-child(2) { width:25%; }
.products-table-card .admin-table th:nth-child(3), .products-table-card .admin-table td:nth-child(3) { width:14%; }
.products-table-card .admin-table th:nth-child(4), .products-table-card .admin-table td:nth-child(4) { width:9%; }
.products-table-card .admin-table th:nth-child(5), .products-table-card .admin-table td:nth-child(5) { width:8%; }
.products-table-card .admin-table th:nth-child(6), .products-table-card .admin-table td:nth-child(6) { width:11%; }
.products-table-card .admin-table th:nth-child(7), .products-table-card .admin-table td:nth-child(7) { width:21%; }
.products-table-card .admin-table tbody td:last-child { white-space:normal; }
.products-table-card .admin-table tbody td:last-child form { display:inline-flex; flex-wrap:wrap; gap:5px; align-items:center; }
.products-table-card .admin-table tbody tr { transition:background .15s; }
.products-table-card .admin-table tbody tr:hover { background:#fbfcfc; }
.products-code { display:inline-flex; direction:ltr; padding:4px 8px; border:1px solid #e8edef; border-radius:7px; background:#f8fafb; color:#52666e; font-size:.7rem; font-weight:800; }
.products-name { color:#173e4a!important; font-weight:800; }
.products-brand { display:block; margin-top:3px; color:#8a989e; font-size:.66rem; }
.products-price { color:#173e4a; font-weight:850; white-space:nowrap; }
.products-empty { padding:46px 18px; text-align:center; color:#829197; }
.products-empty-icon { width:48px; height:48px; display:grid; place-items:center; margin:0 auto 10px; border-radius:15px; background:#f1f5f6; color:#6f858d; }
.products-empty-icon svg { width:23px; height:23px; fill:none; stroke:currentColor; stroke-width:1.7; stroke-linecap:round; stroke-linejoin:round; }
.products-empty strong { display:block; margin-bottom:4px; color:#40545c; font-size:.85rem; }
.products-empty span { font-size:.73rem; }
@media(max-width:900px) { .products-filter-form { grid-template-columns:repeat(2,minmax(0,1fr)); } .products-search-field { grid-column:1/-1; } }
@media(max-width:600px) {
  .products-head { align-items:flex-start; }
  .products-heading-mark { width:38px; height:38px; flex-basis:38px; }
  .products-heading h2 { font-size:.98rem; }
  .products-add { min-height:38px; padding:0 12px!important; font-size:.72rem!important; }
  .products-toolbar { padding:13px; }
  .products-toolbar-top { align-items:flex-start; }
  .products-filter-form { grid-template-columns:1fr 1fr; gap:8px; }
  .products-search-field { grid-column:1/-1; }
  .products-filter-actions { grid-column:1/-1; }
  .products-filter-submit,.products-filter-reset { flex:1; }
}
</style>

<div class="products-page">
    <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success" style="margin-bottom:14px;"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="alert alert-error" style="margin-bottom:14px;"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="products-head">
        <div class="products-heading">
            <span class="products-heading-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/></svg>
            </span>
            <div>
                <h2>مدیریت محصولات</h2>
                <p>جست‌وجو، مرتب‌سازی و مدیریت یکپارچه کالاها</p>
            </div>
        </div>
        <a href="/admin/product-form?action=new" class="btn btn-orange products-add">+ محصول جدید</a>
    </div>

    <section class="products-toolbar" aria-label="جست‌وجو و مرتب‌سازی محصولات">
        <div class="products-toolbar-top">
            <div class="products-toolbar-title">
                <svg viewBox="0 0 24 24"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
                جست‌وجو و فیلتر هوشمند
            </div>
            <div class="products-result-count"><strong><?= number_format($filteredCount) ?></strong> از <?= number_format($totalProducts) ?> محصول</div>
        </div>
        <form method="get" action="/admin/products" class="products-filter-form">
            <div class="products-field products-search-field">
                <label for="productSearch">جست‌وجو در نام، برند یا کد محصول</label>
                <div class="products-search-wrap">
                    <svg viewBox="0 0 24 24"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
                    <input class="products-control" id="productSearch" type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="مثلاً جوراب بچگانه، نایک یا RB-102" autocomplete="off">
                </div>
            </div>
            <div class="products-field">
                <label for="productSort">مرتب‌سازی بر اساس</label>
                <select class="products-control" id="productSort" name="sort">
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>جدیدترین</option>
                    <option value="price" <?= $sort === 'price' ? 'selected' : '' ?>>قیمت</option>
                    <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>نام محصول</option>
                    <option value="code" <?= $sort === 'code' ? 'selected' : '' ?>>کد محصول</option>
                </select>
            </div>
            <div class="products-field">
                <label for="productDirection">ترتیب نمایش</label>
                <select class="products-control" id="productDirection" name="direction">
                    <option value="asc" <?= $direction === 'ASC' ? 'selected' : '' ?>>صعودی</option>
                    <option value="desc" <?= $direction === 'DESC' ? 'selected' : '' ?>>نزولی</option>
                </select>
            </div>
            <div class="products-filter-actions">
                <button class="products-filter-submit" type="submit">اعمال فیلتر</button>
                <a class="products-filter-reset" href="/admin/products">پاک‌کردن</a>
            </div>
        </form>
    </section>

    <div class="products-table-card">
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>کد محصول</th>
                        <th>نام / برند</th>
                        <th>قیمت عمده</th>
                        <th>موجودی</th>
                        <th>MOQ</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$products): ?>
                        <tr><td colspan="7">
                            <div class="products-empty">
                                <span class="products-empty-icon"><svg viewBox="0 0 24 24"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5M8 11h5"/></svg></span>
                                <strong>محصولی با این مشخصات پیدا نشد</strong>
                                <span>عبارت جست‌وجو را تغییر دهید یا فیلترها را پاک کنید.</span>
                            </div>
                        </td></tr>
                    <?php else: ?>
                        <?php foreach ($products as $p): ?>
                            <tr style="<?= $p['is_active'] ? '' : 'opacity:.55;' ?>">
                                <td><span class="products-code"><?= htmlspecialchars((string)$p['code'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td>
                                    <a href="/product/<?= htmlspecialchars((string)$p['slug'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="products-name">
                                        <?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?>
                                    </a>
                                    <?php if (trim((string)($p['brand'] ?? '')) !== ''): ?>
                                        <span class="products-brand"><?= htmlspecialchars((string)$p['brand'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="products-price"><?= (float)$p['base_price'] > 0 ? number_format((float)$p['base_price']) . ' ت' : '—' ?></td>
                                <td><?= number_format((int)($p['qty_available'] ?? 0)) ?></td>
                                <td><?= (int)$p['base_moq'] ?></td>
                                <td>
                                    <?php
                                    $statusLabels = [
                                        'draft' => 'پیش‌نویس',
                                        'active' => 'فعال',
                                        'inactive' => 'غیرفعال',
                                    ];
                                    $statusClasses = [
                                        'draft' => 'st-quoted',
                                        'active' => 'st-converted',
                                        'inactive' => 'st-rejected',
                                    ];
                                    $s = $p['status'] ?? 'draft';
                                    if (!(int)$p['is_active']) {
                                        $s = 'inactive';
                                    }
                                    ?>
                                    <span class="st-badge <?= $statusClasses[$s] ?? 'st-quoted' ?>">
                                        <?= $statusLabels[$s] ?? 'نامشخص' ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="/admin/product-form?action=edit&id=<?= (int)$p['id'] ?>" class="btn" style="padding:6px 14px;font-size:.72rem;background:var(--teal-100);color:var(--teal-800);">ویرایش</a>
                                    <?php if ($p['is_active']): ?>
                                        <form method="post" onsubmit="return confirm('این محصول از فروشگاه مخفی شود؟')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="do" value="deactivate">
                                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                            <button class="btn" style="padding:6px 14px;font-size:.72rem;background:#fff0f0;color:#c62828;">غیرفعال</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
