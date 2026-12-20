<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/product-page.css');
$page = file_get_contents($root . '/public/product.php');
$layout = file_get_contents($root . '/views/layouts/main.php');

if (!is_string($css) || !is_string($page) || !is_string($layout)) {
    throw new RuntimeException('Unable to read product page CSS usage files.');
}

$legacyClasses = [
    'pd-unit-price-main',
    'pd-base-price',
    'pd-view-cart',
    'pd-trust-grid',
    'pd-trust-card',
    'pd-custom-order-link',
    'pd-custom-order-arrow',
    'pd-mobile-bottom-nav',
    'pd-mobile-nav-item',
];

$checks = [
    'unused legacy product page classes are absent from CSS' =>
        !array_filter($legacyClasses, static fn (string $class): bool => str_contains($css, '.' . $class)),
    'current product gallery and image remain styled and rendered' =>
        str_contains($css, '.pd-main-image') &&
        str_contains($page, 'pd-main-image') &&
        str_contains($page, 'pd-gallery-main'),
    'current product title and cart controls remain styled and rendered' =>
        str_contains($css, '.pd-product-title') &&
        str_contains($page, 'pd-product-title') &&
        str_contains($css, '.pd-add-to-cart') &&
        str_contains($page, 'pd-add-to-cart'),
    'product detail body class remains supplied by the shared layout' =>
        str_contains($css, 'body.pd-page-body') &&
        str_contains($layout, "'pd-page-body'"),
    'current product stepper remains supported' =>
        str_contains($css, '.pd-stepper') &&
        str_contains($page, 'pd-stepper'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " product CSS class usage check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Product CSS class usage checks passed." . PHP_EOL;
