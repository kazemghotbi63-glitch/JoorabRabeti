<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/cart.css');
$tokens = file_get_contents($root . '/public/assets/css/design-tokens.css');
$page = file_get_contents($root . '/public/cart.php');

if (!is_string($css) || !is_string($tokens) || !is_string($page)) {
    throw new RuntimeException('Unable to read cart CSS integration files.');
}

$legacySelectors = [
    '.cart-list {',
    '.cart-summary {',
    '.cart-summary-row {',
    '.cart-summary-row b {',
    '.cart-summary-row.total {',
    '.cart-summary-row.total b {',
    '.cart-checkout-btn {',
    '.cart-continue {',
    '.cart-continue:hover {',
];

$checks = [
    'unused legacy cart selectors are removed' =>
        !array_filter($legacySelectors, static fn (string $selector): bool => str_contains($css, $selector)),
    'undefined legacy variables are removed from cart CSS' =>
        !preg_match('/var\(--(?:r2|cta-d|no)\)/', $css),
    'cart component semantic tokens remain defined centrally' =>
        str_contains($tokens, '--cart-ink:') &&
        str_contains($tokens, '--cart-line:') &&
        str_contains($tokens, '--cart-muted:') &&
        str_contains($tokens, '--cart-gold:') &&
        str_contains($tokens, '--cart-danger:'),
    'active cart item, quantity and warning components remain styled' =>
        str_contains($css, '.cart-item {') &&
        str_contains($css, '.cart-item-side .stepper {') &&
        str_contains($css, '.cart-item-warn {'),
    'cart remove action uses the central danger token' =>
        str_contains($css, '.cart-remove {') &&
        str_contains($css, 'color: var(--cart-danger);'),
    'current merged cart summary markup remains supported' =>
        str_contains($page, 'cart-merged-sidebar') &&
        str_contains($page, 'cart-summary-discount'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " cart legacy CSS contract check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Cart legacy CSS contract checks passed." . PHP_EOL;
