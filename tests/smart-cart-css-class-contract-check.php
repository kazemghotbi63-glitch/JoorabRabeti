<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/smart-cart.css');
$page = file_get_contents($root . '/public/smart-cart.php');

if (!is_string($css) || !is_string($page)) {
    throw new RuntimeException('Unable to read smart cart CSS integration files.');
}

$legacyClasses = [
    'sc-hero-points',
    'sc-group-tabs',
    'sc-budget-details',
    'sc-budget-summary-title',
    'sc-summary-icon',
    'sc-summary-toggle',
    'sc-budget-body',
    'sc-mix-heading',
    'sc-budget-warning',
    'sc-product-select',
    'sc-product-check',
    'sc-check-ui',
    'sc-clear-selection',
    'sc-mode-intro',
];

$checks = [
    'unused legacy smart cart classes are absent from the stylesheet' =>
        !array_filter($legacyClasses, static fn (string $class): bool => str_contains($css, '.' . $class)),
    'current smart cart hero and configuration remain styled' =>
        preg_match('/\\.sc-hero\\s*\\{/', $css) === 1 &&
        str_contains($css, '.sc-config-form') &&
        str_contains($css, '.sc-allocation-list'),
    'current category and product components remain styled' =>
        str_contains($css, '.sc-category-card') &&
        str_contains($css, '.sc-product-list') &&
        str_contains($css, '.sc-product-main'),
    'current selection dock and return animations remain styled' =>
        str_contains($css, '.sc-selection-dock') &&
        str_contains($css, '.sc-selected-chip') &&
        str_contains($css, '.sc-motion-snapshot'),
    'mixed note selectors retain the active engine and availability variants' =>
        str_contains($css, '.sc-engine-note') &&
        str_contains($css, '.sc-availability-note') &&
        !str_contains($css, '.sc-budget-warning'),
    'smart cart page still emits the current component classes' =>
        str_contains($page, 'sc-hero') &&
        str_contains($page, 'sc-config-form') &&
        str_contains($page, 'sc-product-list'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " smart cart CSS class contract check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Smart cart CSS class contract checks passed." . PHP_EOL;
