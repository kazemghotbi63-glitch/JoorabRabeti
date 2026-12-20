<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$tokens = file_get_contents($root . '/public/assets/css/design-tokens.css');
$searchCss = file_get_contents($root . '/public/assets/css/search-premium.css');
$page = file_get_contents($root . '/public/products.php');
$layout = file_get_contents($root . '/views/layouts/main.php');

if (!is_string($tokens) || !is_string($searchCss) || !is_string($page) || !is_string($layout)) {
    throw new RuntimeException('Unable to read search semantic color token contract files.');
}

$tokenMap = [
    '--rbt-search-color-inset-highlight' => ['rgba(255, 255, 255, 0.9)', 5],
    '--rbt-search-color-inset-shadow' => ['rgba(0, 0, 0, 0.03)', 3],
    '--rbt-search-color-brand-soft' => ['rgba(107, 74, 47, 0.08)', 5],
    '--rbt-search-color-brand-border' => ['rgba(107, 74, 47, 0.12)', 3],
    '--rbt-search-color-brand-emphasis' => ['rgba(107, 74, 47, 0.3)', 3],
    '--rbt-search-color-brand-hover-shadow' => ['rgba(107, 74, 47, 0.14)', 2],
    '--rbt-search-color-brand-active-shadow' => ['rgba(107, 74, 47, 0.16)', 2],
    '--rbt-search-color-brand-focus-shadow' => ['rgba(107, 74, 47, 0.18)', 2],
    '--rbt-search-color-inset-highlight-soft' => ['rgba(255, 255, 255, 0.7)', 2],
    '--rbt-search-color-inset-highlight-active' => ['rgba(255, 255, 255, 0.18)', 2],
    '--rbt-search-color-inset-shadow-strong' => ['rgba(0, 0, 0, 0.1)', 2],
    '--rbt-search-color-shimmer' => ['rgba(255, 255, 255, 0.22)', 2],
    '--rbt-search-color-muted' => ['#8b7355', 2],
];

$checks = [];
foreach ($tokenMap as $name => [$value, $expectedUses]) {
    $checks[$name . ' is defined once with its original value'] =
        substr_count($tokens, $name . ': ' . $value . ';') === 1;
    $checks[$name . ' has the expected search stylesheet consumers'] =
        substr_count($searchCss, 'var(' . $name . ')') === $expectedUses &&
        !str_contains($searchCss, $value);
}

$checks += [
    'existing shared soft-border token replaces the repeated search color' =>
        substr_count($searchCss, 'var(--rbt-color-border-soft)') === 4 &&
        !str_contains($searchCss, 'rgba(107, 74, 47, 0.06)'),
    'white text and white surface use the correct existing semantic tokens' =>
        substr_count($searchCss, 'var(--rbt-color-on-dark)') === 3 &&
        substr_count($searchCss, 'var(--rbt-color-surface)') === 1 &&
        preg_match('/(?<![a-z0-9])#fff(?![a-z0-9])/i', $searchCss) === 0,
    'single-use search palette values remain unchanged' =>
        str_contains($searchCss, '#fffdf9') &&
        str_contains($searchCss, '#f8fafb') &&
        str_contains($searchCss, 'rgba(107, 74, 47, 0.04)') &&
        str_contains($searchCss, 'rgba(107, 74, 47, 0.1)'),
    'design tokens load before the page-specific search stylesheet' =>
        strpos($layout, "'/assets/css/design-tokens.css'") !== false &&
        strpos($layout, '$pageCss ?? []') !== false &&
        strpos($layout, "'/assets/css/design-tokens.css'") < strpos($layout, '$pageCss ?? []') &&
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
    fwrite(STDERR, count($failed) . " search semantic color token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Search premium semantic color token checks passed." . PHP_EOL;
