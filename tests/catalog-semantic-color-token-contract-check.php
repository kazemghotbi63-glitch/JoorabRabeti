<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$tokens = file_get_contents($root . '/public/assets/css/design-tokens.css');
$catalog = file_get_contents($root . '/public/assets/css/catalog-filters.css');
$layout = file_get_contents($root . '/views/layouts/main.php');
$page = file_get_contents($root . '/public/products.php');

if (!is_string($tokens) || !is_string($catalog) || !is_string($layout) || !is_string($page)) {
    throw new RuntimeException('Unable to read catalog color token contract files.');
}

$checks = [
    'catalog muted ink token is centrally defined with its exact original value' =>
        substr_count($tokens, '--rbt-catalog-color-ink-muted: #70513a;') === 1,
    'catalog control border token is centrally defined with its exact original value' =>
        substr_count($tokens, '--rbt-catalog-color-control-border: #e6ddcf;') === 1,
    'catalog toolbar and stock filter consume the muted ink token' =>
        substr_count($catalog, 'var(--rbt-catalog-color-ink-muted)') === 2 &&
        !str_contains($catalog, '#70513a'),
    'catalog sort and facet summary consume the control border token' =>
        substr_count($catalog, 'var(--rbt-catalog-color-control-border)') === 2 &&
        !str_contains($catalog, '#e6ddcf'),
    'catalog white surfaces use the existing canonical surface token' =>
        substr_count($catalog, 'var(--rbt-color-surface)') === 3 &&
        !str_contains($catalog, 'background: #fff;'),
    'single-use warm surfaces and interactive swatch values remain unchanged' =>
        str_contains($catalog, 'background: #fffdf9;') &&
        str_contains($catalog, 'background: #fffaf2;') &&
        str_contains($catalog, 'var(--catalog-swatch-color, transparent)'),
    'design tokens load before the page-specific catalog stylesheet' =>
        strpos($layout, "'/assets/css/design-tokens.css'") !== false &&
        strpos($layout, '$pageCss ?? []') !== false &&
        strpos($layout, "'/assets/css/design-tokens.css'") < strpos($layout, '$pageCss ?? []') &&
        str_contains($page, "'/assets/css/catalog-filters.css'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " catalog semantic color token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Catalog semantic color token checks passed." . PHP_EOL;
