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

$css = $read('public/assets/css/catalog-filters.css');
$page = $read('public/products.php');
$layout = $read('views/layouts/main.php');

preg_match('/^\\.catalog-facet>summary\\s*\\{([^}]*)\\}/m', $css, $baseSummary);
preg_match('/@media\\s*\\(max-width:\\s*680px\\)[\\s\\S]*?\\.catalog-facet>summary\\s*\\{([^}]*)\\}/', $css, $mobileSummary);

$checks = [
    'base catalog facet summary owns the canonical 40px minimum height' =>
        isset($baseSummary[1]) && str_contains($baseSummary[1], 'min-height: 40px;'),
    'mobile facet summary keeps its changed width, padding and font size' =>
        isset($mobileSummary[1]) &&
        str_contains($mobileSummary[1], 'width: 100%;') &&
        str_contains($mobileSummary[1], 'padding: 7px 9px;') &&
        str_contains($mobileSummary[1], 'font-size: .78rem;'),
    'mobile facet summary does not repeat the base minimum height' =>
        isset($mobileSummary[1]) && !str_contains($mobileSummary[1], 'min-height:'),
    'catalog filter stylesheet is loaded on the products page' =>
        str_contains($page, "'/assets/css/catalog-filters.css'"),
    'shared layout loads page-specific catalog CSS after core' =>
        strpos($layout, "'/assets/css/core.css'") !== false &&
        strpos($layout, '$pageCss ?? []') !== false &&
        strpos($layout, "'/assets/css/core.css'") < strpos($layout, '$pageCss ?? []'),
    'brand and color facets retain their native details and panel markup' =>
        substr_count($page, 'class="catalog-facet"') >= 2 &&
        str_contains($page, 'class="catalog-facet-panel"') &&
        str_contains($page, 'class="catalog-facet-option"'),
    'filter interaction still supports outside click and Escape dismissal' =>
        str_contains($page, "addEventListener('pointerdown'") &&
        str_contains($page, "event.key !== 'Escape'") &&
        str_contains($page, "openFacet.removeAttribute('open')"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " catalog filter cascade check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Catalog filter cascade checks passed." . PHP_EOL;
