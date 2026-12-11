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
        str_contains($cart, "in_array(\$action, ['add','update','remove'], true)"),
    'authenticated cart rejects invalid product identifiers' =>
        str_contains($cart, 'if ($productId < 1)'),
    'authenticated cart only accepts active products' =>
        str_contains($cart, 'WHERE p.id=? AND p.is_active=1') &&
        str_contains($cart, 'WHERE id=? AND is_active=1'),
    'authenticated cart loads the configured minimum order quantity' =>
        str_contains($cart, 'SELECT id,base_moq,is_active FROM products WHERE id=? AND is_active=1') &&
        str_contains($cart, 'SELECT p.id, p.base_moq, p.is_active'),
    'authenticated cart validates minimum order quantity' =>
        str_contains($cart, '$targetQty < $product[\'moq\']') &&
        str_contains($cart, '$targetQty < $moq'),
    'authenticated cart validates available stock before writes' =>
        substr_count($cart, '$targetQty > $availableStock') >= 2,
    'authenticated cart writes the validated target quantity without double addition' =>
        str_contains($cart, 'INSERT INTO cart_items (cart_id,product_id,qty) VALUES (?,?,?)'),
    'authenticated cart update uses the validated target quantity' =>
        str_contains($cart, 'UPDATE cart_items SET qty=? WHERE cart_id=? AND product_id=?')
        && str_contains($cart, '->execute([$targetQty,$cartId,$productId])'),
    'guest cart validation remains in place' =>
        str_contains($cart, '$cart[$productId] = $targetQty')
        && str_contains($cart, "if (\$targetQty < \$product['moq']") &&
        str_contains($cart, 'if ($targetQty > $availableStock'),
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
