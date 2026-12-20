<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$files = [
    $root . '/public/assets/css/product-page.css',
    $root . '/public/assets/css/product-cart.css',
    $root . '/public/assets/css/product-detail-components.css',
];
$tokens = file_get_contents($root . '/public/assets/css/design-tokens.css');

if (!is_string($tokens)) {
    throw new RuntimeException('Unable to read product design tokens.');
}

$css = '';
foreach ($files as $file) {
    $content = file_get_contents($file);
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read ' . $file);
    }
    $css .= "\n" . $content;
}

$colorTokens = [
    '--rbt-product-color-border-soft' => '#eee9e3',
    '--rbt-product-color-border-subtle' => '#eee8e0',
    '--rbt-product-color-muted-strong' => '#9a8b7f',
    '--rbt-product-color-text-secondary' => '#76685e',
    '--rbt-product-color-text-strong' => '#55473e',
    '--rbt-product-color-control-border' => '#e4d4bd',
    '--rbt-product-color-action' => '#806044',
];

$checks = [
    'product white surfaces use the canonical surface token' =>
        !preg_match('/#fff(?![0-9a-f])/i', $css) &&
        str_contains($css, 'var(--rbt-color-surface)'),
    'repeated product palette values are no longer hardcoded' =>
        !array_filter($colorTokens, static fn (string $hex): bool => stripos($css, $hex) !== false) &&
        stripos($css, '#765536') === false,
    'new product semantic color tokens are centrally defined' =>
        !array_filter($colorTokens, static fn (string $hex, string $token): bool =>
            !str_contains($tokens, $token . ': ' . $hex . ';'),
            ARRAY_FILTER_USE_BOTH
        ),
    'product CSS consumes every new semantic color token' =>
        !array_filter(array_keys($colorTokens), static fn (string $token): bool => !str_contains($css, 'var(' . $token . ')')),
    'product brand color uses the existing canonical brand token' =>
        str_contains($css, 'var(--rbt-color-product-brand)'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " product semantic color token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Product semantic color token checks passed." . PHP_EOL;
