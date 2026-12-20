<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/product-listing.css');
$tokens = file_get_contents($root . '/public/assets/css/design-tokens.css');
$page = file_get_contents($root . '/public/products.php');
$layout = file_get_contents($root . '/views/layouts/main.php');

if (!is_string($css) || !is_string($tokens) || !is_string($page) || !is_string($layout)) {
    throw new RuntimeException('Unable to read product listing token contract files.');
}

$checks = [
    'category chip surface uses the canonical surface token' =>
        str_contains($css, 'background:var(--rbt-color-surface);') &&
        !str_contains($css, '#fff'),
    'category chip text uses the canonical brand token without legacy fallback' =>
        str_contains($css, 'color:var(--rbt-color-brand-strong);') &&
        !str_contains($css, 'var(--teal-800'),
    'canonical surface and brand tokens are centrally defined' =>
        str_contains($tokens, '--rbt-color-surface: #ffffff;') &&
        str_contains($tokens, '--rbt-color-brand-strong: #4a2c1a;'),
    'category chip visual classes remain present in current catalog markup' =>
        str_contains($page, 'class="prod-subcat-chip rbt-category-chip-link"') &&
        str_contains($page, 'class="rbt-category-chip-image"'),
    'product listing stylesheet remains loaded after shared design tokens' =>
        str_contains($page, "'/assets/css/product-listing.css'") &&
        strpos($layout, "'/assets/css/design-tokens.css'") !== false &&
        strpos($layout, '$pageCss ?? []') !== false &&
        strpos($layout, "'/assets/css/design-tokens.css'") < strpos($layout, '$pageCss ?? []'),
    'unique chip border color remains unchanged' =>
        str_contains($css, 'border:1px solid rgba(168,138,69,.24);'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " product listing token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Product listing semantic token checks passed." . PHP_EOL;
