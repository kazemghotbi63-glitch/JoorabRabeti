<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$read = static function (string $relativePath) use ($root): string {
    $path = $root . '/' . ltrim($relativePath, '/');
    $content = file_get_contents($path);

    if (!is_string($content)) {
        throw new RuntimeException('Unable to read required product-page asset: ' . $relativePath);
    }

    return $content;
};

$product = $read('public/product.php');
$layout = $read('views/layouts/main.php');
$productCss = $read('public/assets/css/product-page.css');
$componentCss = $read('public/assets/css/product-detail-components.css');
$productJs = $read('public/assets/js/product-page.js');
$productCartCss = $read('public/assets/css/product-cart.css');
$productsListingPage = $read('public/products.php');
$productCardCss = $read('public/assets/css/product-card.css');
$indexPage = $read('public/index.php');

$checks = [
    'product route renders the current gallery markup' =>
        str_contains($product, 'data-pd-gallery') &&
        str_contains($product, 'class="pd-gallery-main"') &&
        str_contains($product, 'class="pd-gallery-thumbs"'),
    'shared layout loads the dedicated product page stylesheet' =>
        str_contains($layout, "'/assets/css/product-page.css'"),
    'shared layout loads the current product page script' =>
        str_contains($layout, '/assets/js/product-page.js'),
    'gallery script targets the current product gallery contract' =>
        str_contains($productJs, 'data-pd-gallery') &&
        str_contains($productJs, 'pd-lightbox'),
    'product page stylesheet covers gallery and purchase controls' =>
        str_contains($productCss, '.pd-gallery') &&
        str_contains($productCss, '.pd-gallery-main') &&
        str_contains($productCss, '.pd-quantity-control') &&
        str_contains($productCss, '.pd-add-to-cart') &&
        str_contains($productCss, '.pd-lightbox'),
    'product page stylesheet includes responsive and reduced-motion rules' =>
        str_contains($productCss, '@media (max-width: 760px)') &&
        str_contains($productCss, '@media (prefers-reduced-motion: reduce)'),
    'product contact note specificity overrides generic core small text' =>
        str_contains($productCardCss, '.prod-card .prod-price-contact-note {') &&
        preg_match('/^\\.prod-price-contact-note\\s*\\{/m', $productCardCss) === 0,
    'product card pricing uses page cascade without important overrides' =>
        !str_contains($productCardCss, '!important') &&
        str_contains($productCardCss, '.prod-card .prod-price') &&
        str_contains($productCardCss, '.prod-card .prod-price .prod-price-now') &&
        str_contains($indexPage, '/assets/css/product-card.css') &&
        str_contains($productsListingPage, "'/assets/css/product-card.css'"),
    'product listing loads shared cart control styles before product card overrides' =>
        str_contains($productsListingPage, "'/assets/css/product-cart.css'") &&
        strpos($productsListingPage, "'/assets/css/product-cart.css'") < strpos($productsListingPage, "'/assets/css/product-card.css'") &&
        str_contains($productsListingPage, "require ROOT_PATH . '/views/product-cart-controls.php';") &&
        str_contains($productsListingPage, '/assets/js/product-cart.js') &&
        str_contains($productCartCss, '.rabeti-cart .rct-add') &&
        str_contains($productCartCss, '.rabeti-cart .rct-counter'),
    'product cart stylesheet consolidates repeated cart and price-badge rules' =>
        preg_match_all('/^\.rabeti-cart\s*\{/m', $productCartCss) === 1 &&
        preg_match_all('/^\.prod-card \[data-price-box\] \.prod-price-badge\s*\{/m', $productCartCss) === 1 &&
        str_contains($productCartCss, 'min-height: 40px;') &&
        str_contains($productCartCss, 'white-space: nowrap;') &&
        str_contains($productCartCss, 'text-overflow: ellipsis;'),
    'product route separates page layout from recommendation component styles' =>
        str_contains($product, 'product-detail-components.css') &&
        str_contains($productCss, '.pd-smart-cart-return') &&
        !str_contains($componentCss, '.pd-smart-cart-return') &&
        str_contains($componentCss, '.rabeti-rec-section') &&
        str_contains($componentCss, '.rabeti-rec-card'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " product page CSS contract checks failed." . PHP_EOL);
    exit(1);
}

echo "Product page CSS contract checks passed." . PHP_EOL;
