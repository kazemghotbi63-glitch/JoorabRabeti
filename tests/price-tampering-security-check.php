<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$paths = [
    'public/cart.php',
    'public/api/cart.php',
    'public/quick-order.php',
    'public/smart-cart.php',
    'public/marketer-order.php',
    'app/services/PricingService.php',
];
$source = [];
foreach ($paths as $path) {
    $full = $root . '/' . $path;
    if (!is_file($full)) {
        fwrite(STDERR, "Missing source file: {$path}" . PHP_EOL);
        exit(1);
    }
    $source[$path] = (string)file_get_contents($full);
}

$clientPricePattern = '/\$_POST\s*\[\s*([\'"])(?:price|unit_price|base_price|line_total|total|discount_percent)\1\s*\]/i';
$clientPriceReads = [];
foreach ($source as $path => $content) {
    if (preg_match($clientPricePattern, $content) === 1) {
        $clientPriceReads[] = $path;
    }
}

$checks = [
    'checkout recalculates line prices from database-backed PricingService' =>
        substr_count($source['public/cart.php'], 'PricingService::calculate($db') >= 4,
    'cart API snapshots use server-side PricingService' =>
        str_contains($source['public/api/cart.php'], 'PricingService::calculate($db'),
    'quick order display uses server-side PricingService' =>
        str_contains($source['public/quick-order.php'], 'PricingService::calculate(db()'),
    'smart cart suggestions use server-side PricingService' =>
        str_contains($source['public/smart-cart.php'], 'PricingService::calculate(db()'),
    'PricingService reads base price from the database' =>
        str_contains($source['app/services/PricingService.php'], 'SELECT base_price FROM products WHERE id = ?'),
    'no checkout or cart flow reads client-submitted monetary fields' =>
        $clientPriceReads === [],
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($clientPriceReads) {
    fwrite(STDERR, 'Client monetary fields read in: ' . implode(', ', $clientPriceReads) . PHP_EOL);
}
if ($failed) {
    fwrite(STDERR, count($failed) . ' price-tampering checks failed.' . PHP_EOL);
    exit(1);
}
echo 'Price-tampering checks passed.' . PHP_EOL;
