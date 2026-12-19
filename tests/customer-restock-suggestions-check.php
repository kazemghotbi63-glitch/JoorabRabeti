<?php
declare(strict_types=1);

$source = file_get_contents(__DIR__ . '/../public/account-orders.php');
if ($source === false) {
    fwrite(STDERR, "Unable to read customer orders page.\n");
    exit(1);
}

$checks = [
    'customer-scoped history' => "WHERE o.user_id = ?",
    'delivered orders only' => "o.status = 'delivered'",
    'bounded history window' => 'INTERVAL 365 DAY',
    'repeat-purchase threshold' => 'HAVING COUNT(DISTINCT o.id) >= 2',
    'active product filter' => 'p.is_active = 1',
    'active product status' => "p.status = 'active'",
    'current inventory join' => 'LEFT JOIN inventory inv ON inv.product_id = p.id',
    'minimum order quantity' => '$moq = max(1, (int)$candidate[\'base_moq\'])',
    'inventory availability guard' => '$available < $moq',
    'manual customer decision' => 'مشاهده و بررسی کالا',
    'no automatic order creation' => 'پیشنهاد، نه سفارش خودکار',
    'pricing remains checkout-owned' => 'قیمت و شرایط نهایی فقط در سبد خرید',
];

$failed = [];
foreach ($checks as $label => $needle) {
    if (strpos($source, $needle) === false) {
        $failed[] = $label;
    }
}

if ($failed) {
    fwrite(STDERR, "Smart restock checks failed: " . implode(', ', $failed) . "\n");
    exit(1);
}

echo "Smart customer restock checks passed.\n";
