<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$cart = file_get_contents($root . '/public/cart.php');
$css = file_get_contents($root . '/public/assets/css/cart.css');

$checks = [
    'checkout progress navigation is available for non-empty carts' =>
        str_contains($cart, 'class="checkout-progress-nav"') &&
        str_contains($cart, 'aria-label="مراحل ثبت سفارش"'),
    'all three navigation steps point to existing page anchors' =>
        str_contains($cart, 'href="#cart-review"') &&
        str_contains($cart, 'href="#shipping"') &&
        str_contains($cart, 'href="#summary"') &&
        str_contains($cart, 'id="cart-review"') &&
        str_contains($cart, 'id="shipping"') &&
        str_contains($cart, 'id="summary"'),
    'checkout pricing reassurance explains final revalidation' =>
        str_contains($cart, 'موجودی، تخفیف قابل اعمال و هزینه ارسال دوباره بررسی می‌شود'),
    'mobile navigation supports horizontal scrolling without page overflow' =>
        str_contains($css, '.checkout-progress-nav') &&
        str_contains($css, 'overflow-x: auto') &&
        str_contains($css, 'overscroll-behavior-x: contain'),
    'navigation supports keyboard focus and reduced motion' =>
        str_contains($css, '.checkout-progress-nav__step:focus-visible') &&
        str_contains($css, 'prefers-reduced-motion: reduce'),
    'checkout targets are offset for in-page navigation' =>
        str_contains($css, '#cart-review,') &&
        str_contains($css, 'scroll-margin-top: 24px'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " checkout navigation checks failed." . PHP_EOL);
    exit(1);
}
echo "Checkout navigation checks passed." . PHP_EOL;
