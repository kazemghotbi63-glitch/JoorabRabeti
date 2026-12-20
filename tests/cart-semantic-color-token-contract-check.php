<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/cart.css');
$tokens = file_get_contents($root . '/public/assets/css/design-tokens.css');

if (!is_string($css) || !is_string($tokens)) {
    throw new RuntimeException('Unable to read cart color token files.');
}

$colorTokens = [
    '--rbt-cart-color-border-neutral' => '#e5e7eb',
    '--rbt-cart-color-success-strong' => '#16a34a',
    '--rbt-cart-color-success-soft' => '#f0fdf4',
    '--rbt-cart-color-ink-strong' => '#1f2937',
    '--rbt-cart-color-action-link' => '#2563eb',
    '--rbt-cart-color-muted-neutral' => '#6b7280',
    '--rbt-cart-color-danger-surface' => '#fff6f5',
    '--rbt-cart-color-muted-slate' => '#64748b',
];

$checks = [
    'white surfaces use the canonical surface token' =>
        !preg_match('/#fff(?![0-9a-f])/i', $css) &&
        str_contains($css, 'var(--rbt-color-surface)'),
    'repeated cart colors are no longer hardcoded' =>
        !array_filter($colorTokens, static fn (string $hex): bool => stripos($css, $hex) !== false),
    'cart-specific semantic color tokens are centrally defined' =>
        !array_filter($colorTokens, static fn (string $hex, string $token): bool =>
            !str_contains($tokens, $token . ': ' . $hex . ';'),
            ARRAY_FILTER_USE_BOTH
        ),
    'cart CSS consumes every new semantic token' =>
        !array_filter(array_keys($colorTokens), static fn (string $token): bool => !str_contains($css, 'var(' . $token . ')')),
    'existing invoice and cart border tokens replace their exact legacy values' =>
        str_contains($css, 'var(--rbt-color-invoice-border)') &&
        str_contains($css, 'var(--cart-line)'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " cart semantic color token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Cart semantic color token checks passed." . PHP_EOL;
