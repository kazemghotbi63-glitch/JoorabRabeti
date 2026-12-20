<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/search-premium.css');
$page = file_get_contents($root . '/public/products.php');

if (!is_string($css) || !is_string($page)) {
    throw new RuntimeException('Unable to read search category padding contract files.');
}

preg_match('/^\\.rp-search-cats\\s*\\{([^}]*)\\}/m', $css, $categoryChips);

$checks = [
    'category chips use one canonical padding shorthand' =>
        isset($categoryChips[1]) &&
        str_contains($categoryChips[1], 'padding: 2px 3px 8px;') &&
        !str_contains($categoryChips[1], 'padding-top:'),
    'category chip flex, overflow and alignment behavior remain intact' =>
        isset($categoryChips[1]) &&
        str_contains($categoryChips[1], 'display: flex;') &&
        str_contains($categoryChips[1], 'overflow-x: auto;') &&
        str_contains($categoryChips[1], 'flex-wrap: wrap-reverse;') &&
        str_contains($categoryChips[1], 'align-content: flex-end;') &&
        str_contains($categoryChips[1], 'justify-content: center;'),
    'catalog markup still renders the category chip container' =>
        str_contains($page, 'class="rp-search-cats"') &&
        str_contains($page, 'class="rp-chip'),
    'search premium stylesheet remains loaded on the products page' =>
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
    fwrite(STDERR, count($failed) . " search category padding check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Search category padding cascade checks passed." . PHP_EOL;
