<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/cart.css');
$page = file_get_contents($root . '/public/cart.php');

if (!is_string($css) || !is_string($page)) {
    throw new RuntimeException('Unable to read cart CSS usage files.');
}

$legacyClasses = [
    'addr-change-details',
    'summary-note',
    'checkout-disclaimer',
    'addr-list-mini',
];

$checks = [
    'unused cart checkout and address selector branches are removed' =>
        !array_filter($legacyClasses, static fn (string $class): bool => str_contains($css, '.' . $class)),
    'active new-address details disclosure remains styled and present' =>
        str_contains($css, '.addr-new-details') &&
        str_contains($page, 'addr-new-details'),
    'active checkout summary and payment components remain styled' =>
        str_contains($css, '.summary-card') &&
        str_contains($css, '.summary-row') &&
        str_contains($css, '.payment-card'),
    'current address picker and current-address components remain styled' =>
        str_contains($css, '.address-picker-dialog') &&
        str_contains($css, '.address-current-card') &&
        str_contains($page, 'address-picker-dialog'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " cart CSS class usage check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Cart CSS class usage checks passed." . PHP_EOL;
