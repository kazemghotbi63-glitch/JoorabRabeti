<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$cssPath = $root . '/public/assets/css/cart.css';
$css = file_get_contents($cssPath);

if (!is_string($css)) {
    throw new RuntimeException('Unable to read cart stylesheet.');
}

$checks = [
    'payment card base selector has one canonical rule' =>
        preg_match_all('/^\\.payment-card\\s*\\{/m', $css) === 1,
    'payment card active selector has one canonical rule' =>
        preg_match_all('/^\\.payment-card\\.active\\s*\\{/m', $css) === 1,
    'payment card uses the explicit canonical transition properties' =>
        preg_match('/^\\.payment-card\\s*\\{([^}]*)\\}/m', $css, $paymentCardRule) === 1 &&
        str_contains($paymentCardRule[1], 'transition: border-color 0.18s ease,') &&
        str_contains($paymentCardRule[1], 'background 0.18s ease,') &&
        str_contains($paymentCardRule[1], 'box-shadow 0.18s ease;') &&
        !str_contains($paymentCardRule[1], 'transition: all 0.15s;'),
    'active payment card retains success border, surface and focus ring' =>
        str_contains($css, 'border-color: var(--rbt-cart-color-success-strong);') &&
        str_contains($css, 'background: var(--rbt-cart-color-success-soft);') &&
        str_contains($css, 'box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.07);'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " cart payment-card CSS contract check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Cart payment-card CSS contract checks passed." . PHP_EOL;
