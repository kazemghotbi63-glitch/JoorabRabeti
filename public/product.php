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

$slug = trim($_GET['slug'] ?? '');

$stmt = db()->prepare("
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
    WHERE p.slug = ?
      AND p.is_active = 1
    LIMIT 1
");

$stmt->execute([$slug]);
$product = $stmt->fetch();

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

/* ═══════════════ وضعیت موجودی ═══════════════ */

$inStock  = $stock >= $moq;
$lowStock = $inStock && $stock < ($moq * 2);

$pageTitle       = $product['name'] . ' | جوراب رابطی';
$canonicalPath   = '/product/' . rawurlencode($product['slug']);
$pageDescription = mb_substr(trim((string)($product['description'] ?? '')), 0, 155);

/* ═══════════════ JSON-LD ═══════════════ */

$productUrl = SITE_URL . '/product/' . rawurlencode($product['slug']);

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
    'name'     => $product['name'],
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
$crumbs[] = [$product['name'], $productUrl];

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

ob_start();
?>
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
                    alt="<?= $h($productImages[0]['alt_text'] ?: $product['name']) ?>"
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
                        data-alt="<?= $h($image['alt_text'] ?: $product['name']) ?>"></span>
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

        <h1 class="pd-product-title" id="pdProductTitle"><?= $h($product['name']) ?></h1>

        <?php if ($basePrice > 0): ?>
            <section
                class="pd-pricing"
                id="pdPriceBlock"
                data-product-id="<?= $productId ?>"
                data-moq="<?= $moq ?>"
                data-stock="<?= $stock ?>"
                data-unit-price="<?= (int)($userPricing['unit_price'] ?? $basePrice) ?>"
                data-unit-label="<?= $h($unitLabel) ?>">

                <div class="pd-pricing-heading">قیمت بر اساس تعداد سفارش</div>

                <div class="pd-price-options" id="pdPriceOptions">
                    <?php foreach ($pricingRows as $row): ?>
                        <button
                            type="button"
                            class="pd-price-option<?= $row['qty'] === $moq ? ' is-selected' : '' ?>"
                            data-pd-price-option
                            data-qty="<?= (int)$row['qty'] ?>"
                            data-total="<?= (int)$row['line_total'] ?>"
                            data-unit="<?= (int)$row['unit_price'] ?>"
                            <?= $row['qty'] > $stock ? 'disabled' : '' ?>>
                            <span class="pd-price-option-qty"><?= $numFa($row['qty']) ?> <?= $h($unitLabel) ?></span>
                            <strong class="pd-price-option-total"><?= $moneyFa($row['line_total']) ?></strong>
                            <small>هر <?= $h($unitLabel) ?>: <?= $moneyFa($row['unit_price']) ?></small>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="pd-current-price" aria-live="polite">
                    <div class="pd-current-price-label">
                        قیمت برای <strong id="pdSelectedQty"><?= $numFa($moq) ?></strong> <?= $h($unitLabel) ?>
                    </div>
                    <strong class="pd-current-price-total" id="pdSelectedTotal"><?= $moneyFa($userPricing['line_total'] ?? ($userPricing['unit_price'] * $moq)) ?></strong>
                    <span class="pd-current-unit-price">
                        هر <?= $h($unitLabel) ?>:
                        <b id="pdUnitPrice"><?= $moneyFa($userPricing['unit_price'] ?? $basePrice) ?></b>
                    </span>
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

                <div id="pdAddState"<?= $cartItemQty > 0 ? ' hidden' : '' ?>>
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

                <div id="pdCartState"<?= $cartItemQty > 0 ? '' : ' hidden' ?>>
                    <div class="pd-quantity-control">
                        <label>تعداد در سبد خرید</label>
                        <div class="pd-stepper" data-pd-cart-stepper>
                            <button type="button" data-pd-cart-minus aria-label="کاهش تعداد در سبد">−</button>
                            <input type="text" id="pdCartQty" value="<?= $numFa(max(1, $cartItemQty)) ?>" readonly aria-label="تعداد در سبد خرید">
                            <button type="button" data-pd-cart-plus aria-label="افزایش تعداد در سبد">+</button>
                            <button type="button" class="pd-remove-from-cart" data-pd-remove aria-label="حذف محصول از سبد">×</button>
                        </div>
                    </div>
                    <a class="pd-view-cart" href="/cart">مشاهده سبد خرید</a>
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

<?php if (!empty($productImages)): ?>
    <div class="pd-lightbox" id="pdLightbox" hidden role="dialog" aria-modal="true" aria-label="نمایش بزرگ تصویر محصول">
        <button type="button" class="pd-lightbox-close" data-pd-lightbox-close aria-label="بستن">×</button>
        <?php if (count($productImages) > 1): ?>
            <button type="button" class="pd-lightbox-nav is-prev" data-pd-lightbox-prev aria-label="تصویر قبلی">‹</button>
        <?php endif; ?>
        <img id="pdLightboxImage" src="<?= $h($productImages[0]['image_path']) ?>" alt="<?= $h($productImages[0]['alt_text'] ?: $product['name']) ?>">
        <?php if (count($productImages) > 1): ?>
            <button type="button" class="pd-lightbox-nav is-next" data-pd-lightbox-next aria-label="تصویر بعدی">›</button>
        <?php endif; ?>
    </div>
<?php endif; ?>

<script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';