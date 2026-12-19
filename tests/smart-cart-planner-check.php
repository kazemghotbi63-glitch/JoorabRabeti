<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/services/SmartCartPlanner.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$quotas = SmartCartPlanner::allocateProportional(
    ['women' => 80, 'men' => 20, 'kids' => 10],
    25,
    ['women' => 100, 'men' => 100, 'kids' => 100]
);
expect(array_sum($quotas) === 25, 'Package quota must add up to the requested product count.');
expect($quotas['women'] > $quotas['men'] && $quotas['men'] > $quotas['kids'], 'Product quotas must follow the eligible catalog proportions.');
expect($quotas['women'] > 0 && $quotas['men'] > 0 && $quotas['kids'] > 0, 'Every available gender group must receive a place when the package has enough slots.');

$capped = SmartCartPlanner::allocateProportional(
    ['women' => 10, 'men' => 2, 'kids' => 1],
    25,
    ['women' => 10, 'men' => 5, 'kids' => 5]
);
expect($capped === ['women' => 10, 'men' => 5, 'kids' => 5], 'Quota allocation must never exceed the eligible products in a group.');

$diverseProducts = [
    ['id'=>1,'subcategory_id'=>10,'sales_score'=>100],
    ['id'=>2,'subcategory_id'=>10,'sales_score'=>90],
    ['id'=>3,'subcategory_id'=>20,'sales_score'=>80],
    ['id'=>4,'subcategory_id'=>20,'sales_score'=>70],
    ['id'=>5,'subcategory_id'=>30,'sales_score'=>60],
];
$diverse = SmartCartPlanner::selectDiverse(
    $diverseProducts,
    4,
    static fn(array $a, array $b): int => (int)$b['sales_score'] <=> (int)$a['sales_score']
);
expect(count($diverse) === 4, 'Subcategory diversification must return the requested number when enough products exist.');
expect(
    count(array_unique(array_column(array_slice($diverse, 0, 3), 'subcategory_id'))) === 3,
    'The first selected products must cover distinct subcategories before repeating one.'
);

$plannerProducts = [
    ['id'=>101,'category_group_id'=>1,'subcategory_id'=>11,'moq'=>1,'stock'=>10,'unit_price'=>10,'sales_score'=>100],
    ['id'=>102,'category_group_id'=>2,'subcategory_id'=>21,'moq'=>1,'stock'=>10,'unit_price'=>20,'sales_score'=>90],
    ['id'=>103,'category_group_id'=>3,'subcategory_id'=>31,'moq'=>1,'stock'=>10,'unit_price'=>20,'sales_score'=>80],
];
$plan = SmartCartPlanner::plan($plannerProducts, 100, 3, [1=>40,2=>35,3=>25]);
expect(count($plan['items']) === 3, 'All three gender groups must be included when the budget supports their allocation.');
expect($plan['total'] === 50 && $plan['remaining'] === 50, 'Planned totals and remaining budget must reconcile.');

$smartCartSource = file_get_contents(__DIR__ . '/../public/smart-cart.php');
expect(str_contains($smartCartSource, 'COALESCE(root.id, parent.id, c.id) AS root_category_id'), 'Smart cart must resolve products through the parent category hierarchy.');
expect(str_contains($smartCartSource, 'SmartCartPlanner::allocateProportional'), 'Smart cart must allocate product quotas by eligible group volume.');
expect(str_contains($smartCartSource, '$catalogCountSql') && str_contains($smartCartSource, '$categoryCatalogCounts') && str_contains($smartCartSource, 'GROUP BY root_category_id, root_category_name'), 'Default slider percentages must be generated from the full in-stock catalog for every top-level category.');
expect(str_contains($smartCartSource, "['women', 'men', 'kids', 'other']") && str_contains($smartCartSource, 'foreach ($fetchGenderKeys as $fetchGenderKey)'), 'The existing gender filters must continue fetching bestseller and newest candidates separately.');
expect(str_contains($smartCartSource, '$categoryBuckets') && str_contains($smartCartSource, 'category_key'), 'Product selection and allocation must use dynamic top-level category IDs.');
expect(str_contains($smartCartSource, 'SmartCartPlanner::selectDiverse'), 'Smart cart must include products from distinct subcategories.');
expect(str_contains($smartCartSource, "target.closest ? target.closest('#scAddAll')"), 'The add-all action must work when the customer clicks the button icon or text.');
expect(str_contains($smartCartSource, "'economic' => ['label'=>'اقتصادی','popular'=>20,'new'=>5"), 'Economic collection must retain its 20 bestseller + 5 new composition.');
expect(str_contains($smartCartSource, "'balanced' => ['label'=>'متعادل','popular'=>30,'new'=>10"), 'Balanced collection must retain its 30 bestseller + 10 new composition.');
expect(str_contains($smartCartSource, "'professional' => ['label'=>'حرفه‌ای','popular'=>40,'new'=>15"), 'Professional collection must retain its 40 bestseller + 15 new composition.');

echo "Smart cart planner checks passed.\n";
