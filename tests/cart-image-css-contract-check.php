<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/cart.css');

if (!is_string($css)) {
    throw new RuntimeException('Unable to read cart stylesheet.');
}

$matches = [];
preg_match_all('/^\\s*\\.cart-item-img img\\s*\\{([^}]*)\\}/m', $css, $matches);

$checks = [
    'cart item image has one canonical selector rule' => count($matches[0]) === 1,
    'canonical cart item image rule preserves responsive cover behavior' =>
        count($matches[1]) === 1 &&
        str_contains($matches[1][0], 'display: block;') &&
        str_contains($matches[1][0], 'width: 100%;') &&
        str_contains($matches[1][0], 'height: 100%;') &&
        str_contains($matches[1][0], 'object-fit: cover;'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " cart image CSS contract check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Cart image CSS contract checks passed." . PHP_EOL;
