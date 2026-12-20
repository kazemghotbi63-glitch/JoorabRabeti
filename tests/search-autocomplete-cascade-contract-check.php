<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/search-autocomplete.css');
$js = file_get_contents($root . '/public/assets/js/search-autocomplete.js');
$layout = file_get_contents($root . '/views/layouts/main.php');
$page = file_get_contents($root . '/public/products.php');

if (!is_string($css) || !is_string($js) || !is_string($layout) || !is_string($page)) {
    throw new RuntimeException('Unable to read autocomplete cascade contract files.');
}

preg_match('/^body\\.is-products-page \\.r6-search-autocomplete\\s*\\{([^}]*)\\}/m', $css, $pageAutocomplete);
preg_match('/^body\\.is-products-page \\.rp-search-cats,\\s*body\\.is-products-page \\.rp-chip\\s*\\{([^}]*)\\}/m', $css, $pageCatalogLayers);
preg_match('/^body\\.is-products-page \\.rp-search-wrap\\s*\\{([^}]*)\\}/m', $css, $pageSearchWrap);

$checks = [
    'autocomplete stylesheet no longer uses important declarations' =>
        !str_contains($css, '!important'),
    'native hidden attribute is not redundantly overridden in CSS' =>
        !str_contains($css, '.r6-search-autocomplete[hidden]') &&
        str_contains($js, 'state.panel.hidden = true;') &&
        str_contains($js, 'state.panel.hidden = false;'),
    'page-scoped autocomplete layer keeps its higher z-index without important' =>
        isset($pageAutocomplete[1]) &&
        str_contains($pageAutocomplete[1], 'z-index: 99999;') &&
        !str_contains($pageAutocomplete[1], '!important') &&
        str_contains($css, 'z-index: 9999;'),
    'page-scoped catalog chips keep position and low stacking order without important' =>
        isset($pageCatalogLayers[1]) &&
        str_contains($pageCatalogLayers[1], 'position: relative;') &&
        str_contains($pageCatalogLayers[1], 'z-index: 1;') &&
        !str_contains($pageCatalogLayers[1], '!important'),
    'search wrapper remains above catalog chips' =>
        isset($pageSearchWrap[1]) &&
        str_contains($pageSearchWrap[1], 'z-index: 1000;') &&
        str_contains($css, 'z-index: 99999;'),
    'products page class remains supplied by shared layout' =>
        str_contains($layout, 'is-products-page'),
    'autocomplete stylesheet loads before page-specific search CSS' =>
        strpos($layout, "'/assets/css/search-autocomplete.css'") !== false &&
        strpos($layout, '$pageCss ?? []') !== false &&
        strpos($layout, "'/assets/css/search-autocomplete.css'") < strpos($layout, '$pageCss ?? []') &&
        str_contains($page, "'/assets/css/search-premium.css?v=1023'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " autocomplete cascade check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Search autocomplete cascade checks passed." . PHP_EOL;
