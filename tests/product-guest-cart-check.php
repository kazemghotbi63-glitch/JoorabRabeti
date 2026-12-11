<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$product = file_get_contents($root . '/public/product.php');
$api = file_get_contents($root . '/public/api/cart.php');
$layout = file_get_contents($root . '/views/layouts/main.php');
$cartPage = file_get_contents($root . '/public/cart.php');

$checks = [
    'guest cart quantity is restored on product detail pages' =>
        str_contains($product, "\$_SESSION['guest_cart']") &&
        str_contains($product, "\$cartItemQty = max(0, (int)(\$guestCart[\$productId] ?? 0))"),
    'product add-to-cart does not require an authenticated account' =>
        str_contains($product, 'function postCart(action, qty, onSuccess, button)') &&
        !str_contains($product, "if (window.RABETI_AUTH !== true) {\n                authRequired();\n                return;\n            }"),
    'guest API supports session cart writes and reads' =>
        str_contains($api, 'saveGuestCart($cart)') &&
        str_contains($api, 'guestCartCount()') &&
        str_contains($api, "\$targetQty = \$action === 'add' ?"),
    'guest cart mutations remain CSRF protected' =>
        str_contains($api, 'verify_csrf();'),
    'price discount is described as purchase savings, not resale profit' =>
        str_contains($product, 'صرفه‌جویی شما در خرید') &&
        !str_contains($product, 'سود شما'),
    'guest checkout remains enabled in the existing cart page' =>
        str_contains($cartPage, '$isGuestCheckout = !$isCustomer || $isGuestAccount') &&
        str_contains($cartPage, 'checkout_verified_mobile'),
    'guest cart subtotal is calculated from authoritative regular pricing' =>
        str_contains($api, "PricingService::calculate(\$db, (int)\$productId, (int)\$qty, 'regular')"),
    'guest cart count and floating summary appear only when items exist' =>
        str_contains($layout, "elseif (!\$isAdmin && !empty(\$_SESSION['guest_cart'])") &&
        str_contains($layout, "\$cartCount > 0") && !str_contains($layout, "\$isCustomer ||"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " product guest-cart checks failed." . PHP_EOL);
    exit(1);
}
echo "Product guest-cart checks passed." . PHP_EOL;
