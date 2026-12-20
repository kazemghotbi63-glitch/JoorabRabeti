<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/product-cart.css');
$page = file_get_contents($root . '/public/product.php');

if (!is_string($css) || !is_string($page)) {
    throw new RuntimeException('Unable to read product cart CSS usage files.');
}

$legacySelectors = [
    '.prod-card',
    '.prod-price-now',
    '.in-cart-badge',
];

$checks = [
    'unused product-card price and badge rules are removed' =>
        !array_filter($legacySelectors, static fn (string $selector): bool => str_contains($css, $selector)),
    'current product detail cart button and counter remain styled' =>
        str_contains($css, '.rabeti-cart .rct-add') &&
        str_contains($css, '.rabeti-cart .rct-counter') &&
        str_contains($page, 'rabeti-cart'),
    'current recommendation action remains styled and rendered' =>
        str_contains($css, '.rabeti-rec-card .rabeti-rec-action a.rct-view') &&
        str_contains($page, 'rabeti-rec-card') &&
        str_contains($page, 'rct-view'),
    'reduced-motion behavior for product cart controls remains intact' =>
        str_contains($css, '@media (prefers-reduced-motion: reduce)') &&
        str_contains($css, '.rabeti-cart .rct-add:before'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " product cart CSS class usage check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Product cart CSS class usage checks passed." . PHP_EOL;
