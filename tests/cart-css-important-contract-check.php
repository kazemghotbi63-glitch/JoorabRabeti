<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/cart.css');

if (!is_string($css)) {
    throw new RuntimeException('Unable to read cart stylesheet.');
}

$checks = [
    'cart stylesheet retains only the eight documented global stepper overrides' =>
        preg_match_all('/!important\\b/', $css) === 8,
    'cart quantity stepper keeps the required display override' =>
        preg_match('/\\.cart-item-side \\.stepper\\s*\\{[^}]*display:\\s*inline-flex\\s*!important/s', $css) === 1,
    'cart quantity stepper keeps the required alignment override' =>
        preg_match('/\\.cart-item-side \\.stepper\\s*\\{[^}]*justify-content:\\s*center\\s*!important/s', $css) === 1,
    'cart quantity stepper keeps the required width override' =>
        preg_match('/\\.cart-item-side \\.stepper\\s*\\{[^}]*width:\\s*auto\\s*!important/s', $css) === 1,
    'cart quantity input retains the core step-input overrides' =>
        preg_match('/\\.cart-item-side \\.step-num,\\s*\\.cart-item-side \\.step-input\\s*\\{[^}]*width:\\s*25px\\s*!important[^}]*height:\\s*25px\\s*!important[^}]*padding:\\s*0\\s*!important[^}]*border:\\s*0\\s*!important[^}]*font-size:\\s*10px\\s*!important/s', $css) === 1,
    'mobile cart layout rules remain present' =>
        str_contains($css, '@media (max-width: 760px)') &&
        str_contains($css, '.cart-item-side {') &&
        str_contains($css, '.cart-line-total {'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " cart important contract check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Cart important contract checks passed." . PHP_EOL;
