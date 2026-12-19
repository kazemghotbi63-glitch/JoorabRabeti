<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$catalog = file_get_contents($root . '/public/products.php');
$layout = file_get_contents($root . '/views/layouts/main.php');
$css = file_get_contents($root . '/public/assets/css/storefront-elite.css');

$checks = [
    'catalog uses a bounded page size instead of silently truncating at 60 products' =>
        str_contains($catalog, '$perPage = 24;') &&
        !str_contains($catalog, 'LIMIT 60'),
    'catalog count and product queries share the same category/search/filter constraints' =>
        str_contains($catalog, 'SELECT COUNT(*) " . $fromWhere') &&
        str_contains($catalog, '$sql = "') &&
        str_contains($catalog, '" . $fromWhere . "'),
    'sort values are restricted to a server-side allowlist' =>
        str_contains($catalog, '$sortOrders = [') &&
        str_contains($catalog, 'ORDER BY " . $sortOrders[$sort]'),
    'stock-only filter requires enough available stock to satisfy MOQ' =>
        str_contains($catalog, '$inStockOnly') &&
        str_contains($catalog, 'GREATEST(COALESCE(p.base_moq, 1), 1)'),
    'page offset is computed from a validated page number' =>
        str_contains($catalog, 'FILTER_VALIDATE_INT') &&
        str_contains($catalog, '$offset = ($pageNumber - 1) * $perPage'),
    'pagination preserves category, search, sort and stock filters' =>
        str_contains($catalog, '$paginationParams[\'cat\']') &&
        str_contains($catalog, '$paginationParams[\'q\']') &&
        str_contains($catalog, '$paginationParams[\'sort\']') &&
        str_contains($catalog, '$paginationParams[\'in_stock\']'),
    'search and category navigation preserve selected catalog filters' =>
        str_contains($catalog, 'name="sort" value="<?= $h($sort) ?>"') &&
        str_contains($catalog, 'name="in_stock" value="1"') &&
        str_contains($catalog, '$chipParams[\'sort\'] = $sort'),
    'catalog controls are labelled and accessible' =>
        str_contains($catalog, 'for="catalogSort"') &&
        str_contains($catalog, 'aria-label="صفحه‌بندی محصولات"') &&
        str_contains($catalog, 'aria-current="page"'),
    'catalog styles are loaded globally with a refreshed cache key' =>
        str_contains($layout, 'storefront-elite.css?v=2'),
    'catalog controls adapt to narrow mobile screens' =>
        str_contains($css, '.catalog-toolbar') &&
        str_contains($css, '@media (max-width: 680px)') &&
        str_contains($css, '.catalog-pagination'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}
if ($failed) {
    fwrite(STDERR, count($failed) . " catalog discovery checks failed." . PHP_EOL);
    exit(1);
}
echo "All catalog discovery checks passed." . PHP_EOL;
