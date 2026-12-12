<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$product = file_get_contents($root . '/public/product.php');
$api = file_get_contents($root . '/public/api/cart.php');
$layout = file_get_contents($root . '/views/layouts/main.php');
$cartPage = file_get_contents($root . '/public/cart.php');
$sharedCartJs = file_get_contents($root . '/public/assets/js/product-cart.js');
$homePage = file_get_contents($root . '/public/index.php');
$catalogPage = file_get_contents($root . '/public/products.php');
$sharedControls = file_get_contents($root . '/views/product-cart-controls.php');
$priceApi = file_get_contents($root . '/public/api/product-price.php');

$checks = [
    'home and catalog share guest-enabled cart controls' =>
        str_contains($homePage, "views/product-cart-controls.php") &&
        str_contains($catalogPage, "views/product-cart-controls.php") &&
        str_contains($homePage, "product-cart.js") &&
        str_contains($catalogPage, "product-cart.js") &&
        str_contains($sharedControls, 'class="rabeti-cart"'),
    'shared product cart JavaScript never blocks guests behind login' =>
        str_contains($sharedCartJs, "fetch('/api/cart'") &&
        !str_contains($sharedCartJs, 'requireLogin') &&
        !str_contains($sharedCartJs, 'RABETI_AUTH') &&
        str_contains($sharedCartJs, 'X-CSRF-Token'),
    'guest dynamic pricing exposes only regular public prices' =>
        str_contains($priceApi, "\$userGroup = is_customer_logged_in() ? current_user_group() : 'regular'") &&
        !str_contains($priceApi, 'برای مشاهدهٔ قیمت وارد حساب خود شوید'),
    'guest cart quantity is restored on product detail pages' =>
        str_contains($product, "\$_SESSION['guest_cart']") &&
        str_contains($product, "\$cartItemQty = max(0, (int)(\$guestCart[\$productId] ?? 0))"),
    'product add-to-cart posts to the guest-enabled cart API without a login gate' =>
        str_contains($product, 'function postCart(') &&
        str_contains($product, 'Guest cart is supported by /api/cart') &&
        str_contains($product, "fd.append('action', action)") &&
        str_contains($product, "fetch('/api/cart'") &&
        !str_contains($product, 'window.RABETI_AUTH !== true'),
    'guest API supports session cart writes and reads' =>
        str_contains($api, 'saveGuestCart($cart)') &&
        str_contains($api, 'guestCartCount()') &&
        str_contains($api, "\$targetQty = \$action === 'add' ?"),
    'guest cart mutations remain CSRF protected' =>
        str_contains($api, 'verify_csrf();'),
    'price discount is described as purchase savings, not resale profit' =>
        str_contains($product, 'صرفه‌جویی شما در خرید') &&
        !str_contains(substr($product, strpos($product, '<div class="pd-price-meta"'), strpos($product, '<!-- ─── پله‌ها') - strpos($product, '<div class="pd-price-meta"')), 'سود شما'),
    'guest checkout remains enabled in the existing cart page' =>
        str_contains($cartPage, '$isGuestCheckout = !$isCustomer || $isGuestAccount') &&
        str_contains($cartPage, 'checkout_verified_mobile'),
    'guest cart subtotal is calculated from authoritative regular pricing' =>
        str_contains($api, "PricingService::calculate(\$db, (int)\$productId, (int)\$qty, 'regular')"),
    'guest cart summary is present before the first add and hidden when empty' =>
        str_contains($layout, "elseif (!\$isAdmin && !empty(\$_SESSION['guest_cart'])") &&
        str_contains($layout, 'id="desktopCartFloat"') &&
        str_contains($layout, 'id="mobileCartTotal"') &&
        str_contains($layout, 'showDesktopCart') &&
        !str_contains($layout, "\$isCustomer ||"),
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
