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

$page = $read('public/products.php');
$listingCss = $read('public/assets/css/product-listing.css');
$catalogCss = $read('public/assets/css/catalog-filters.css');

preg_match('/<a href="\\/products\\?cat=.*?class="([^"]*)"[^>]*>/', $page, $subcatLink);

$checks = [
    'child category anchor has exactly one class attribute' =>
        isset($subcatLink[0]) &&
        preg_match_all('/\\bclass="/', $subcatLink[0]) === 1,
    'child category anchor preserves its semantic and visual classes together' =>
        isset($subcatLink[1]) &&
        preg_match('/(?:^|\\s)prod-subcat-chip(?:\\s|$)/', $subcatLink[1]) === 1 &&
        preg_match('/(?:^|\\s)rbt-category-chip-link(?:\\s|$)/', $subcatLink[1]) === 1 &&
        !str_contains($page, 'class="prod-subcat-chip" class="rbt-category-chip-link"'),
    'category chip link class has its intended visual rule' =>
        preg_match('/^\\.rbt-category-chip-link\\s*\\{/m', $listingCss) === 1,
    'optional category thumbnail class remains styled and rendered' =>
        preg_match('/^\\.rbt-category-chip-image\\s*\\{/m', $listingCss) === 1 &&
        str_contains($page, 'class="rbt-category-chip-image"'),
    'child category count remains styled and rendered' =>
        preg_match('/^\\.prod-subcat-count\\s*\\{/m', $catalogCss) === 1 &&
        str_contains($page, 'class="prod-subcat-count"'),
    'category chip stylesheet remains loaded on the products page' =>
        str_contains($page, "'/assets/css/product-listing.css'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " product listing category chip check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Product listing category chip checks passed." . PHP_EOL;
