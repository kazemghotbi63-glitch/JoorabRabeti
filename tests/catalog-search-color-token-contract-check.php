<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$catalog = file_get_contents($root . '/public/assets/css/catalog-filters.css');
$search = file_get_contents($root . '/public/assets/css/search-premium.css');
$listing = file_get_contents($root . '/public/assets/css/product-listing.css');
$tokens = file_get_contents($root . '/public/assets/css/design-tokens.css');

foreach ([$catalog, $search, $listing, $tokens] as $content) {
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read catalog/search CSS token files.');
    }
}

// The base chip remains active; only its unused count badge was retired.
$checks = [
    'catalog and search white surfaces use the canonical surface token' =>
        !preg_match('/#fff(?![0-9a-f])/i', $catalog . $search . $listing) &&
        !preg_match('/#ffffff(?![0-9a-f])/i', $catalog . $search . $listing) &&
        str_contains($catalog . $search . $listing, 'var(--rbt-color-surface)'),
    'catalog text and border colors are centrally tokenized' =>
        str_contains($tokens, '--rbt-catalog-color-text-strong: #70513a;') &&
        str_contains($tokens, '--rbt-catalog-color-border: #e6ddcf;') &&
        !str_contains($catalog, '#70513a') &&
        !str_contains($catalog, '#e6ddcf') &&
        str_contains($catalog, 'var(--rbt-catalog-color-text-strong)') &&
        str_contains($catalog, 'var(--rbt-catalog-color-border)'),
    'search muted color is centrally tokenized' =>
        str_contains($tokens, '--rbt-search-color-muted: #8b7355;') &&
        !str_contains($search, '#8b7355') &&
        str_contains($search, 'var(--rbt-search-color-muted)'),
    'unused search chip and subcategory selectors are removed' =>
        !str_contains($search, '.rp-chip-count') &&
        !str_contains($search, '.rp-subcats-row'),
    'active search chips, category filters and listing grid remain styled' =>
        preg_match('/\\.rp-chip\\s*\\{/', $search) === 1 &&
        str_contains($catalog, '.catalog-toolbar') &&
        str_contains($listing, '.rbt-category-chip-link') &&
        str_contains($search, '.prod-grid'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " catalog/search color token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Catalog/search color token checks passed." . PHP_EOL;
