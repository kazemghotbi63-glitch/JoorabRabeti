<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$custom = file_get_contents($root . '/public/custom-order.php');
$customCommon = file_get_contents($root . '/public/custom-order-common.php');
$customTrack = file_get_contents($root . '/public/custom-order-track.php');
$customSchema = file_get_contents($root . '/database/009_custom_orders.sql');
$quick = file_get_contents($root . '/public/quick-order.php');
$smart = file_get_contents($root . '/public/smart-cart.php');
$cart = file_get_contents($root . '/public/cart.php');
$checkoutVerify = file_get_contents($root . '/public/api/checkout-verification.php');

$checks = [
    'custom production requests are available without mandatory account registration' =>
        str_contains($custom, '<form class="co-form"') &&
        !str_contains($custom, 'ثبت سفارش اختصاصی فقط برای کاربران عضو') &&
        !str_contains($custom, '$uid === null) {'),
    'guest custom orders are stored without inventing an account owner' =>
        str_contains($custom, 'INSERT INTO custom_orders') &&
        str_contains($custom, '(tracking_code, user_id, ref_product_id') &&
        str_contains($customSchema, '`user_id` int(10) UNSIGNED DEFAULT NULL'),
    'guest custom orders can be tracked with their tracking code and mobile' =>
        str_contains($customCommon, 'tracking_code = ? AND mobile = ? AND user_id IS NULL') &&
        str_contains($customTrack, 'co_find_order_for_user($code, $mobile, $uid)') &&
        str_contains($customTrack, 'co_rate_limit_ok()'),
    'guest custom-order page explains the tracking-code flow' =>
        str_contains($custom, 'پیگیری سفارش با کد و موبایل') &&
        str_contains($custom, 'شماره موبایلی را که ثبت کرده‌اید'),
    'quick order retains its single-button multi-item cart action' =>
        str_contains($quick, 'id="qoAddSelected"') &&
        str_contains($quick, "button.addEventListener('click'") &&
        str_contains($quick, 'selectedRows') &&
        str_contains($quick, "fetch('/api/cart'"),
    'quick order updates existing cart quantities instead of duplicating rows' =>
        str_contains($quick, "currentQty > 0 ? 'update' : 'add'") &&
        str_contains($quick, 'cartData.items[productId] = qty'),
    'smart cart offers all, women, men and children audience groups' =>
        str_contains($smart, "'all' => 'همه گروه‌ها'") &&
        str_contains($smart, "'women' => 'زنانه'") &&
        str_contains($smart, "'men' => 'مردانه'") &&
        str_contains($smart, "'kids' => 'بچگانه'") &&
        str_contains($smart, '$categoryType ='),
    'smart cart identifies children products using the full category and product path' =>
        str_contains($smart, "CONCAT_WS(' ', c.name, parent.name, root.name, p.name)") &&
        str_contains($smart, "LIKE '%بچ%'") &&
        str_contains($smart, "LIKE '%کودک%'") &&
        str_contains($smart, "LIKE '%نوزاد%'"),
    'smart cart exposes the supported audience groups and children classification' =>
        str_contains($smart, "'kids'") &&
        str_contains($smart, "'women'") &&
        str_contains($smart, "'men'") &&
        str_contains($smart, "'بچگانه'"),
    'standard checkout keeps the original final order submission button' =>
        str_contains($cart, 'id="placeOrderForm"') &&
        str_contains($cart, 'id="checkout-btn"') &&
        str_contains($cart, "'place_order'"),
    'guest checkout remains available with a verified mobile rather than account creation' =>
        str_contains($cart, 'guest_checkout_address') &&
        str_contains($cart, 'checkout_verified_mobile') &&
        str_contains($checkoutVerify, 'checkout_otp_mobile'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " guest-shopping and one-click order checks failed." . PHP_EOL);
    exit(1);
}
echo "Guest-shopping and one-click order checks passed." . PHP_EOL;
