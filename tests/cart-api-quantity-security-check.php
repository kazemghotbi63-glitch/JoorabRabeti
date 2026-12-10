<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$cartPath = $root . '/public/api/cart.php';
$cart = file_get_contents($cartPath);
if (!is_string($cart)) {
    fwrite(STDERR, "Unable to read public/api/cart.php" . PHP_EOL);
    exit(1);
}

$checks = [
    'authenticated cart rejects unsupported actions' =>
        str_contains($cart, "in_array(\$action, ['add', 'update', 'remove'], true)"),
    'authenticated cart rejects invalid product identifiers' =>
        str_contains($cart, 'if ($productId < 1)'),
    'authenticated cart only accepts active products' =>
        substr_count($cart, 'WHERE p.id=? AND p.is_active=1') >= 2,
    'authenticated cart loads the configured minimum order quantity' =>
        substr_count($cart, 'p.id, p.base_moq') >= 2,
    'authenticated cart validates minimum order quantity' =>
        substr_count($cart, '$targetQty < $minimumQty') >= 2,
    'authenticated cart validates available stock before writes' =>
        substr_count($cart, '$targetQty > $availableStock') >= 2,
    'authenticated cart writes the validated target quantity without double addition' =>
        str_contains($cart, 'ON DUPLICATE KEY UPDATE qty=VALUES(qty)'),
    'authenticated cart update uses the validated target quantity' =>
        str_contains($cart, 'UPDATE cart_items SET qty=? WHERE cart_id=? AND product_id=?')
        && str_contains($cart, '->execute([$targetQty, $cartId, $productId])'),
    'guest cart validation remains in place' =>
        str_contains($cart, '$cart[$productId] = $targetQty')
        && str_contains($cart, 'if ($targetQty < $minimumQty)'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}
if ($failed) {
    fwrite(STDERR, count($failed) . " cart validation checks failed." . PHP_EOL);
    exit(1);
}
echo "All cart quantity validation checks passed." . PHP_EOL;
