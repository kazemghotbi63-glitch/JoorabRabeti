<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$checks = [
    'config/auth.php' => [
        'session.use_strict_mode',
        'session.use_only_cookies',
        'request_is_https()',
        'SELECT password_hash, is_active, role FROM users',
        '$expectedRole',
    ],
    'public/.htaccess' => [
        'joorabrabeti\\.ir',
    ],
    'public/api/checkout-verification.php' => [
        'verify_csrf();',
        'if ($currentUser && !$assistedOrder)',
        'random_int(100000, 999999)',
        'password_hash($code, PASSWORD_DEFAULT)',
        'password_verify($code, (string)$verification[\'code_hash\'])',
        'INTERVAL 5 MINUTE',
        'FOR UPDATE',
        "attempts'] >= 5",
        "rate_limit_exceeded('checkout_otp_mobile'",
    ],
    'public/api/cart.php' => [
        'base_moq',
        '$targetQty',
        '$availableStock',
        'p.is_active=1',
    ],
    'public/cart.php' => [
        '$isGuestCheckout = !$isCustomer || $isGuestAccount',
        '$requiresCheckoutOtp = !$isCustomer || $marketerOrderMode;',
        '<?php if ($editOrderId === 0 && $requiresCheckoutOtp): ?>',
        '<span class="pay-on-delivery-badge">پس‌کرایه</span>',
        'checkout_verified_mobile',
        'hash_equals($finalReceiverMobile, $verifiedMobile)',
        'INSERT INTO orders',
    ],
    'app/services/InvoiceSnapshotService.php' => [
        '$buyerProvince',
        'shipping_province',
        '$buyerAddress',
        'shipping_address',
    ],
    'app/services/OrderSmsService.php' => [
        '$patternId = 3040;',
        'orderApprovedVariables($order)',
        "'order'   =>",
    ],
    'database/076_guest_checkout_accounts.sql' => [
        'ADD COLUMN is_guest',
        'MODIFY code_hash VARCHAR(255)',
    ],
    'public/api/guest-order-access.php' => [
        "purpose='guest_order_access'",
        'u.is_guest = 1',
        'password_verify($code',
        'session_regenerate_id(true)',
        'SmsService::sendPattern(',
        '3039,',
        "attempts'] >= 5",
        'expires_at > NOW()',
    ],
    'public/account-orders.php' => [
        'پیگیری سفارش‌های من',
        'guestOrderAccessForm',
        '/api/guest-order-access.php',
        'سوابق سفارش‌ها و پرداخت‌ها',
    ],
    'app/services/ShippingService.php' => [
        'تحویل به شرکت پست تا ۷۲ ساعت کاری',
        'تحویل به تیپاکس تا ۷۲ ساعت کاری',
        'تحویل به باربری تا ۷۲ ساعت کاری',
        "'shipment_label' => 'تحویل به شرکت پست تا ۷۲ ساعت کاری'",
    ],
    'views/layouts/main.php' => [
        '<?php if (empty($hideFooter)): ?><div class="footer-line"></div><?php endif; ?>',
    ],
];

$failures = [];
foreach ($checks as $relative => $needles) {
    $path = $root . '/' . $relative;
    if (!is_file($path)) {
        $failures[] = "Missing file: {$relative}";
        continue;
    }
    $content = file_get_contents($path);
    foreach ($needles as $needle) {
        if (!str_contains($content, $needle)) {
            $failures[] = "Missing expected marker in {$relative}: {$needle}";
        }
    }
}

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "Guest checkout security checks passed." . PHP_EOL;
