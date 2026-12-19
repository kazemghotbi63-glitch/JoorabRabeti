<?php
$pageProductCompactLayout = true;
$hideFooter = true;

/* ════ RABETI-CUSTOM-ORDER | نسخه: v2 | 2026-11-22 | جدیدترین نسخه (LATEST) ════ */

/* Auto-detect bootstrap (local + host) */
$__bp = [
    __DIR__ . '/../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../config/bootstrap.php',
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

$h = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};

$moneyFa = static function ($amount, int $decimals = 0): string {
    $formatted = number_format((float)$amount, $decimals, '.', ',');
    $formatted = strtr($formatted, [
        '0' => '۰',
        '1' => '۱',
        '2' => '۲',
        '3' => '۳',
        '4' => '۴',
        '5' => '۵',
        '6' => '۶',
        '7' => '۷',
        '8' => '۸',
        '9' => '۹',
        ',' => '٬',
        '.' => '٫',
    ]);
    return $formatted . ' تومان';
};

$numFa = static function ($value, int $decimals = 0): string {
    $formatted = number_format((float)$value, $decimals, '.', ',');
    return strtr($formatted, [
        '0' => '۰',
        '1' => '۱',
        '2' => '۲',
        '3' => '۳',
        '4' => '۴',
        '5' => '۵',
        '6' => '۶',
        '7' => '۷',
        '8' => '۸',
        '9' => '۹',
        ',' => '٬',
        '.' => '٫',
    ]);
};

/* ═══════════════ خواندن محصول ═══════════════ */

$productRouteSlug = trim((string)($_GET['generated_name'] ?? $_GET['slug'] ?? ''));
if (str_contains($productRouteSlug, '%')) {
    $decodedProductRoute = rawurldecode($productRouteSlug);
    if ($decodedProductRoute !== $productRouteSlug) {
        $productRouteSlug = $decodedProductRoute;
    }
}

$makeProductRouteSlug = static function ($value): string {
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }
    if (!preg_match('/^جوراب(?:\\s|$)/u', $value)) {
        $value = 'جوراب ' . $value;
    }
    $value = preg_replace('/\\s+/u', '-', $value) ?? $value;
    $value = preg_replace('/-+/u', '-', $value) ?? $value;
    return mb_strtolower(trim($value, '-'), 'UTF-8');
};
$smartCartReferrerPath = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
$fromSmartCart = (isset($_GET['from']) && is_scalar($_GET['from']) && (string)$_GET['from'] === 'smart-cart')
    || $smartCartReferrerPath === '/smart-cart';

$productSelectSql = "
    SELECT
        p.*,
        c.name AS cat_name,
        c.slug AS cat_slug,
        c.parent_id AS cat_parent_id,
        parent.name AS parent_name,
        parent.slug AS parent_slug,
        (SELECT spec_value FROM product_specs
         WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
        GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS stock
    FROM products p
    JOIN categories c ON c.id = p.category_id
    LEFT JOIN categories parent ON parent.id = c.parent_id
    LEFT JOIN inventory inv ON inv.product_id = p.id
";

/*
 * The URL is a presentation slug derived from generated_name, not the database value itself.
 * Product code is unique, so resolve by the final "کد-<code>" segment first.
 * This avoids fragile Persian-string SQL comparisons and prevents false 404 responses.
 */
$product = null;
$routeCode = '';

if (preg_match('/(?:^|-)کد-([a-z0-9][a-z0-9_-]*)$/iu', $productRouteSlug, $routeCodeMatch)) {
    $routeCode = strtoupper($routeCodeMatch[1]);

    $codeStmt = db()->prepare($productSelectSql . "
        WHERE UPPER(p.code) = UPPER(?)
          AND p.is_active = 1
        LIMIT 1
    ");
    $codeStmt->execute([$routeCode]);
    $product = $codeStmt->fetch();
}

/* Fallback for routes without a parsable product code. */
if (!$product && $productRouteSlug !== '') {
    $routeLookupSql = $productSelectSql . "
        WHERE LOWER(
            REPLACE(
                CASE
                    WHEN TRIM(p.generated_name) LIKE 'جوراب %'
                      OR TRIM(p.generated_name) LIKE 'جوراب-%'
                    THEN TRIM(p.generated_name)
                    ELSE CONCAT('جوراب ', TRIM(p.generated_name))
                END,
                ' ', '-'
            )
        ) = LOWER(?)
          AND p.is_active = 1
        LIMIT 1
    ";

    $routeStmt = db()->prepare($routeLookupSql);
    $routeStmt->execute([$productRouteSlug]);
    $product = $routeStmt->fetch();
}

/* Legacy slug support: old product URLs are redirected to the new canonical URL. */
$legacySlugMatched = false;
if (!$product && $productRouteSlug !== '') {
    $legacyStmt = db()->prepare($productSelectSql . "
        WHERE p.slug = ?
          AND p.is_active = 1
        LIMIT 1
    ");
    $legacyStmt->execute([$productRouteSlug]);
    $product = $legacyStmt->fetch();
    $legacySlugMatched = (bool)$product;
}

if ($product) {
    $canonicalProductSlug = $makeProductRouteSlug($product['generated_name'] ?? '');
    $canonicalProductPath = '/product/' . rawurlencode($canonicalProductSlug) . '/';
    $requestedProductPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
    $hasCanonicalTrailingSlash = str_ends_with($requestedProductPath, '/');

    if ($legacySlugMatched || $productRouteSlug !== $canonicalProductSlug || !$hasCanonicalTrailingSlash) {
        $redirectQuery = (($_GET['from'] ?? '') === 'smart-cart') ? '?from=smart-cart' : '';
        header('Location: ' . $canonicalProductPath . $redirectQuery, true, 301);
        exit;
    }
}

if (!$product) {
    http_response_code(404);
    $pageTitle = 'محصول یافت نشد';
    $pageRobots = 'noindex,follow';
    ob_start();
?>
    <div class="pd-not-found">
        <h1>این محصول پیدا نشد</h1>
        <a href="/products">بازگشت به محصولات</a>
    </div>
<?php
    $content = ob_get_clean();
    require ROOT_PATH . '/views/layouts/main.php';
    exit;
}

$productId = (int)$product['id'];
$stock     = (int)$product['stock'];
$moq       = max(1, (int)$product['base_moq']);
$unitLabel = unit_label($product['unit_code'] ?? 'جفتی');

/* ⭐ بررسی وجود محصول در سبد کاربر */
$cartItemQty = 0;
if (is_customer_logged_in()) {
    $uid = (int)$_SESSION['customer_id'];
    $stmt = db()->prepare("
        SELECT ci.qty FROM cart_items ci
        JOIN carts c ON c.id = ci.cart_id
        WHERE c.user_id = ? AND c.status = 'active' AND ci.product_id = ?
        LIMIT 1
    ");
    $stmt->execute([$uid, $productId]);
    $cartItemQty = (int)$stmt->fetchColumn();
} else {
    // Keep guest cart state visible when the buyer returns to a product page.
    $guestCart = $_SESSION['guest_cart'] ?? [];
    if (is_array($guestCart)) {
        $cartItemQty = max(0, (int)($guestCart[$productId] ?? 0));
    }
}

/* ═══════════════ قیمت‌ها — از PricingService v2 ═══════════════ */

require_once ROOT_PATH . '/app/services/PricingService.php';

$userGroup = current_user_group();

$basePrice = PricingService::getBasePrice(db(), $productId);
$tiersRaw  = PricingService::getTiers(db(), $productId);

/* قیمت‌های نهایی از موتور مرکزی؛ تخفیف گروهی و پله‌ای طبق همان قواعد فعلی */
$tiers = [];
foreach ($tiersRaw as $tier) {
    $tierQty = max($moq, (int)$tier['min_qty']);
    $tierQuote = PricingService::calculate(db(), $productId, $tierQty, $userGroup);
    $tiers[] = [
        'min_qty' => (int)$tier['min_qty'],
        'discount_percent' => (float)$tier['discount_percent'],
        'price' => (int)($tierQuote['unit_price'] ?? $basePrice),
    ];
}

/* قیمت پیش‌فرض بر اساس حداقل سفارش */
$userPricing = PricingService::calculate(db(), $productId, $moq, $userGroup);

/* ═══════════════ همه عکس‌ها ═══════════════ */

$stmt = db()->prepare("
    SELECT id, image_path, alt_text, is_main, sort_order
    FROM product_images
    WHERE product_id = ?
    ORDER BY is_main DESC, sort_order ASC, id ASC
");
$stmt->execute([$productId]);
$productImages = $stmt->fetchAll();

/* ═══════════════ مشخصات ═══════════════ */

$stmt = db()->prepare("
    SELECT spec_key, spec_value
    FROM product_specs
    WHERE product_id = ?
    ORDER BY sort_order, id
");
$stmt->execute([$productId]);
$specs = $stmt->fetchAll();

/*
 * نمایش قیمت بر اساس واحد واقعی فروش:
 * بسته: تعداد جفت از مشخصات محصول
 * جین: ۱۲ جفت
 * جفت: یک جفت
 */
$unitContentCount = 0;
if ($unitLabel === 'بسته') {
    foreach ($specs as $spec) {
        $specKey = preg_replace('/\\s+/u', ' ', trim((string)($spec['spec_key'] ?? '')));
        if (in_array($specKey, ['تعداد در بسته', 'تعداد جفت در بسته', 'تعداد جفت'], true)) {
            $rawCount = preg_replace('/[^0-9۰-۹٠-٩]/u', '', (string)($spec['spec_value'] ?? ''));
            $rawCount = strtr($rawCount, [
                '۰' => '0',
                '۱' => '1',
                '۲' => '2',
                '۳' => '3',
                '۴' => '4',
                '۵' => '5',
                '۶' => '6',
                '۷' => '7',
                '۸' => '8',
                '۹' => '9',
                '٠' => '0',
                '١' => '1',
                '٢' => '2',
                '٣' => '3',
                '٤' => '4',
                '٥' => '5',
                '٦' => '6',
                '٧' => '7',
                '٨' => '8',
                '٩' => '9'
            ]);
            $unitContentCount = (int)$rawCount;
            if ($unitContentCount > 0) break;
        }
    }
} elseif ($unitLabel === 'جین') {
    $unitContentCount = 12;
}

if ($unitLabel === 'بسته' && $unitContentCount > 0) {
    $priceUnitPhrase = 'هر بسته ' . $numFa($unitContentCount) . ' جفتی';
} elseif ($unitLabel === 'جین') {
    $priceUnitPhrase = 'هر جین ۱۲ جفتی';
} elseif ($unitLabel === 'جفت') {
    $priceUnitPhrase = 'هر جفت';
} else {
    $priceUnitPhrase = 'هر ' . $unitLabel;
}

/* ═══════════════ وضعیت موجودی ═══════════════ */

$inStock  = $stock >= $moq;
$lowStock = $inStock && $stock < ($moq * 2);

$productDisplayName = trim((string)($product['generated_name'] ?? ''));
if ($productDisplayName === '') {
    $productDisplayName = trim((string)($product['name'] ?? ''));
}
if ($productDisplayName !== '' && !preg_match('/^جوراب(?:\s|$)/u', $productDisplayName)) {
    $productDisplayName = 'جوراب ' . $productDisplayName;
}

$pageTitle       = $productDisplayName . ' | رابطی';
$productRouteName = $makeProductRouteSlug($product['generated_name'] ?? '');
$canonicalPath   = '/product/' . rawurlencode($productRouteName) . '/';
$pageDescription = mb_substr(trim((string)($product['description'] ?? '')), 0, 155);

/* ═══════════════ JSON-LD ═══════════════ */

$productUrl = SITE_URL . '/product/' . rawurlencode($productRouteName) . '/';

$pageCanonical = $productUrl;
if (!empty($productImages[0]['image_path'])) {
    $pageOgImage = $productImages[0]['image_path'];
}

/* گزینه‌های قیمت فقط از MOQ و آستانه‌های واقعی ثبت‌شده در جدول تخفیف‌ها ساخته می‌شوند. */
$priceQuantities = [$moq];
foreach ($tiersRaw as $tier) {
    $tierQty = (int)$tier['min_qty'];
    if ($tierQty >= $moq) {
        $priceQuantities[] = $tierQty;
    }
}
$priceQuantities = array_values(array_unique(array_filter($priceQuantities, static fn($qty) => $qty > 0)));
sort($priceQuantities, SORT_NUMERIC);
$priceQuantities = array_slice($priceQuantities, 0, 6);

$pricingRows = [];
foreach ($priceQuantities as $quoteQty) {
    $quote = PricingService::calculate(db(), $productId, (int)$quoteQty, $userGroup);
    $pricingRows[] = [
        'qty' => (int)$quoteQty,
        'unit_price' => (int)($quote['unit_price'] ?? 0),
        'line_total' => (int)($quote['line_total'] ?? 0),
    ];
}

/* مشخصه‌های داخلی سفارش در بخش فنی نمایش داده نمی‌شوند. */
$visibleSpecs = array_values(array_filter(
    $specs,
    static fn($spec) => trim((string)($spec['spec_key'] ?? '')) !== 'واحد سفارش'
));


$irrPrices = [];
if ($basePrice > 0) {
    $irrPrices[] = $basePrice * 10;
}
foreach ($pricingRows as $row) {
    if ($row['unit_price'] > 0) {
        $irrPrices[] = $row['unit_price'] * 10;
    }
}
$irrPrices = array_values(array_unique(array_filter($irrPrices, static fn($price) => $price > 0)));

$productLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'Product',
    'name'     => $productDisplayName,
    'sku'      => (string)($product['code'] ?? ''),
    'url'      => $productUrl,
    'brand'    => ['@type' => 'Brand', 'name' => 'رابطی'],
    'category' => $product['cat_name'],
];

if ($pageDescription !== '') {
    $productLd['description'] = $pageDescription;
}

$ldImages = [];
foreach ($productImages as $img) {
    if (str_starts_with((string)$img['image_path'], '/')) {
        $ldImages[] = SITE_URL . $img['image_path'];
    }
}
if ($ldImages) {
    $productLd['image'] = $ldImages;
}

if ($irrPrices) {
    $productLd['offers'] = [
        '@type'            => count($irrPrices) > 1 ? 'AggregateOffer' : 'Offer',
        'priceCurrency'    => 'IRR',
        'availability'     => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'url'              => $productUrl,
        'eligibleQuantity' => ['@type' => 'QuantitativeValue', 'minValue' => $moq],
        'seller'           => ['@type' => 'Organization', 'name' => 'رابطی'],
    ];
    if (count($irrPrices) > 1) {
        $productLd['offers']['lowPrice']   = min($irrPrices);
        $productLd['offers']['highPrice']  = max($irrPrices);
        $productLd['offers']['offerCount'] = count($irrPrices);
    } else {
        $productLd['offers']['price'] = $irrPrices[0];
    }
}

$crumbs = [
    ['خانه', SITE_URL . '/'],
    ['محصولات', SITE_URL . '/products'],
];
if (!empty($product['parent_slug'])) {
    $crumbs[] = [$product['parent_name'], SITE_URL . '/products?cat=' . rawurlencode($product['parent_slug'])];
}
$crumbs[] = [$product['cat_name'], SITE_URL . '/products?cat=' . rawurlencode($product['cat_slug'])];
$crumbs[] = [$productDisplayName, $productUrl];

$jsonLd = [
    $productLd,
    [
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => array_map(static function ($c, $i) {
            return [
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => $c[0],
                'item'     => $c[1],
            ];
        }, $crumbs, array_keys($crumbs)),
    ],
];

/* ═══════════════ پیشنهادهای محصول (فقط داده واقعی) ═══════════════ */
$relatedProducts = [];
$coPurchasedProducts = [];
$recDb = db();
$recStockSql = 'GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0))';
$recSelect = "SELECT p.id, p.code, p.generated_name, p.brand, p.base_moq,
    p.is_admin_featured, c.name AS cat_name,
    $recStockSql AS available_stock,
    (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id
     ORDER BY pi.is_main DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_path
    FROM products p JOIN categories c ON c.id = p.category_id
    LEFT JOIN inventory inv ON inv.product_id = p.id";
$recWhere = "p.id <> ? AND p.is_active = 1 AND p.status = 'active'
    AND c.is_active = 1 AND TRIM(COALESCE(p.generated_name, '')) <> ''
    AND $recStockSql >= GREATEST(1, COALESCE(p.base_moq, 1))";

// تنها سفارش‌های پرداخت‌شده یا ارسال/تحویل‌شده؛ نه سبد، پیش‌نویس یا لغوشده.
// وضعیت‌های واقعی پروژه در صورت تفاوت باید در این فهرست تنظیم شوند.
$recPaidWhere = "o.status IN ('paid','shipped','delivered','completed')";
$recSalesJoin = '';
$recSalesValue = '0';
try {
    $recOrderColumns = $recDb->query('SHOW COLUMNS FROM orders')->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('payment_status', $recOrderColumns, true)) {
        $recPaidWhere = "(o.payment_status = 'paid' OR $recPaidWhere)
            AND o.status NOT IN ('cancelled','canceled','refunded','failed','draft')";
    }
    $recSalesJoin = " LEFT JOIN (
        SELECT oi.product_id, COUNT(DISTINCT oi.order_id) AS sale_count
        FROM order_items oi JOIN orders o ON o.id = oi.order_id
        WHERE $recPaidWhere GROUP BY oi.product_id
    ) sales ON sales.product_id = p.id";
    $recSalesValue = 'COALESCE(sales.sale_count, 0)';
    $coStmt = $recDb->prepare($recSelect . " JOIN (
        SELECT other_item.product_id, COUNT(DISTINCT o.id) AS together_count
        FROM order_items seed
        JOIN orders o ON o.id = seed.order_id
        JOIN order_items other_item ON other_item.order_id = seed.order_id
        WHERE seed.product_id = ? AND other_item.product_id <> seed.product_id
          AND $recPaidWhere
        GROUP BY other_item.product_id
    ) co ON co.product_id = p.id
    WHERE $recWhere
    ORDER BY co.together_count DESC, p.id DESC LIMIT 4");
    $coStmt->execute([$productId, $productId]);
    $coPurchasedProducts = $coStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Product co-purchase recommendations: ' . $e->getMessage());
    $recSalesJoin = '';
    $recSalesValue = '0';
}

// اولویت: همان زیر دسته، سپس منتخب فروشگاه و سابقه سفارش واقعی.
// در صورت نبود داده فروش، فقط مشابه و منتخب فروشگاه نمایش داده می‌شوند.
$loadRelated = static function ($salesJoin, $salesValue) use ($recDb, $recSelect, $recWhere, $productId, $product, $coPurchasedProducts): array {
    $exclude = array_map(static fn($r) => (int)$r['id'], $coPurchasedProducts);
    $excludeSql = $exclude ? ' AND p.id NOT IN (' . implode(',', array_fill(0, count($exclude), '?')) . ')' : '';
    $sql = str_replace('SELECT p.id,', "SELECT $salesValue AS sale_count, p.id,", $recSelect)
        . $salesJoin . " WHERE $recWhere AND (p.category_id = ? OR p.is_admin_featured = 1 OR $salesValue > 0)"
        . $excludeSql . " ORDER BY (p.category_id = ?) DESC, p.is_admin_featured DESC, sale_count DESC, p.id DESC LIMIT 10";
    $category = (int)$product['category_id'];
    $stmt = $recDb->prepare($sql);
    $stmt->execute(array_merge([$productId, $category], $exclude, [$category]));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
};
try {
    $relatedProducts = $loadRelated($recSalesJoin, $recSalesValue);
} catch (Throwable $e) {
    error_log('Product related recommendations: ' . $e->getMessage());
    try {
        $relatedProducts = $loadRelated('', '0');
    } catch (Throwable $fallbackError) {
        error_log('Product related fallback: ' . $fallbackError->getMessage());
    }
}

$renderRecommendation = static function (array $item, bool $showLabels) use ($h, $moneyFa, $numFa, $makeProductRouteSlug, $userGroup, $recDb): void {
    $name = trim((string)$item['generated_name']);
    if (!preg_match('/^جوراب(?:\s|$)/u', $name)) $name = 'جوراب ' . $name;
    $href = '/product/' . rawurlencode($makeProductRouteSlug($item['generated_name'])) . '/';
    $price = 0;
    try {
        $quote = PricingService::calculate($recDb, (int)$item['id'], max(1, (int)$item['base_moq']), $userGroup);
        $price = (int)($quote['unit_price'] ?? 0);
    } catch (Throwable $e) {
        error_log('Recommendation price: ' . $e->getMessage());
    }
?>
    <article class="rabeti-rec-card">
        <a class="rabeti-rec-image" href="<?= $h($href) ?>" aria-label="<?= $h($name) ?>">
            <?php if (!empty($item['image_path'])): ?>
                <img src="<?= $h($item['image_path']) ?>" alt="<?= $h($name) ?>" loading="lazy" decoding="async">
            <?php else: ?><span aria-hidden="true">🧦</span><?php endif; ?>
        </a>
        <div class="rabeti-rec-body">
            <a class="rabeti-rec-name" href="<?= $h($href) ?>"><?= $h($item['cat_name']) ?></a>
            <?php if (trim((string)$item['brand']) !== ''): ?><span>برند <?= $h($item['brand']) ?></span><?php endif; ?>
            <span>کد <bdi><?= $h($item['code']) ?></bdi></span>
            <?php if ($showLabels && (int)$item['is_admin_featured'] === 1): ?><small class="rabeti-rec-tag">منتخب فروشگاه</small><?php endif; ?>
            <strong class="rabeti-rec-price"><?= $price > 0 ? $moneyFa($price) : 'استعلام قیمت' ?></strong>
            <div class="rabeti-rec-action">
                <a class="rct-view" href="<?= $h($href) ?>">
                    مشاهده محصول
                </a>
            </div>
        </div>
    </article>
<?php
};

ob_start();
?>
<link rel="stylesheet" href="/assets/css/product-cart.css?v=1026">
<nav class="pd-breadcrumb" aria-label="مسیر صفحه">
    <a href="/">خانه</a>
    <span aria-hidden="true">›</span>
    <a href="/products">محصولات</a>
    <?php if (!empty($product['parent_slug'])): ?>
        <span aria-hidden="true">›</span>
        <a href="/products?cat=<?= $h($product['parent_slug']) ?>"><?= $h($product['parent_name']) ?></a>
    <?php endif; ?>
    <span aria-hidden="true">›</span>
    <a href="/products?cat=<?= $h($product['cat_slug']) ?>"><?= $h($product['cat_name']) ?></a>
</nav>

<?php if ($fromSmartCart): ?>
    <div class="pd-smart-cart-return-wrap">
        <a class="pd-smart-cart-return" href="/smart-cart" data-smart-cart-return>
            <span aria-hidden="true">↩</span>
            بازگشت به پیشنهاد هوشمند
        </a>
    </div>
    <style>
        .pd-smart-cart-return-wrap {
            display: flex;
            justify-content: flex-start;
            margin: 0 0 14px;
            direction: rtl
        }

        .pd-smart-cart-return {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 36px;
            padding: 7px 13px;
            border: 1px solid rgba(177, 139, 82, .35);
            border-radius: 10px;
            background: #fffdf9;
            color: #765536;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            transition: background .2s, border-color .2s, transform .2s
        }

        .pd-smart-cart-return:hover {
            background: #f7f1e7;
            border-color: #b18b52;
            transform: translateY(-1px)
        }

        .pd-smart-cart-return span {
            font-size: 18px;
            line-height: 1
        }
    </style>
<?php endif; ?>

<section class="pd-product-layout" aria-labelledby="pdProductTitle">
    <!-- تصویر محصول -->
    <div class="pd-gallery <?= count($productImages) > 1 ? 'has-thumbs' : '' ?>" data-pd-gallery>
        <?php if (count($productImages) > 1): ?>
            <div class="pd-gallery-thumbs" aria-label="تصاویر دیگر محصول">
                <?php foreach ($productImages as $index => $image): ?>
                    <button
                        type="button"
                        class="pd-gallery-thumb<?= $index === 0 ? ' is-active' : '' ?>"
                        data-pd-thumb
                        data-index="<?= (int)$index ?>"
                        aria-label="نمایش تصویر <?= $numFa($index + 1) ?>"
                        aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>">
                        <img
                            src="<?= $h($image['image_path']) ?>"
                            alt=""
                            loading="lazy"
                            decoding="async">
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($productImages)): ?>
            <div class="pd-gallery-main" id="pdGalleryMain">
                <img
                    class="pd-main-image"
                    id="pdMainImage"
                    src="<?= $h($productImages[0]['image_path']) ?>"
                    alt="<?= $h($productImages[0]['alt_text'] ?: $productDisplayName) ?>"
                    fetchpriority="high"
                    decoding="async">
                <button type="button" class="pd-image-expand" data-pd-expand aria-label="نمایش بزرگ تصویر">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M8 3H3v5M16 3h5v5M3 16v5h5M21 16v5h-5" />
                    </svg>
                </button>
            </div>
            <div class="pd-gallery-data" hidden>
                <?php foreach ($productImages as $index => $image): ?>
                    <span
                        data-pd-image
                        data-index="<?= (int)$index ?>"
                        data-src="<?= $h($image['image_path']) ?>"
                        data-alt="<?= $h($image['alt_text'] ?: $productDisplayName) ?>"></span>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="pd-gallery-empty" role="img" aria-label="تصویر محصول موجود نیست">
                <span>تصویر محصول موجود نیست</span>
            </div>
        <?php endif; ?>
    </div>

    <!-- نام، وضعیت، قیمت و سفارش -->
    <div class="pd-product-info">
        <div class="pd-product-meta">
            <span class="pd-product-code">کد <?= $h($product['code']) ?></span>
            <span class="pd-meta-separator" aria-hidden="true"></span>
            <?php if ($inStock): ?>
                <span class="pd-stock-status is-available">موجود در انبار</span>
            <?php else: ?>
                <span class="pd-stock-status is-unavailable">ناموجود</span>
            <?php endif; ?>
        </div>

        <h1 class="pd-product-title" id="pdProductTitle"><?= $h($productDisplayName) ?></h1>

        <?php if ($basePrice > 0): ?>
            <section
                class="pd-pricing"
                id="pdPriceBlock"
                data-product-id="<?= $productId ?>"
                data-moq="<?= $moq ?>"
                data-stock="<?= $stock ?>"
                data-unit-price="<?= (int)($userPricing['unit_price'] ?? $basePrice) ?>"
                data-unit-label="<?= $h($unitLabel) ?>">

                <div class="pd-unit-price-card" aria-live="polite">
                    <span class="pd-unit-price-label">قیمت برای <?= $h($priceUnitPhrase) ?></span>
                    <strong class="pd-unit-price-value" id="pdUnitPrice"><?= $moneyFa($userPricing['unit_price'] ?? $basePrice) ?></strong>
                </div>

            </section>
        <?php elseif ($basePrice === 0): ?>
            <div class="pd-no-price">قیمت این محصول به‌زودی اعلام می‌شود.</div>
        <?php else: ?>
            <div class="pd-no-price">برای اطلاع از قیمت تماس بگیرید.</div>
        <?php endif; ?>

        <?php if ($inStock && $basePrice > 0): ?>
            <section
                class="pd-order"
                id="pdOrderBlock"
                data-product-id="<?= $productId ?>"
                data-moq="<?= $moq ?>"
                data-stock="<?= $stock ?>">

                <div id="pdAddState" <?= $cartItemQty > 0 ? ' hidden' : '' ?>>
                    <div class="pd-quantity-control">
                        <label for="pdQtyInput">تعداد سفارش</label>
                        <div class="pd-stepper" data-pd-stepper>
                            <button type="button" data-pd-minus aria-label="کاهش تعداد">−</button>
                            <input
                                id="pdQtyInput"
                                type="text"
                                inputmode="numeric"
                                autocomplete="off"
                                value="<?= $numFa($moq) ?>"
                                aria-label="تعداد <?= $h($unitLabel) ?>">
                            <button type="button" data-pd-plus aria-label="افزایش تعداد">+</button>
                        </div>
                        <small>حداقل سفارش <?= $numFa($moq) ?> <?= $h($unitLabel) ?></small>
                    </div>
                    <button type="button" class="pd-add-to-cart" id="pdAddCartBtn">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="9" cy="20" r="1.5"></circle>
                            <circle cx="18" cy="20" r="1.5"></circle>
                            <path d="M3 3h2l2.4 12.4A2 2 0 009.4 17H18a2 2 0 002-1.6L21.5 8H7"></path>
                        </svg>
                        افزودن به سبد خرید
                    </button>
                </div>

                <div id="pdCartState" <?= $cartItemQty > 0 ? '' : ' hidden' ?>>
                    <div class="pd-quantity-control">
                        <label>تعداد در سبد خرید</label>
                        <div class="pd-stepper" data-pd-cart-stepper>
                            <button type="button" data-pd-cart-minus aria-label="کاهش تعداد در سبد">−</button>
                            <input type="text" id="pdCartQty" value="<?= $numFa(max(1, $cartItemQty)) ?>" readonly aria-label="تعداد در سبد خرید">
                            <button type="button" data-pd-cart-plus aria-label="افزایش تعداد در سبد">+</button>
                            <button type="button" class="pd-remove-from-cart" data-pd-remove aria-label="حذف محصول از سبد">×</button>
                        </div>
                        <div class="rabeti-rec-action">
                            <a class="rct-view" href="<?= $h($href) ?>">
                                مشاهده محصول
                            </a>
                        </div>
            </section>
        <?php elseif (!$inStock): ?>
            <div class="pd-out-of-stock">این محصول در حال حاضر موجود نیست.</div>
        <?php endif; ?>
    </div>

    <!-- مشخصات فنی -->
    <aside class="pd-specifications" aria-labelledby="pdSpecsTitle">
        <h2 id="pdSpecsTitle">مشخصات فنی</h2>
        <?php if ($visibleSpecs): ?>
            <dl class="pd-spec-list">
                <?php foreach ($visibleSpecs as $spec): ?>
                    <div class="pd-spec-row">
                        <dt><?= $h($spec['spec_key']) ?></dt>
                        <dd><?= $h($spec['spec_value']) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php else: ?>
            <p class="pd-spec-empty">مشخصات فنی برای این محصول ثبت نشده است.</p>
        <?php endif; ?>
    </aside>
</section>

<?php if ($relatedProducts || $coPurchasedProducts): ?>
    <style>
        .rabeti-rec-section {
            direction: rtl;
            margin: 24px 0 18px;
            padding: 0;
            min-width: 0;
            color: #4a2c1a
        }

        .rabeti-rec-section:last-of-type {
            margin-bottom: 90px
        }

        .rabeti-rec-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin: 0 0 12px
        }

        .rabeti-rec-heading h2 {
            font-size: clamp(.95rem, 2vw, 1.2rem);
            margin: 0;
            font-weight: 800;
            line-height: 1.7
        }

        .rabeti-rec-heading a {
            font-size: .76rem;
            color: #765536;
            text-decoration: none;
            white-space: nowrap
        }

        .rabeti-rec-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 10px
        }

        .rabeti-rec-grid.is-together {
            grid-template-columns: repeat(4, minmax(0, 1fr))
        }

        .rabeti-rec-card {
            border: 1px solid #e6ded1;
            background: #fffdf9;
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            min-width: 0
        }

        .rabeti-rec-image {
            display: flex;
            align-items: center;
            justify-content: center;
            aspect-ratio: 1/1;
            background: #f7f3ea;
            text-decoration: none;
            overflow: hidden;
            font-size: 2.5rem
        }

        .rabeti-rec-image img {
            width: 100%;
            height: 100%;
            object-fit: contain
        }

        .rabeti-rec-body {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 3px;
            padding: 9px 6px 10px;
            text-align: center;
            flex: 1;
            font-size: .76rem;
            color: #765536;
            overflow-wrap: anywhere
        }

        .rabeti-rec-name {
            color: #4a2c1a;
            font-weight: 800;
            text-decoration: none;
            line-height: 1.6
        }

        .rabeti-rec-tag {
            font-size: .65rem;
            color: #87612b;
            background: #f5ead4;
            padding: 2px 6px;
            border-radius: 5px
        }

        .rabeti-rec-price {
            font-size: .88rem;
            color: #4a2c1a;
            margin-top: auto;
            padding-top: 6px
        }

        .rabeti-rec-action .rct-view:focus-visible,
        .rabeti-rec-name:focus-visible,
        .rabeti-rec-image:focus-visible {
            outline: 2px solid #987342;
            outline-offset: -2px
        }

        @media(max-width:900px) {
            .rabeti-rec-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr))
            }

            .rabeti-rec-grid.is-together {
                grid-template-columns: repeat(4, minmax(0, 1fr))
            }
        }

        @media(max-width:600px) {

            .rabeti-rec-grid,
            .rabeti-rec-grid.is-together {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px
            }

            .rabeti-rec-section {
                margin-top: 18px
            }
        }
    </style>
    <?php if ($relatedProducts): ?>
        <section class="rabeti-rec-section" aria-labelledby="rabetiRelatedTitle">
            <div class="rabeti-rec-heading">
                <h2 id="rabetiRelatedTitle">محصولات مشابه و پیشنهادهای فروشگاه</h2><a href="/products?cat=<?= $h(rawurlencode($product['cat_slug'])) ?>">مشاهده همه</a>
            </div>
            <div class="rabeti-rec-grid">
                <?php foreach ($relatedProducts as $recItem) $renderRecommendation($recItem, true); ?>
            </div>
        </section>
    <?php endif; ?>
    <?php if ($coPurchasedProducts): ?>
        <section class="rabeti-rec-section" aria-labelledby="rabetiTogetherTitle">
            <div class="rabeti-rec-heading">
                <h2 id="rabetiTogetherTitle">دیگران همراه با این محصول، این‌ها را هم خریده‌اند</h2>
            </div>
            <div class="rabeti-rec-grid is-together">
                <?php foreach ($coPurchasedProducts as $recItem) $renderRecommendation($recItem, false); ?>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>

<?php if (!empty($productImages)): ?>
    <div class="pd-lightbox" id="pdLightbox" hidden role="dialog" aria-modal="true" aria-label="نمایش بزرگ تصویر محصول">
        <button type="button" class="pd-lightbox-close" data-pd-lightbox-close aria-label="بستن">×</button>
        <?php if (count($productImages) > 1): ?>
            <button type="button" class="pd-lightbox-nav is-prev" data-pd-lightbox-prev aria-label="تصویر قبلی">‹</button>
        <?php endif; ?>
        <img id="pdLightboxImage" src="<?= $h($productImages[0]['image_path']) ?>" alt="<?= $h($productImages[0]['alt_text'] ?: $productDisplayName) ?>">
        <?php if (count($productImages) > 1): ?>
            <button type="button" class="pd-lightbox-nav is-next" data-pd-lightbox-next aria-label="تصویر بعدی">›</button>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($fromSmartCart): ?>
    <script>
        (function() {
            'use strict';
            var link = document.querySelector('[data-smart-cart-return]');
            if (!link) return;
            var storageKey = 'rabeti.smartCart.return.v1';

            function getSafeReturnUrl() {
                try {
                    var state = JSON.parse(window.sessionStorage.getItem(storageKey) || 'null');
                    if (!state || typeof state.url !== 'string') return '/smart-cart';
                    var target = new URL(state.url, window.location.origin);
                    if (target.origin !== window.location.origin || target.pathname.replace(/\/$/, '') !== '/smart-cart') return '/smart-cart';
                    return target.pathname + target.search + target.hash;
                } catch (error) {
                    return '/smart-cart';
                }
            }

            link.addEventListener('click', function(event) {
                if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                event.preventDefault();

                var canGoBackToSmartCart = false;
                try {
                    var referrer = document.referrer ? new URL(document.referrer) : null;
                    canGoBackToSmartCart = !!referrer &&
                        referrer.origin === window.location.origin &&
                        referrer.pathname.replace(/\/$/, '') === '/smart-cart' &&
                        window.history.length > 1;
                } catch (error) {}

                if (canGoBackToSmartCart) {
                    window.history.back();
                    return;
                }
                window.location.assign(getSafeReturnUrl());
            });
        })();
    </script>
<?php endif; ?>

<script type="application/ld+json">
    <?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
