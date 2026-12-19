<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/quick-order.php');
$api = file_get_contents($root . '/public/api/cart.php');
$layout = file_get_contents($root . '/views/layouts/main.php');
$htaccess = file_get_contents($root . '/public/.htaccess');
$css = file_get_contents($root . '/public/assets/css/quick-order.css');

$checks = [
    'quick order is a public page and does not force customer login' =>
        !str_contains($page, 'is_customer_logged_in()') &&
        str_contains($page, 'require ROOT_PATH . \'/views/layouts/main.php\''),
    'quick order retains its one-button selected-items action' =>
        str_contains($page, 'id="qoAddSelected"') &&
        str_contains($page, "button.addEventListener('click'") &&
        str_contains($page, 'selectedRows'),
    'product search uses parameterized SQL and searches product code' =>
        str_contains($page, 'db()->prepare($sql)') &&
        str_contains($page, 'OR p.code LIKE ?'),
    'product list is bounded and active products only' =>
        str_contains($page, 'WHERE p.is_active = 1') &&
        str_contains($page, 'LIMIT 40'),
    'each product displays minimum order and available stock' =>
        str_contains($page, 'data-moq="<?= $moq ?>"') &&
        str_contains($page, 'data-stock="<?= $stock ?>"'),
    'items below MOQ or without a price cannot be selected' =>
        str_contains($page, '$canAdd = $canOrder && $priceAvailable') &&
        str_contains($page, '$canAdd ? \'\' : \'disabled\''),
    'bulk flow reads current cart before setting quantities' =>
        str_contains($page, "fetch('/api/cart'") &&
        str_contains($page, 'cartData.items[productId]'),
    'existing cart items are updated rather than added twice' =>
        str_contains($page, "currentQty > 0 ? 'update' : 'add'"),
    'cart mutations use the existing CSRF-protected cart API' =>
        str_contains($page, "'X-CSRF-Token': csrfToken") &&
        str_contains($api, 'verify_csrf();'),
    'cart API revalidates MOQ and available stock for both guest and customer updates' =>
        str_contains($api, '$targetQty < $product[\'moq\']') &&
        str_contains($api, '$targetQty > $availableStock') &&
        str_contains($api, '$targetQty < $moq') &&
        str_contains($api, '$targetQty > $availableStock'),
    'quick order route is registered and discoverable in navigation' =>
        str_contains($htaccess, 'RewriteRule ^quick-order/?$') &&
        str_contains($layout, 'href="/quick-order"') &&
        str_contains($layout, 'سفارش سریع'),
    'assistant order context is validated against its parent marketer' =>
        str_contains($page, "profile_type,parent_marketer_id,status") &&
        str_contains($page, "profile_type'] === 'assistant'") &&
        str_contains($page, '$contextMarketerId'),
    'quick order has a responsive mobile layout' =>
        str_contains($css, '@media (max-width: 760px)') &&
        str_contains($css, '.qo-table tbody'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}
if ($failed) {
    fwrite(STDERR, count($failed) . " quick order checks failed." . PHP_EOL);
    exit(1);
}
echo "All quick order checks passed." . PHP_EOL;
