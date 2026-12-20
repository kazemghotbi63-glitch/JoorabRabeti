<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$read = static function (string $relativePath) use ($root): string {
    $content = file_get_contents($root . '/' . $relativePath);
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read ' . $relativePath);
    }
    return $content;
};

$premium = $read('public/assets/css/search-premium.css');
$autocompleteCss = $read('public/assets/css/search-autocomplete.css');
$autocompleteJs = $read('public/assets/js/search-autocomplete.js');
$page = $read('public/products.php');
$layout = $read('views/layouts/main.php');

$checks = [
    'unused category chip count selectors are removed' =>
        preg_match('/^\\.rp-chip-count\\s*\\{/m', $premium) === 0 &&
        !str_contains($premium, '.rp-chip.is-active .rp-chip-count') &&
        !str_contains($page, 'rp-chip-count') &&
        !str_contains($autocompleteJs, 'rp-chip-count'),
    'misspelled child category row selector is removed from premium search CSS' =>
        !str_contains($premium, '.rp-subcats-row'),
    'actual child category row remains in catalog markup and autocomplete stacking rules' =>
        str_contains($page, 'class="prod-subcats-row"') &&
        str_contains($autocompleteCss, 'body.is-products-page .prod-subcats-row {') &&
        str_contains($autocompleteCss, 'z-index: 1;'),
    'active search chips and product grid keep their autocomplete stacking contract' =>
        str_contains($premium, ".rp-search-cats,\n.prod-grid {") &&
        str_contains($premium, '.rp-chip.is-active') &&
        str_contains($premium, '.rp-search-wrap {') &&
        str_contains($premium, 'z-index: 50;'),
    'page-scoped autocomplete wrapper and suggestion layer remain above catalog content' =>
        str_contains($autocompleteCss, 'body.is-products-page .rp-search-wrap {') &&
        str_contains($autocompleteCss, 'z-index: 1000;') &&
        str_contains($autocompleteCss, 'body.is-products-page .r6-search-autocomplete') &&
        str_contains($autocompleteCss, 'z-index: 99999;') &&
        !str_contains($autocompleteCss, '!important'),
    'premium search remains page-specific and autocomplete stylesheet loads before it' =>
        str_contains($page, "'/assets/css/search-premium.css?v=1023'") &&
        strpos($layout, "'/assets/css/search-autocomplete.css'") !== false &&
        strpos($layout, '$pageCss ?? []') !== false &&
        strpos($layout, "'/assets/css/search-autocomplete.css'") < strpos($layout, '$pageCss ?? []'),
    'autocomplete JavaScript still binds to the catalog search input' =>
        str_contains($autocompleteJs, '#rpSearchInput') &&
        str_contains($page, 'id="rpSearchInput"') &&
        str_contains($page, 'id="rpSearchForm"'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " search premium CSS class check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Search premium CSS class checks passed." . PHP_EOL;
