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



<div class="products-page">
    <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success products-flash"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="alert alert-error products-flash"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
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
                            <tr class="<?= $p['is_active'] ? '' : 'is-inactive' ?>">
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
                                    <a href="/admin/product-form?action=edit&id=<?= (int)$p['id'] ?>" class="btn products-action products-action--edit">ویرایش</a>
                                    <?php if ($p['is_active']): ?>
                                        <form method="post" onsubmit="return confirm('این محصول از فروشگاه مخفی شود؟')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="do" value="deactivate">
                                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                            <button class="btn products-action products-action--deactivate">غیرفعال</button>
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
$adminProductsCssPath = __DIR__ . '/../assets/css/admin-products.css';
$adminProductsCssVersion = is_file($adminProductsCssPath) ? (string)filemtime($adminProductsCssPath) : '1';
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-products.css?v=' . htmlspecialchars($adminProductsCssVersion, ENT_QUOTES, 'UTF-8') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
