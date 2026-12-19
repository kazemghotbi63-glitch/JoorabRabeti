<?php

declare(strict_types=1);

/* Bootstrap: local and hosted layouts. */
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
$adminId = (int)($_SESSION['admin_id'] ?? 0);
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fa = static function ($value): string {
    return strtr(number_format((float)$value), [
        '0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴',
        '5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹',','=>'٬'
    ]);
};

$search = trim((string)($_GET['q'] ?? ''));
$state = (string)($_GET['state'] ?? 'all');
if (!in_array($state, ['all', 'featured', 'regular'], true)) $state = 'all';
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = max(1, (int)$page);
$perPage = 40;

$redirectParams = static function (string $messageKey, string $message) use ($search, $state, $page): string {
    return '/admin/product-featured?' . http_build_query([
        'q' => $search,
        'state' => $state,
        'page' => $page,
        $messageKey => $message,
    ]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'toggle-featured') {
    verify_csrf();
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    $newValue = (string)($_POST['featured'] ?? '');
    if (!$productId || !in_array($newValue, ['0', '1'], true)) {
        header('Location: ' . $redirectParams('error', 'درخواست انتخاب محصول معتبر نیست.'));
        exit;
    }

    try {
        $db->beginTransaction();
        $find = $db->prepare('SELECT id, is_admin_featured FROM products WHERE id = ? FOR UPDATE');
        $find->execute([(int)$productId]);
        $productRow = $find->fetch(PDO::FETCH_ASSOC);
        if (!$productRow) {
            throw new RuntimeException('محصول موردنظر پیدا نشد.');
        }

        $oldValue = (int)$productRow['is_admin_featured'];
        $newInt = (int)$newValue;
        if ($oldValue !== $newInt) {
            $update = $db->prepare('UPDATE products SET is_admin_featured = ? WHERE id = ?');
            $update->execute([$newInt, (int)$productId]);

            $context = json_encode([
                'previous_is_admin_featured' => $oldValue,
                'new_is_admin_featured' => $newInt,
                'source' => 'admin.product-featured',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $audit = $db->prepare("
                INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, ?, ?, ?, 'product', ?, ?)
            ");
            $audit->execute([
                $adminId > 0 ? $adminId : null,
                $newInt ? 'product.admin_featured_enabled' : 'product.admin_featured_disabled',
                $newInt ? 'انتخاب مدیر برای اولویت خرید هوشمند' : 'لغو انتخاب مدیر برای خرید هوشمند',
                $context,
                (int)$productId,
                (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            ]);
        }
        $db->commit();

        header('Location: ' . $redirectParams('success', $newInt ? 'محصول به منتخب‌های مدیر اضافه شد.' : 'محصول از منتخب‌های مدیر خارج شد.'));
        exit;
    } catch (Throwable $e) {
        if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
        error_log('Rabeti admin featured product update: ' . $e->getMessage());
        header('Location: ' . $redirectParams('error', 'ذخیره تغییر انجام نشد. وضعیت دیتابیس و گزارش خطا را بررسی کنید.'));
        exit;
    }
}

$success = trim((string)($_GET['success'] ?? ''));
$error = trim((string)($_GET['error'] ?? ''));
$schemaReady = true;
$schemaError = false;
$stats = ['total'=>0, 'featured'=>0, 'featured_active'=>0, 'unsold'=>0];
$products = [];
$totalRows = 0;
$totalPages = 1;

try {
    $statsStmt = $db->query("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(p.is_admin_featured = 1), 0) AS featured,
            COALESCE(SUM(p.is_admin_featured = 1 AND p.is_active = 1 AND p.status = 'active'), 0) AS featured_active,
            COALESCE(SUM(COALESCE(sales.real_sales_qty, 0) = 0), 0) AS unsold
        FROM products p
        LEFT JOIN (
            SELECT oi.product_id,
                   SUM(GREATEST(0, oi.qty - COALESCE(oi.qty_cancelled, 0))) AS real_sales_qty
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            WHERE o.status IN ('delivered', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari')
            GROUP BY oi.product_id
        ) sales ON sales.product_id = p.id
    ");
    $stats = array_merge($stats, $statsStmt->fetch(PDO::FETCH_ASSOC) ?: []);

    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = '(p.name LIKE ? OR p.code LIKE ? OR p.brand LIKE ?)';
        $needle = '%' . $search . '%';
        array_push($params, $needle, $needle, $needle);
    }
    if ($state === 'featured') $where[] = 'p.is_admin_featured = 1';
    if ($state === 'regular') $where[] = 'p.is_admin_featured = 0';
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) FROM products p {$whereSql}");
    $countStmt->execute($params);
    $totalRows = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $listSql = "
        SELECT
            p.id, p.code, p.name, p.slug, p.brand, p.status, p.is_active,
            p.base_price, p.is_admin_featured,
            CONCAT_WS(' / ', root.name, parent.name, c.name) AS category_path,
            GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS qty_available,
            COALESCE(sales.real_sales_qty, 0) AS real_sales_qty,
            (SELECT pi.image_path
             FROM product_images pi
             WHERE pi.product_id = p.id
             ORDER BY pi.is_main DESC, pi.sort_order ASC, pi.id ASC
             LIMIT 1) AS image_path
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN categories parent ON parent.id = c.parent_id
        LEFT JOIN categories root ON root.id = parent.parent_id
        LEFT JOIN inventory inv ON inv.product_id = p.id
        LEFT JOIN (
            SELECT oi.product_id,
                   SUM(GREATEST(0, oi.qty - COALESCE(oi.qty_cancelled, 0))) AS real_sales_qty
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            WHERE o.status IN ('delivered', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari')
            GROUP BY oi.product_id
        ) sales ON sales.product_id = p.id
        {$whereSql}
        ORDER BY p.is_admin_featured DESC,
                 CASE WHEN p.is_active = 1 AND p.status = 'active' THEN 0 ELSE 1 END ASC,
                 p.id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ";
    $listStmt = $db->prepare($listSql);
    $listStmt->execute($params);
    $products = $listStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $schemaReady = false;
    $schemaError = true;
    error_log('Rabeti admin featured panel load: ' . $e->getMessage());
}

$pageTitle = 'منتخب مدیر و اولویت خرید هوشمند';
$activeMenu = 'product-featured';
ob_start();
?>
<style>
.featured-admin{--fa-ink:#263840;--fa-muted:#718188;--fa-line:#e4eaec;--fa-soft:#f6f9fa;color:var(--fa-ink)}
.featured-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin:2px 0 18px}
.featured-head h2{margin:0;color:#173e4a;font-size:1.12rem;font-weight:900}
.featured-head p{margin:6px 0 0;color:var(--fa-muted);font-size:.77rem;line-height:1.9}
.featured-kicker{display:block;margin-bottom:5px;color:#8b9a9f;font-size:.65rem;font-weight:900;letter-spacing:.04em}
.featured-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:18px 0}
.featured-stat{padding:15px 16px;border:1px solid var(--fa-line);border-radius:14px;background:#fff;box-shadow:0 3px 12px rgba(25,55,65,.035)}
.featured-stat span{display:block;color:var(--fa-muted);font-size:.7rem;font-weight:700}
.featured-stat strong{display:block;margin-top:7px;color:#173e4a;font-size:1.45rem;font-weight:950}
.featured-stat small{display:block;margin-top:3px;color:#9aa6aa;font-size:.62rem}
.featured-info{display:flex;align-items:flex-start;gap:10px;padding:13px 15px;margin:0 0 15px;border:1px solid #dce8f4;border-radius:12px;background:#f4f8fc;color:#426078;font-size:.72rem;line-height:1.9}
.featured-info b{color:#244b70}
.featured-alert{padding:12px 14px;margin:0 0 14px;border-radius:11px;font-size:.76rem;font-weight:750}
.featured-alert.success{background:#edf8f1;border:1px solid #cfe9d8;color:#277449}
.featured-alert.error{background:#fff1f0;border:1px solid #f3d0cc;color:#a33d35}
.featured-toolbar{display:flex;align-items:end;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:15px;margin-bottom:14px;border:1px solid var(--fa-line);border-radius:14px;background:#fff}
.featured-filter{display:flex;align-items:end;gap:9px;flex-wrap:wrap}
.featured-field{display:flex;flex-direction:column;gap:5px;min-width:190px}
.featured-field label{font-size:.67rem;font-weight:800;color:#65767d}
.featured-field input,.featured-field select{height:40px;padding:0 11px;border:1px solid #dfe7e9;border-radius:9px;background:#fff;color:#263840;font:inherit;font-size:.75rem;min-width:0}
.featured-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:39px;padding:0 14px;border:1px solid #173e4a;border-radius:9px;background:#173e4a;color:#fff;font:inherit;font-size:.72rem;font-weight:850;text-decoration:none;cursor:pointer}
.featured-btn:hover{background:#102f38}
.featured-btn.is-off{border-color:#e2e8ea;background:#fff;color:#5d6e74}
.featured-btn.is-off:hover{background:#f4f7f8}
.featured-table-wrap{overflow:hidden;border:1px solid var(--fa-line);border-radius:14px;background:#fff}
.featured-table{width:100%;border-collapse:collapse;table-layout:fixed}
.featured-table th{padding:12px 10px;background:#f7f9fa;color:#77878d;font-size:.66rem;text-align:right;font-weight:850}
.featured-table td{padding:11px 10px;border-top:1px solid #edf0f1;vertical-align:middle;font-size:.71rem}
.featured-product{display:flex;align-items:center;gap:10px;min-width:0}
.featured-image{width:54px;height:54px;flex:0 0 54px;display:grid;place-items:center;overflow:hidden;border-radius:10px;background:#f6f7f7;border:1px solid #edf0f1}
.featured-image img{width:100%;height:100%;object-fit:contain}
.featured-product strong{display:block;overflow:hidden;color:#263840;font-size:.73rem;line-height:1.7;text-overflow:ellipsis}
.featured-product small{display:block;margin-top:2px;color:#859399;font-size:.62rem}
.featured-pill{display:inline-flex;padding:4px 8px;border-radius:30px;font-size:.62rem;font-weight:850;white-space:nowrap}
.featured-pill.yes{background:#eaf6ef;color:#28734d}
.featured-pill.no{background:#f0f3f4;color:#728188}
.featured-pill.inactive{background:#fff3e6;color:#9b6b27}
.featured-sales{color:#52646b;font-weight:800}
.featured-action form{margin:0}
.featured-pagination{display:flex;justify-content:center;align-items:center;gap:7px;margin:16px 0}
.featured-pagination a,.featured-pagination span{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:34px;padding:0 9px;border:1px solid var(--fa-line);border-radius:9px;color:#52646b;text-decoration:none;font-size:.7rem}
.featured-pagination .current{background:#173e4a;border-color:#173e4a;color:#fff}
.featured-empty{padding:32px;text-align:center;color:#718188}
@media(max-width:900px){.featured-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.featured-table th:nth-child(3),.featured-table td:nth-child(3){display:none}}
@media(max-width:620px){.featured-head{display:block}.featured-stats{gap:8px}.featured-stat{padding:12px}.featured-stat strong{font-size:1.2rem}.featured-table th:nth-child(2),.featured-table td:nth-child(2){display:none}.featured-table th,.featured-table td{padding:9px 6px}.featured-image{width:44px;height:44px;flex-basis:44px}.featured-btn{padding:0 9px;font-size:.65rem}}
</style>

<div class="featured-admin">
    <header class="featured-head">
        <div>
            <span class="featured-kicker">SMART CART · CURATED PRODUCTS</span>
            <h2>مدیریت منتخب‌های مدیر</h2>
            <p>محصولات باکیفیتی را که می‌خواهی در خرید هوشمند اولویت معرفی بگیرند انتخاب کن؛ این انتخاب هیچ تغییری در آمار فروش واقعی ایجاد نمی‌کند.</p>
        </div>
    </header>

    <?php if ($success !== ''): ?><div class="featured-alert success" role="status"><?= $h($success) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="featured-alert error" role="alert"><?= $h($error) ?></div><?php endif; ?>

    <?php if (!$schemaReady): ?>
        <div class="featured-alert error">
            ستون دیتابیس منتخب مدیر هنوز در دسترس نیست یا بارگذاری اطلاعات با خطا مواجه شده است.
            فایل <b>database/094_admin_featured_products.sql</b> را یک‌بار در دیتابیس اجرا کن و صفحه را تازه‌سازی کن.
        </div>
    <?php else: ?>
        <div class="featured-stats">
            <div class="featured-stat"><span>کل محصولات</span><strong><?= $fa($stats['total']) ?></strong><small>تمام محصولات ثبت‌شده</small></div>
            <div class="featured-stat"><span>منتخب مدیر</span><strong><?= $fa($stats['featured']) ?></strong><small>انتخاب‌شده برای اولویت معرفی</small></div>
            <div class="featured-stat"><span>منتخب‌های فعال</span><strong><?= $fa($stats['featured_active']) ?></strong><small>فعال؛ موجودی و قیمت هنگام پیشنهاد کنترل می‌شود</small></div>
            <div class="featured-stat"><span>محصولات بدون فروش واقعی</span><strong><?= $fa($stats['unsold']) ?></strong><small>بدون سفارش تحویل‌شده در سوابق فروش</small></div>
        </div>

        <div class="featured-info">
            <span aria-hidden="true">✦</span>
            <div><b>ترتیب اثرگذاری در خرید هوشمند:</b> فروش واقعی و خرید قبلی مشتری در اولویت اول است؛ سپس منتخب مدیر، بعد محصولات دیگر و در نهایت تازه‌واردها. منتخب مدیر فقط در سهم «اولویت‌دار» قرار می‌گیرد و درصد زنانه، مردانه و بچگانه را تغییر نمی‌دهد.</div>
        </div>

        <form class="featured-toolbar" method="get" action="/admin/product-featured">
            <div class="featured-filter">
                <div class="featured-field">
                    <label for="featuredSearch">جستجوی محصول، کد یا برند</label>
                    <input id="featuredSearch" type="search" name="q" value="<?= $h($search) ?>" placeholder="نام محصول یا کد…">
                </div>
                <div class="featured-field" style="min-width:160px">
                    <label for="featuredState">وضعیت انتخاب</label>
                    <select id="featuredState" name="state">
                        <option value="all" <?= $state === 'all' ? 'selected' : '' ?>>همه محصولات</option>
                        <option value="featured" <?= $state === 'featured' ? 'selected' : '' ?>>منتخب مدیر</option>
                        <option value="regular" <?= $state === 'regular' ? 'selected' : '' ?>>انتخاب‌نشده</option>
                    </select>
                </div>
                <button class="featured-btn" type="submit">اعمال فیلتر</button>
                <a class="featured-btn is-off" href="/admin/product-featured">پاک‌کردن</a>
            </div>
            <span style="color:#819096;font-size:.68rem"><?= $fa($totalRows) ?> محصول در این فهرست</span>
        </form>

        <div class="featured-table-wrap">
            <table class="featured-table">
                <thead><tr>
                    <th style="width:42%">محصول</th>
                    <th style="width:20%">دسته‌بندی</th>
                    <th style="width:12%">فروش واقعی</th>
                    <th style="width:10%">موجودی</th>
                    <th style="width:16%">وضعیت و اقدام</th>
                </tr></thead>
                <tbody>
                <?php if (!$products): ?>
                    <tr><td colspan="5"><div class="featured-empty">محصولی با این فیلتر پیدا نشد.</div></td></tr>
                <?php else: ?>
                    <?php foreach ($products as $product): ?>
                        <?php
                            $isFeatured = (int)$product['is_admin_featured'] === 1;
                            $isActive = (int)$product['is_active'] === 1 && (string)$product['status'] === 'active';
                        ?>
                        <tr>
                            <td>
                                <div class="featured-product">
                                    <span class="featured-image">
                                        <?php if (!empty($product['image_path'])): ?><img src="<?= $h($product['image_path']) ?>" alt="" loading="lazy"><?php else: ?><span>□</span><?php endif; ?>
                                    </span>
                                    <span style="min-width:0">
                                        <strong><?= $h($product['name']) ?></strong>
                                        <small>کد <?= $h($product['code']) ?><?= !empty($product['brand']) ? ' · ' . $h($product['brand']) : '' ?></small>
                                    </span>
                                </div>
                            </td>
                            <td><?= $h($product['category_path'] ?: 'بدون دسته') ?></td>
                            <td><span class="featured-sales"><?= $fa($product['real_sales_qty']) ?></span> <small style="color:#98a3a7">واحد</small></td>
                            <td><?= $fa($product['qty_available']) ?></td>
                            <td>
                                <?php if (!$isActive): ?><span class="featured-pill inactive">غیرفعال</span><?php endif; ?>
                                <?php if ($isFeatured): ?><span class="featured-pill yes">منتخب مدیر</span><?php else: ?><span class="featured-pill no">عادی</span><?php endif; ?>
                                <div class="featured-action" style="margin-top:7px">
                                    <form method="post" action="/admin/product-featured?q=<?= rawurlencode($search) ?>&state=<?= rawurlencode($state) ?>&page=<?= (int)$page ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="do" value="toggle-featured">
                                        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                                        <input type="hidden" name="featured" value="<?= $isFeatured ? '0' : '1' ?>">
                                        <button class="featured-btn <?= $isFeatured ? 'is-off' : '' ?>" type="submit">
                                            <?= $isFeatured ? 'لغو انتخاب' : 'انتخاب مدیر' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="featured-pagination" aria-label="صفحه‌بندی محصولات">
                <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                    <?php $url = '/admin/product-featured?' . http_build_query(['q'=>$search,'state'=>$state,'page'=>$p]); ?>
                    <a class="<?= $p === $page ? 'current' : '' ?>" href="<?= $h($url) ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>><?= $fa($p) ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
