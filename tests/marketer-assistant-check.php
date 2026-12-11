<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$schema = file_get_contents($root . '/database/091_marketer_assistants.sql');
$portal = file_get_contents($root . '/public/marketer.php');
$order = file_get_contents($root . '/public/marketer-order.php');
$checkoutOtp = file_get_contents($root . '/public/api/checkout-verification.php');
$cart = file_get_contents($root . '/public/cart.php');
$referral = file_get_contents($root . '/public/referral.php');
$register = file_get_contents($root . '/public/register.php');
$registerApi = file_get_contents($root . '/public/api/register.php');
$appJs = file_get_contents($root . '/public/assets/js/app.js');
$admin = file_get_contents($root . '/public/admin/sales-network.php');
$routes = file_get_contents($root . '/public/.htaccess');
$layout = file_get_contents($root . '/views/layouts/main.php');
$contact = file_get_contents($root . '/public/contact.php');

$checks = [
    'assistant is a distinct, backward-compatible profile type' =>
        str_contains($schema, "ENUM(''marketer'',''assistant'') NOT NULL DEFAULT ''marketer''"),
    'assistant application requires an active marketer invite code' =>
        str_contains($portal, "(\$profileType === 'assistant' && \$referral === '')") &&
        str_contains($portal, "profile_type='marketer'"),
    'marketers can generate a separate assistant invite link' =>
        str_contains($portal, '&type=assistant') &&
        str_contains($portal, 'پیوند دعوت دستیار بازاریاب'),
    'assistant registration continues after four-digit PIN signup' =>
        str_contains($register, "pending_marketer_type") &&
        str_contains($register, "header('Location: ' . \$target)") &&
        str_contains($registerApi, "'redirect' => \$redirect") &&
        str_contains($appJs, '!/^\\d{4,}$/.test(password)') &&
        str_contains($appJs, 'window.location.href = data.redirect;') &&
        str_contains(file_get_contents($root . '/public/api/login.php'), "'redirect' => \$redirect"),
    'assistant order operator is separated from commission owner' =>
        str_contains($order, "'entered_by_marketer_id' => \$marketerId") &&
        str_contains($order, "'marketer_id' => \$salesMarketerId"),
    'assistant OTP validates the operator separately from the parent sales marketer' =>
        str_contains($checkoutOtp, '$contextEnteredById = (int)') &&
        str_contains($checkoutOtp, '$contextEnteredById !== $currentUserId') &&
        str_contains($checkoutOtp, "\$operator['profile_type'] === 'assistant'") &&
        str_contains($checkoutOtp, "\$operator['parent_marketer_id'] === \$contextMarketerId") &&
        str_contains($checkoutOtp, "profile_type='marketer'"),
    'assistant context is preserved by the one-click quick order page' =>
        str_contains(file_get_contents($root . '/public/quick-order.php'), "profile_type'] === 'assistant'") &&
        str_contains(file_get_contents($root . '/public/quick-order.php'), '$contextMarketerId'),
    'assisted order validates operator and parent marketer server-side' =>
        str_contains($cart, '$operatorProfile[\'profile_type\']') &&
        str_contains($cart, '$marketerOrderSalesId') &&
        str_contains($cart, '$salesMarketerId = $marketerOrderSalesId') &&
        str_contains($cart, '$enteredByMarketerId = (int)'),
    'assistant cannot use its internal code as a customer purchase referral' =>
        str_contains($referral, "profile_type='marketer'"),
    'marketer and assistant order entry remains available while commission policy is pending' =>
        !str_contains($order, '$activeCommissionPlan === false') &&
        str_contains($order, '$hasActiveCommissionPlan') &&
        str_contains($order, 'انتساب فروش حفظ خواهد شد') &&
        str_contains($cart, 'if ($activePlanId !== false) $commissionPlanId = (int)$activePlanId;') &&
        str_contains($cart, 'if ($salesMarketerId !== null)'),
    'orders without an approved commission plan are not accrued automatically' =>
        str_contains(file_get_contents($root . '/app/services/SalesCommissionService.php'), 'commission_plan_id') &&
        str_contains(file_get_contents($root . '/app/services/SalesCommissionService.php'), '< 1'),
    'marketers and assistants see only their permitted order history with Jalali dates' =>
        str_contains($portal, 'WHERE o.entered_by_marketer_id=? AND o.sales_marketer_id=?') &&
        str_contains($portal, 'order_sales_network_snapshots') &&
        str_contains($portal, 'operator_name') &&
        str_contains($portal, 'ثبت‌کننده') &&
        str_contains($portal, 'to_jalali(') &&
        str_contains($portal, 'سفارش‌هایی که ثبت کرده‌اید'),
    'admin can distinguish assistant from lead marketer' =>
        str_contains($admin, 'mp.profile_type') &&
        str_contains($admin, 'دستیار بازاریاب'),
    'collaboration route is registered on the contact page, not in global navigation' =>
        str_contains($routes, 'RewriteRule ^marketer/?
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " marketer assistant checks failed." . PHP_EOL);
    exit(1);
}
echo "Marketer assistant checks passed." . PHP_EOL;
) &&
        str_contains($contact, 'href="/marketer"') &&
        !str_contains($layout, 'href="/marketer"') &&
        str_contains($portal, "header('Location: /contact?cooperation=1')"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " marketer assistant checks failed." . PHP_EOL);
    exit(1);
}
echo "Marketer assistant checks passed." . PHP_EOL;
