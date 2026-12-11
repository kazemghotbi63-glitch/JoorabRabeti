<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/services/SmartCartPlanner.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$products = [
    ['id'=>1,'category_group_id'=>10,'moq'=>2,'stock'=>10,'unit_price'=>20,'sales_score'=>100,'name'=>'A1'],
    ['id'=>2,'category_group_id'=>10,'moq'=>2,'stock'=>10,'unit_price'=>10,'sales_score'=>80,'name'=>'A2'],
    ['id'=>3,'category_group_id'=>20,'moq'=>1,'stock'=>10,'unit_price'=>45,'sales_score'=>90,'name'=>'B1'],
    ['id'=>4,'category_group_id'=>30,'moq'=>1,'stock'=>10,'unit_price'=>30,'sales_score'=>30,'name'=>'C1'],
    ['id'=>5,'category_group_id'=>40,'moq'=>5,'stock'=>4,'unit_price'=>1,'sales_score'=>200,'name'=>'out-of-stock'],
    ['id'=>6,'category_group_id'=>50,'moq'=>1,'stock'=>10,'unit_price'=>0,'sales_score'=>300,'name'=>'no-price'],
    ['id'=>7,'category_group_id'=>60,'moq'=>1,'stock'=>10,'unit_price'=>90,'sales_score'=>400,'name'=>'too-expensive'],
];

$plan = SmartCartPlanner::plan($products, 100, 6);
expect($plan['total'] <= 100, 'Planner must never exceed the supplied budget.');
expect($plan['budget'] === 100, 'Budget should be preserved.');
expect($plan['remaining'] === 100 - $plan['total'], 'Remaining budget must reconcile.');
expect(count($plan['items']) <= 6, 'Planner must respect the product-count limit.');
expect(count($plan['items']) >= 2, 'Planner should build a feasible assortment.');
expect(!in_array(5, array_column($plan['items'], 'id'), true), 'Products below MOQ stock must be excluded.');
expect(!in_array(6, array_column($plan['items'], 'id'), true), 'Products without a valid server price must be excluded.');
expect(!in_array(7, array_column($plan['items'], 'id'), true), 'Products whose MOQ cost exceeds budget must be excluded.');

$categories = array_unique(array_column($plan['items'], 'category_group_id'));
expect(count($categories) >= 2, 'The assortment should include more than one category when budget permits.');
expect($plan['items'][0]['category_group_id'] !== $plan['items'][1]['category_group_id'], 'The first assortment picks should come from different categories.');

$empty = SmartCartPlanner::plan($products, 1, 8);
expect($empty['items'] === [] && $empty['total'] === 0 && $empty['remaining'] === 1, 'No affordable products should return an empty, reconciled plan.');

$limited = SmartCartPlanner::plan($products, 1000, 3);
expect(count($limited['items']) <= 3, 'Maximum item count must be capped by caller request.');


$page = file_get_contents(__DIR__ . '/../public/smart-cart.php');
$rewrite = file_get_contents(__DIR__ . '/../public/.htaccess');
$quickOrder = file_get_contents(__DIR__ . '/../public/quick-order.php');
expect($page !== false && strpos($page, "PricingService::calculate") !== false, 'Page must use the authoritative PricingService.');
expect(strpos($page, 'qty_physical') !== false && strpos($page, 'reserved') !== false && strpos($page, 'unsellable') !== false, 'Planner must calculate sellable stock using inventory deductions.');
expect(strpos($page, "o.status IN ('delivered', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari')") !== false, 'Popularity score must use every completed carrier shipment status.');
expect(strpos($page, 'SUM(GREATEST(0, oi.qty - COALESCE(oi.qty_cancelled, 0)))') !== false, 'Popularity and personalization must count partially cancelled lines by their net fulfilled quantity.');
expect(strpos($page, "p.status = 'active'") !== false && strpos($page, 'p.is_active = 1') !== false, 'Planner must exclude inactive products.');
expect(strpos($page, "fetch('/api/cart'") !== false && strpos($page, "'X-CSRF-Token': token") !== false, 'Cart additions must use the existing CSRF-protected API.');
expect(strpos($page, "data.append('action', 'add')") !== false, 'Suggestions must be added using the existing add action.');
expect(strpos($page, 'INSERT INTO orders') === false && strpos($page, 'INSERT INTO invoices') === false, 'Planner must not create orders or invoices.');
expect($rewrite !== false && strpos($rewrite, 'smart-cart.php [L,QSA]') !== false, 'Smart cart route must be registered.');
expect($quickOrder !== false && strpos($quickOrder, 'href="/smart-cart"') !== false, 'Smart cart must be discoverable from quick order.');


$personalized = SmartCartPlanner::plan([
    ['id'=>20,'category_group_id'=>99,'moq'=>1,'stock'=>5,'unit_price'=>50,'sales_score'=>500,'personal_sales_score'=>0],
    ['id'=>21,'category_group_id'=>99,'moq'=>1,'stock'=>5,'unit_price'=>50,'sales_score'=>10,'personal_sales_score'=>2],
], 100, 1);
expect(count($personalized['items']) === 1 && (int)$personalized['items'][0]['id'] === 21, 'Customer purchase history should outrank global popularity within the same category.');

expect(strpos($page, "o.user_id = ?") !== false && strpos($page, "COALESCE(personal.personal_sold, 0) AS personal_sales_score") !== false, 'Personalized purchase history must be scoped to the current customer.');
expect(strpos($page, 'ORDER BY personal_sales_score DESC, sales_score DESC, p.id DESC') !== false, 'Personal purchase history must be applied before the bounded candidate limit.');
expect(strpos($page, "is_customer_logged_in() ? (int)(\$_SESSION['customer_id'] ?? 0) : 0") !== false, 'Guest sessions must use the generic popularity fallback.');


$allocated = SmartCartPlanner::plan($products, 100, 8, [10 => 25, 20 => 75, 30 => 0]);
$allocatedTotals = [];
foreach ($allocated['items'] as $item) {
    $categoryId = (int)$item['category_group_id'];
    $allocatedTotals[$categoryId] = ($allocatedTotals[$categoryId] ?? 0) + (int)$item['line_total'];
}
expect(($allocatedTotals[10] ?? 0) <= 25, 'Category 10 must never exceed its allocated budget.');
expect(($allocatedTotals[20] ?? 0) <= 75, 'Category 20 must never exceed its allocated budget.');
expect(!isset($allocatedTotals[30]), 'A category with zero allocation must not be selected.');
expect($allocated['total'] <= 100, 'Category allocations must also respect the overall budget.');
expect($allocated['remaining'] === 100 - $allocated['total'], 'Allocated plan totals must reconcile.');
expect(strpos($page, "['all' => 'همه گروه‌ها', 'women' => 'زنانه', 'men' => 'مردانه', 'kids' => 'بچگانه']") !== false, 'Smart cart must expose women, men and children groups.');
expect(strpos($page, "c.name LIKE '%بچگانه%'") !== false && strpos($page, "parent.name LIKE '%کودک%'") !== false, 'Children filter must match child and parent category labels.');
expect(strpos($page, '{$genderSql}') !== false && strpos($page, 'name="gender"') !== false, 'Gender selection must be preserved through planning and category allocation.');
expect(strpos($page, 'type="range"') !== false && strpos($page, 'sc-share-slider') !== false, 'Category allocation must use touch-friendly range sliders, not numeric entry fields.');
expect(strpos($page, 'تقسیم مساوی') !== false && strpos($page, 'name="share[') !== false, 'Customers must be able to restore an equal category allocation.');
expect(strpos($page, 'SmartCartPlanner::plan($candidates, $budget, $maxProducts, $categoryBudgets)') !== false, 'Normalized server-side category budgets must be passed to the planner.');
expect(strpos($page, 'preg_match(\'/^\\\\d{1,3}$/\'') !== false, 'Submitted category shares must be validated as bounded numeric values.');

echo "Smart budget cart planner checks passed.\n";
