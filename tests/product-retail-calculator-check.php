<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$product = file_get_contents($root . '/public/product.php');
$css = file_get_contents($root . '/public/assets/css/product-premium.css');

$checks = [
    'retailer calculator is available only when a valid product price exists' =>
        str_contains($product, 'if ($basePrice !== null && $basePrice > 0)') &&
        str_contains($product, 'id="pdRetailCalculator"'),
    'calculator accepts a retailer-entered selling price with accessible guidance' =>
        str_contains($product, 'id="pdRetailSellPrice"') &&
        str_contains($product, 'aria-describedby="pdRetailCalculatorHelp"'),
    'purchase cost is initialized from the current PricingService result' =>
        str_contains($product, 'data-unit-price="<?= (int)$userPricing[\'unit_price\'] ?>"'),
    'dynamic quantity pricing refreshes the calculator purchase cost' =>
        str_contains($product, 'priceBlock.dataset.unitPrice = String(unitPrice)') &&
        str_contains($product, 'updateRetailProfit();'),
    'calculator reports gross profit or loss and sales margin' =>
        str_contains($product, 'var difference = sellingPrice - cost;') &&
        str_contains($product, 'var margin = (difference / sellingPrice) * 100;') &&
        str_contains($product, 'زیان ناخالص هر واحد'),
    'calculator clearly discloses excluded shop overheads' =>
        str_contains($product, 'هزینه‌هایی مانند اجاره، حقوق، مالیات'),
    'calculator has responsive styling and visible keyboard focus' =>
        str_contains($css, '.pd-retail-calculator') &&
        str_contains($css, '.pd-retail-calculator__input:focus-visible') &&
        str_contains($css, '@media (max-width: 480px)'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " product retail calculator checks failed." . PHP_EOL);
    exit(1);
}
echo "Product retail calculator checks passed." . PHP_EOL;
