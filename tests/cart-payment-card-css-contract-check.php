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
        str_contains($css, 'transition: border-color 0.18s ease,') &&
        str_contains($css, 'background 0.18s ease,') &&
        str_contains($css, 'box-shadow 0.18s ease;') &&
        !str_contains($css, 'transition: all 0.15s;'),
    'active payment card retains success border, surface and focus ring' =>
        str_contains($css, 'border-color: #16a34a;') &&
        str_contains($css, 'background: #f0fdf4;') &&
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
