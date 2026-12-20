<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/product-page.css');
$layout = file_get_contents($root . '/views/layouts/main.php');
$product = file_get_contents($root . '/public/product.php');

if (!is_string($css) || !is_string($layout) || !is_string($product)) {
    throw new RuntimeException('Unable to read product page CSS integration files.');
}

$checks = [
    'product page anchor reset uses zero-specificity where scope' =>
        str_contains($css, ':where(body.pd-page-body a) {'),
    'product page form control reset uses zero-specificity where scope' =>
        str_contains($css, ':where(body.pd-page-body button, body.pd-page-body input) {'),
    'product page component colors and typography no longer rely on important priority' =>
        !preg_match('/\.pd-(?:skip-link|brand|nav|cart-link|account-link|login-button|logout-link|smart-cart-return|remove-from-cart|view-cart|custom-order-link|mobile-nav-item|not-found)[^{]*\{[^}]*!important/s', $css),
    'only hidden-state and intentional motion overrides retain important priority' =>
        preg_match_all('/!important\b/', $css) === 6 &&
        str_contains($css, 'body.pd-page-body [hidden]') &&
        str_contains($css, '.pd-lightbox[hidden]') &&
        str_contains($css, '.pd-auth-overlay[hidden]') &&
        str_contains($css, '@media (max-width: 760px)') &&
        str_contains($css, '@media (prefers-reduced-motion: reduce)'),
    'main product image sizing no longer uses important overrides' =>
        preg_match('/\.pd-main-image\s*\{([^}]*)\}/', $css, $imageRule) === 1 &&
        !str_contains($imageRule[1], '!important') &&
        str_contains($imageRule[1], 'object-fit: contain;'),
    'product page CSS remains conditionally loaded only for detail pages' =>
        str_contains($layout, 'if ($isProductDetailPage)') &&
        str_contains($layout, '/assets/css/product-page.css') &&
        str_contains($layout, 'if (!$isProductDetailPage)') &&
        str_contains($product, "'/assets/css/product-cart.css'") &&
        str_contains($product, "'/assets/css/product-detail-components.css'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " product page cascade contract check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Product page cascade contract checks passed." . PHP_EOL;
