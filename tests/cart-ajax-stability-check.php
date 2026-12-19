<?php
declare(strict_types=1);

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$cart = file_get_contents(__DIR__ . '/../public/cart.php');
$cartCss = file_get_contents(__DIR__ . '/../public/assets/css/cart.css');
$productCartJs = file_get_contents(__DIR__ . '/../public/assets/js/product-cart.js');
$productCartCss = file_get_contents(__DIR__ . '/../public/assets/css/product-cart.css');

check(str_contains($cart, 'if (!$isCustomer && $editOrderId === 0'), 'Guest checkout quantity handling remains available.');
check(str_contains($cart, "'removed' => !isset(\$guestCart[\$productId])"), 'Guest cart updates return an AJAX removal state.');
check(!str_contains($cart, "'reload' => true"), 'Guest cart quantity updates no longer request a full page reload.');
check(str_contains($cart, 'const pendingQuantities = new Map()'), 'Rapid quantity clicks are queued per cart item.');
check(str_contains($cart, 'await fetch(\'/cart\''), 'Cart updates are performed asynchronously.');
check(!str_contains($cart, 'window.location.reload()'), 'AJAX quantity update failures do not force a page refresh.');
check(str_contains($cartCss, 'overflow-anchor:none'), 'Cart layout disables browser scroll anchoring during live updates.');
check(str_contains($cart, 'min-height:16px;margin-top:3px;'), 'Line discount space is reserved to prevent vertical layout shifts.');
check(str_contains($cart, 'SalesCommissionService.php') && str_contains($cart, '$marketerOrderMode'), 'Marketer ordering and commission-related cart behavior are preserved.');
check(str_contains($productCartJs, 'priceSequences=Object.create(null)'), 'Product price requests discard stale responses after rapid quantity changes.');
check(str_contains($productCartJs, 'setState(box,qty,qty===0)'), 'Initial cart sync does not reprice every product card and cause layout movement.');
check(str_contains($productCartCss, 'min-height:88px'), 'Product price areas reserve a stable height during quantity-based repricing.');

<<<<<<< HEAD
=======

>>>>>>> 368601b (Update project and remove obsolete files)
echo "Cart AJAX stability checks passed.\n";
