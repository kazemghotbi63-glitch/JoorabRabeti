<?php
$__bp = [
    __DIR__ . '/../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        break;
    }
}
unset($__bp, $__b);

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/app/services/PricingService.php';
require_once ROOT_PATH . '/app/services/SmartCartPlanner.php';

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$numFa = static function ($value): string {
    return strtr(number_format((float)$value, 0, '.', ','), [
        '0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹',','=>'٬'
    ]);
};
$moneyFa = static fn($value): string => $numFa($value) . ' تومان';
$normalizeDigits = static function ($value): string {
    return strtr((string)$value, [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        '٬'=>'', ','=>'', ' '=>''
    ]);
};

$packageOptions = [
    'economic' => ['label'=>'اقتصادی','popular'=>20,'new'=>5,'total'=>25,'description'=>'۲۰ محصول پرفروش + ۵ محصول تازه','tagline'=>'شروع هوشمند و کم‌ریسک'],
    'balanced' => ['label'=>'متعادل','popular'=>30,'new'=>10,'total'=>40,'description'=>'۳۰ محصول پرفروش + ۱۰ محصول تازه','tagline'=>'تنوع و گردش فروش متوازن'],
    'professional' => ['label'=>'حرفه‌ای','popular'=>40,'new'=>15,'total'=>55,'description'=>'۴۰ محصول پرفروش + ۱۵ محصول تازه','tagline'=>'تنوع گسترده برای فروشگاه‌های فعال'],
];
$packageKey = isset($_GET['package']) && is_scalar($_GET['package']) ? (string)$_GET['package'] : 'balanced';
if (!isset($packageOptions[$packageKey])) $packageKey = 'balanced';
$package = $packageOptions[$packageKey];

$genderLabels = [
    'all' => 'همه گروه‌ها',
    'women' => 'زنانه',
    'men' => 'مردانه',
    'kids' => 'بچگانه',
];
$genderFilter = isset($_GET['gender']) && is_scalar($_GET['gender']) ? (string)$_GET['gender'] : 'all';
if (!array_key_exists($genderFilter, $genderLabels)) $genderFilter = 'all';

$rawBudget = isset($_GET['budget']) && is_scalar($_GET['budget']) ? $normalizeDigits($_GET['budget']) : '';
$budget = $rawBudget === '' ? 50000000 : (ctype_digit($rawBudget) ? (int)$rawBudget : 0);
$budget = min($budget, 5000000000);
$hasBudget = $budget >= 100000;
$budgetError = !$hasBudget ? 'مبلغ بودجه را به‌صورت عددی و حداقل ۱۰۰٬۰۰۰ تومان وارد کنید.' : '';
$maxProducts = (int)$package['total'];

$genderMatchExpression = "CONCAT_WS(' ', c.name, parent.name, root.name, p.name)";
$genderMatchWomen = "({$genderMatchExpression} LIKE '%زنانه%' OR {$genderMatchExpression} LIKE '%بانوان%' OR {$genderMatchExpression} LIKE '%خانم%')";
$genderMatchMen = "({$genderMatchExpression} LIKE '%مردانه%' OR {$genderMatchExpression} LIKE '%آقایان%' OR {$genderMatchExpression} LIKE '%اقایان%' OR {$genderMatchExpression} LIKE '%آقايان%' OR {$genderMatchExpression} LIKE '%اقايان%')";
$genderMatchKids = "({$genderMatchExpression} LIKE '%بچگانه%' OR {$genderMatchExpression} LIKE '%بچه%' OR {$genderMatchExpression} LIKE '%کودک%' OR {$genderMatchExpression} LIKE '%نوزاد%' OR {$genderMatchExpression} LIKE '%نوجوان%' OR {$genderMatchExpression} LIKE '%دخترانه%' OR {$genderMatchExpression} LIKE '%پسرانه%')";
$genderSqlByKey = [
    'women' => ' AND ' . $genderMatchWomen,
    'men' => ' AND ' . $genderMatchMen,
    'kids' => ' AND ' . $genderMatchKids,
    'other' => ' AND NOT (' . $genderMatchWomen . ' OR ' . $genderMatchMen . ' OR ' . $genderMatchKids . ')',
];
$genderSql = $genderFilter === 'all' ? '' : ($genderSqlByKey[$genderFilter] ?? '');

$genderIdMap = ['women'=>1,'men'=>2,'kids'=>3,'other'=>4];
$genderNameMap = ['women'=>'زنانه','men'=>'مردانه','kids'=>'بچگانه','other'=>'سایر دسته‌ها'];
$genderKeyForRow = static function (array $row): string {
    $text = mb_strtolower(
        (string)($row['root_category_name'] ?? '') . ' ' .
        (string)($row['subcategory_name'] ?? '') . ' ' .
        (string)($row['category_name'] ?? '') . ' ' .
        (string)($row['name'] ?? ''),
        'UTF-8'
    );
    $text = str_replace(['ي','ك','‌'], ['ی','ک',' '], $text);
    if (preg_match('/بچگانه|بچه|کودک|نوزاد|نوجوان|دخترانه|پسرانه|kids|children|infant/u', $text)) return 'kids';
    if (preg_match('/زنانه|بانوان|خانم/u', $text)) return 'women';
    if (preg_match('/مردانه|آقایان|اقایان/u', $text)) return 'men';
    return 'other';
};

$plan = ['items'=>[],'total'=>0,'remaining'=>$budget,'budget'=>$budget];
$eligibleCount = 0;
$candidates = [];
$genderCounts = [];
$genderCatalogCounts = [];
$categoryShares = [];
$categoryBudgets = [];
$genderOptions = [];
$userGroup = current_user_group();
$customerId = is_customer_logged_in() ? (int)($_SESSION['customer_id'] ?? 0) : 0;

if ($hasBudget) {
    $sql = "
        SELECT
            p.id, p.code, p.name, p.slug, p.base_moq, p.base_price, p.unit, p.created_at,
            c.id AS leaf_category_id, c.name AS category_name,
            CASE WHEN root.id IS NOT NULL THEN parent.id ELSE c.id END AS subcategory_id,
            CASE WHEN root.id IS NOT NULL THEN parent.name ELSE c.name END AS subcategory_name,
            COALESCE(root.id, parent.id, c.id) AS root_category_id,
            COALESCE(root.name, parent.name, c.name) AS root_category_name,
            GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS qty_available,
            COALESCE(sold.total_sold, 0) AS sales_score,
            COALESCE(personal.personal_sold, 0) AS personal_sales_score,
            (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
            (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_main DESC, pi.sort_order ASC LIMIT 1) AS image_path
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id AND c.is_active = 1
        LEFT JOIN categories parent ON parent.id = c.parent_id AND parent.is_active = 1
        LEFT JOIN categories root ON root.id = parent.parent_id AND root.is_active = 1
        LEFT JOIN inventory inv ON inv.product_id = p.id
        LEFT JOIN (
            SELECT oi.product_id, SUM(GREATEST(0, oi.qty - COALESCE(oi.qty_cancelled, 0))) AS total_sold
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            WHERE o.status IN ('delivered', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari')
            GROUP BY oi.product_id
        ) sold ON sold.product_id = p.id
        LEFT JOIN (
            SELECT oi.product_id, SUM(GREATEST(0, oi.qty - COALESCE(oi.qty_cancelled, 0))) AS personal_sold
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            WHERE o.user_id = ?
              AND o.status IN ('delivered', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari')
            GROUP BY oi.product_id
        ) personal ON personal.product_id = p.id
        WHERE p.is_active = 1
          AND p.status = 'active'
          /*GENDER_FILTER*/
        ORDER BY personal_sales_score DESC, sales_score DESC, p.id DESC
        LIMIT 60
    ";
    $fetchGenderKeys = $genderFilter === 'all'
        ? ['women', 'men', 'kids', 'other']
        : [$genderFilter];
    $uniqueRows = [];
    foreach ($fetchGenderKeys as $fetchGenderKey) {
        $querySql = str_replace('/*GENDER_FILTER*/', $genderSqlByKey[$fetchGenderKey] ?? '', $sql);
        $productStmt = db()->prepare($querySql);
        $productStmt->execute([$customerId]);
        foreach ($productStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uniqueRows[(int)$row['id']] = $row;
        }

        $newestSql = preg_replace(
            '/ORDER BY personal_sales_score DESC, sales_score DESC, p\.id DESC\s+LIMIT 60/',
            'ORDER BY p.created_at DESC, p.id DESC LIMIT 60',
            $querySql
        );
        if (is_string($newestSql) && $newestSql !== $querySql) {
            $newestStmt = db()->prepare($newestSql);
            $newestStmt->execute([$customerId]);
            foreach ($newestStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $uniqueRows[(int)$row['id']] = $row;
            }
        }
    }
    $rows = array_values($uniqueRows);

    foreach ($rows as $row) {
        $moq = max(1, (int)$row['base_moq']);
        $stock = max(0, (int)$row['qty_available']);
        if ($stock < $moq) continue;

        $genderKey = $genderFilter !== 'all' ? $genderFilter : $genderKeyForRow($row);
        $pricing = PricingService::calculate(db(), (int)$row['id'], $moq, $userGroup);
        $unitPrice = max(0, (int)($pricing['unit_price'] ?? 0));
        if ($unitPrice < 1 || ($unitPrice * $moq) > $budget) continue;

        $genderId = (int)($genderIdMap[$genderKey] ?? $genderIdMap['other']);
        $row['moq'] = $moq;
        $row['stock'] = $stock;
        $row['unit_price'] = $unitPrice;
        $row['line_total'] = $unitPrice * $moq;
        $row['category_group_id'] = $genderId;
        $row['category_group_name'] = (string)($genderNameMap[$genderKey] ?? $genderNameMap['other']);
        $row['gender_key'] = $genderKey;
        $row['subcategory_id'] = (int)($row['subcategory_id'] ?? $row['leaf_category_id'] ?? 0);
        $row['subcategory_name'] = (string)($row['subcategory_name'] ?? $row['category_name'] ?? 'سایر');
        $row['sales_score'] = (int)$row['sales_score'];
        $row['personal_sales_score'] = (int)$row['personal_sales_score'];
        $row['unit_label'] = unit_label($row['unit_code'] ?: $row['unit']);
        $candidates[] = $row;
        $genderCounts[$genderKey] = ($genderCounts[$genderKey] ?? 0) + 1;
    }
    $eligibleCount = count($candidates);

    // Count the full active, stocked catalog by gender for an accurate default budget mix.
    $catalogCountSql = "
        SELECT
            p.name AS name,
            c.name AS category_name,
            CASE WHEN root.id IS NOT NULL THEN parent.name ELSE c.name END AS subcategory_name,
            COALESCE(root.name, parent.name, c.name) AS root_category_name
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id AND c.is_active = 1
        LEFT JOIN categories parent ON parent.id = c.parent_id AND parent.is_active = 1
        LEFT JOIN categories root ON root.id = parent.parent_id AND root.is_active = 1
        LEFT JOIN inventory inv ON inv.product_id = p.id
        WHERE p.is_active = 1
          AND p.status = 'active'
          AND (p.base_price > 0 OR EXISTS (
              SELECT 1 FROM product_prices pp
              WHERE pp.product_id = p.id AND pp.min_qty = 1 AND pp.price > 0
          ))
          AND GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) >= GREATEST(1, p.base_moq)
          {$genderSql}
    ";
    $catalogCountRows = db()->query($catalogCountSql)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($catalogCountRows as $countRow) {
        $countGender = $genderFilter !== 'all' ? $genderFilter : $genderKeyForRow($countRow);
        $genderCatalogCounts[$countGender] = ($genderCatalogCounts[$countGender] ?? 0) + 1;
    }

    // Only show group sliders for groups with eligible, in-stock and server-priced products.
    foreach (['women','men','kids','other'] as $key) {
        if (($genderCounts[$key] ?? 0) > 0) {
            $genderOptions[$key] = [
                'id' => $genderIdMap[$key],
                'label' => $genderNameMap[$key],
                'count' => (int)($genderCatalogCounts[$key] ?? $genderCounts[$key]),
            ];
        }
    }

    // Shares are based on the actual eligible product mix. Customer overrides are normalized server-side.
    $submittedShares = isset($_GET['share']) && is_array($_GET['share']) ? $_GET['share'] : [];
    $shareWeights = [];
    foreach ($genderOptions as $key => $option) {
        $rawShare = $submittedShares[$key] ?? null;
        $shareWeights[$key] = is_scalar($rawShare) && preg_match('/^\d{1,3}$/', (string)$rawShare)
            ? min(100, (int)$rawShare)
            : (int)$option['count'];
    }
    $weightTotal = array_sum($shareWeights);
    if ($weightTotal < 1) {
        foreach ($genderOptions as $key => $option) $shareWeights[$key] = (int)$option['count'];
        $weightTotal = array_sum($shareWeights);
    }

    $floors = [];
    $remainders = [];
    $assigned = 0;
    foreach ($shareWeights as $key => $weight) {
        $exact = $weightTotal > 0 ? ($weight * 100 / $weightTotal) : 0;
        $floors[$key] = (int)floor($exact);
        $remainders[$key] = $exact - floor($exact);
        $assigned += $floors[$key];
    }
    $remainderKeys = array_keys($remainders);
    usort($remainderKeys, static fn($a, $b) => $remainders[$b] <=> $remainders[$a]);
    for ($i = 0; $i < 100 - $assigned && $remainderKeys; $i++) {
        $floors[$remainderKeys[$i % count($remainderKeys)]]++;
    }
    $categoryShares = $floors;

    $budgetAssigned = 0;
    $optionKeys = array_keys($genderOptions);
    foreach ($optionKeys as $index => $key) {
        $groupId = (int)$genderOptions[$key]['id'];
        $allocation = ($index === count($optionKeys) - 1)
            ? max(0, $budget - $budgetAssigned)
            : (int)floor($budget * ((int)($categoryShares[$key] ?? 0)) / 100);
        $budgetAssigned += $allocation;
        $categoryBudgets[$groupId] = $allocation;
    }

    // Split each package into bestseller and new-product quotas, proportionate to the live catalog mix.
    $popularWeights = [];
    $popularCaps = [];
    $genderBuckets = [];
    foreach ($candidates as $candidate) $genderBuckets[$candidate['gender_key']][] = $candidate;
    foreach ($genderBuckets as $key => $bucket) {
        $popularWeights[$key] = (int)($genderCatalogCounts[$key] ?? count($bucket));
        $popularCaps[$key] = count($bucket);
    }
    $popularQuotas = SmartCartPlanner::allocateProportional($popularWeights, (int)$package['popular'], $popularCaps);
    $popularCompare = static function (array $a, array $b): int {
        $personal = (int)$b['personal_sales_score'] <=> (int)$a['personal_sales_score'];
        if ($personal !== 0) return $personal;
        $sales = (int)$b['sales_score'] <=> (int)$a['sales_score'];
        return $sales !== 0 ? $sales : ((int)$b['id'] <=> (int)$a['id']);
    };

    $popularSelected = [];
    $selectedIds = [];
    foreach ($genderBuckets as $key => $bucket) {
        $selected = SmartCartPlanner::selectDiverse($bucket, (int)($popularQuotas[$key] ?? 0), $popularCompare);
        foreach ($selected as $item) {
            $item['is_new'] = 0;
            $popularSelected[] = $item;
            $selectedIds[(int)$item['id']] = true;
        }
    }

    $newBuckets = [];
    $newWeights = [];
    $newCaps = [];
    foreach ($genderBuckets as $key => $bucket) {
        $remainingBucket = array_values(array_filter($bucket, static fn($item) => !isset($selectedIds[(int)$item['id']])));
        $newBuckets[$key] = $remainingBucket;
        $newWeights[$key] = (int)($genderCatalogCounts[$key] ?? count($remainingBucket));
        $newCaps[$key] = count($remainingBucket);
    }
    $newQuotas = SmartCartPlanner::allocateProportional($newWeights, (int)$package['new'], $newCaps);
    $newCompare = static function (array $a, array $b): int {
        $date = strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        return $date !== 0 ? $date : ((int)$b['id'] <=> (int)$a['id']);
    };
    $newSelected = [];
    foreach ($newBuckets as $key => $bucket) {
        $selected = SmartCartPlanner::selectDiverse($bucket, (int)($newQuotas[$key] ?? 0), $newCompare);
        foreach ($selected as $item) {
            $item['is_new'] = 1;
            $newSelected[] = $item;
        }
    }

    $collectionCandidates = array_merge($popularSelected, $newSelected);
    $plan = SmartCartPlanner::plan(
        $collectionCandidates,
        $budget,
        $maxProducts,
        $categoryBudgets
    );
}

$pageTitle = 'سبد خرید هوشمند | رابطی';
$pageDescription = 'پیشنهاد ترکیب خرید عمده بر اساس تنوع واقعی زنانه، مردانه و بچگانه، محصولات پرفروش و تازه‌وارد، بودجه و موجودی.';
$pageRobots = 'noindex,follow';
$pageCss = ['/assets/css/smart-cart.css?v=6'];

$baseQuery = ['package'=>$packageKey,'gender'=>$genderFilter,'budget'=>$budget];
foreach ($categoryShares as $key => $share) $baseQuery['share'][$key] = $share;
$smartUrl = static function (array $changes = []) use ($baseQuery): string {
    return '/smart-cart?' . http_build_query(array_replace_recursive($baseQuery, $changes));
};
$groupUrl = static function (string $group) use ($packageKey, $budget): string {
    return '/smart-cart?' . http_build_query(['package'=>$packageKey,'gender'=>$group,'budget'=>$budget]);
};

ob_start();
?>
<section class="smart-cart-page">
    <header class="sc-hero">
        <div class="sc-hero-copy">
            <span class="sc-eyebrow"><span class="sc-pulse"></span> RABETI SMART ASSISTANT</span>
            <h1>سبد خریدت را هوشمندانه بچین</h1>
            <p>دستیار خرید رابطی، ترکیبی از پرفروش‌ترین‌ها و تازه‌واردها را با توجه به موجودی واقعی، قیمت همکاری و تنوع گروه‌های محصول پیشنهاد می‌دهد.</p>
            <div class="sc-hero-points">
                <span>تحلیل ترکیب کالاها</span>
                <span>تنوع از زیر‌دسته‌ها</span>
                <span>قیمت و موجودی واقعی</span>
            </div>
        </div>
        <div class="sc-hero-orbit" aria-hidden="true">
            <span class="sc-orbit sc-orbit-one"></span>
            <span class="sc-orbit sc-orbit-two"></span>
            <span class="sc-orbit-core">AI</span>
            <i class="sc-orbit-dot dot-one"></i><i class="sc-orbit-dot dot-two"></i><i class="sc-orbit-dot dot-three"></i>
        </div>
    </header>

    <nav class="sc-group-tabs" aria-label="انتخاب گروه محصولات">
        <?php foreach ($genderLabels as $genderKey => $genderLabel): ?>
            <a class="<?= $genderFilter === $genderKey ? 'is-active' : '' ?>"
               href="<?= $h($groupUrl($genderKey)) ?>"
               <?= $genderFilter === $genderKey ? 'aria-current="page"' : '' ?>>
                <?= $h($genderLabel) ?>
                <?php if ($genderKey === 'all'): ?><span>پیشنهاد ترکیبی</span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="sc-package-section" aria-label="انتخاب سطح پیشنهاد">
        <div class="sc-section-heading">
            <div><span class="sc-eyebrow">SMART COLLECTIONS</span><h2>سطح پیشنهادت را انتخاب کن</h2></div>
            <p>هر سطح، ترکیب متفاوتی از کالاهای پرفروش و جدید دارد.</p>
        </div>
        <div class="sc-package-grid">
            <?php foreach ($packageOptions as $key => $option): ?>
                <a class="sc-package-card <?= $packageKey === $key ? 'is-active' : '' ?>"
                   href="<?= $h($smartUrl(['package'=>$key])) ?>"
                   <?= $packageKey === $key ? 'aria-current="page"' : '' ?>>
                    <span class="sc-package-top"><span class="sc-package-name"><?= $h($option['label']) ?></span><?php if ($key === 'balanced'): ?><em>پیشنهاد محبوب</em><?php endif; ?></span>
                    <strong class="sc-package-total"><?= $numFa($option['total']) ?> <small>محصول</small></strong>
                    <span class="sc-package-tagline"><?= $h($option['tagline']) ?></span>
                    <span class="sc-package-breakdown"><b><?= $numFa($option['popular']) ?></b> پرفروش <i>+</i> <b><?= $numFa($option['new']) ?></b> تازه‌وارد</span>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="sc-return-promise"><span aria-hidden="true">✦</span> کالکشن پیشنهادی رابطی؛ با امکان مرجوعی کالاهای فروش‌نرفته طبق شرایط همکاری</div>
    </section>

    <form method="get" action="/smart-cart" class="sc-smart-form" id="scSmartForm">
        <input type="hidden" name="package" value="<?= $h($packageKey) ?>">
        <input type="hidden" name="gender" value="<?= $h($genderFilter) ?>">
        <div class="sc-budget-heading">
            <div><span class="sc-eyebrow">PERSONALIZE YOUR CART</span><h2>بودجه و ترکیب خریدت را تنظیم کن</h2><p>سهم هر گروه بر اساس تعداد محصولات واجد شرایط محاسبه شده؛ می‌توانی آن را تغییر بدهی.</p></div>
            <span class="sc-ai-label"><span></span> تحلیل هوشمند فعال</span>
        </div>
        <div class="sc-budget-input-row">
            <label for="scBudget">بودجه کل خرید (تومان)</label>
            <div class="sc-budget-input-wrap"><input id="scBudget" name="budget" type="text" inputmode="numeric" value="<?= $h($numFa($budget)) ?>" placeholder="مثلاً ۵۰٬۰۰۰٬۰۰۰"><span>تومان</span></div>
        </div>

        <?php if ($genderOptions): ?>
            <div class="sc-mix-heading"><strong>چیدمان بودجه بین گروه‌ها</strong><span>مجموع سهم‌ها: <b id="scShareTotal">۱۰۰٪</b></span></div>
            <div class="sc-allocation-list">
                <?php foreach ($genderOptions as $key => $option): ?>
                    <?php $share = (int)($categoryShares[$key] ?? 0); ?>
                    <label class="sc-allocation-item" data-gender="<?= $h($key) ?>">
                        <span class="sc-allocation-icon" aria-hidden="true"><?= $key === 'women' ? '♀' : ($key === 'men' ? '♂' : ($key === 'kids' ? '✿' : '✦')) ?></span>
                        <span class="sc-allocation-main">
                            <span class="sc-allocation-name"><?= $h($option['label']) ?></span>
                            <small><?= $numFa($option['count']) ?> محصول قابل پیشنهاد</small>
                        </span>
                        <span class="sc-allocation-value"><b class="sc-share-value"><?= $numFa($share) ?>٪</b><small class="sc-share-money"><?= $moneyFa((int)floor($budget * $share / 100)) ?></small></span>
                        <input class="sc-share-slider" type="range" min="0" max="100" step="1" name="share[<?= $h($key) ?>]" value="<?= $share ?>" data-budget="<?= $budget ?>" aria-label="سهم بودجه <?= $h($option['label']) ?>">
                    </label>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="sc-no-groups">در حال حاضر محصول واجد شرایطی با موجودی و قیمت معتبر پیدا نشد.</p>
        <?php endif; ?>

        <div class="sc-smart-form-footer">
            <span>با تغییر بودجه یا درصدها، پیشنهادها دوباره محاسبه می‌شوند.</span>
            <button type="submit"><span>ساخت ترکیب هوشمند</span><b aria-hidden="true">✦</b></button>
        </div>
        <?php if ($budgetError !== ''): ?><p class="sc-form-error" role="alert"><?= $h($budgetError) ?></p><?php endif; ?>
    </form>

    <section class="sc-results" aria-labelledby="sc-results-title">
        <div class="sc-results-heading">
            <div><span class="sc-eyebrow">YOUR SMART ASSORTMENT</span><h2 id="sc-results-title">پیشنهاد اختصاصی رابطی</h2><p>انتخاب بر اساس فروش تحویل‌شده، تازگی کالا، تنوع زیر‌دسته، موجودی و قیمت حساب شما.</p></div>
            <span class="sc-count"><?= $numFa(count($plan['items'])) ?> قلم انتخاب‌شده</span>
        </div>

        <?php if ($categoryShares): ?>
            <div class="sc-mix-summary">
                <strong>ترکیب بودجه انتخابی شما</strong>
                <div class="sc-mix-bars">
                    <?php foreach ($categoryShares as $key => $share): ?>
                        <div class="sc-mix-bar-item">
                            <span><?= $h($genderNameMap[$key] ?? 'سایر') ?> <b><?= $numFa($share) ?>٪</b></span>
                            <i><em style="width:<?= (int)$share ?>%"></em></i>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="sc-totals">
            <div><span>سطح پیشنهاد</span><strong><?= $h($package['label']) ?></strong></div>
            <div><span>تعداد کالا</span><strong><?= $numFa(count($plan['items'])) ?> از <?= $numFa($package['total']) ?></strong></div>
            <div><span>ارزش ترکیب پیشنهادی</span><strong><?= $moneyFa($plan['total']) ?></strong></div>
            <div><span>بودجه باقی‌مانده</span><strong><?= $moneyFa($plan['remaining']) ?></strong></div>
        </div>

        <?php if ($plan['items']): ?>
            <div class="sc-product-list">
                <?php foreach ($plan['items'] as $item): ?>
                    <article class="sc-product" data-product-id="<?= (int)$item['id'] ?>" data-qty="<?= (int)$item['moq'] ?>">
                        <a class="sc-product-image" href="/product/<?= $h($item['slug']) ?>" tabindex="-1" aria-hidden="true">
                            <?php if (!empty($item['image_path'])): ?><img src="<?= $h($item['image_path']) ?>" alt="" loading="lazy" width="88" height="88"><?php else: ?><span>🧦</span><?php endif; ?>
                        </a>
                        <div class="sc-product-main">
                            <div class="sc-product-tags">
                                <span class="sc-category"><?= $h($item['category_group_name']) ?></span>
                                <span class="sc-reason <?= !empty($item['is_new']) ? 'is-new' : 'is-popular' ?>"><?= !empty($item['is_new']) ? '✦ تازه‌وارد' : '★ پرفروش' ?></span>
                            </div>
                            <a href="/product/<?= $h($item['slug']) ?>" class="sc-product-name"><?= $h($item['name']) ?></a>
                            <span class="sc-code">کد کالا: <?= $h($item['code']) ?> · <?= $numFa($item['sales_score']) ?> عدد فروش تحویل‌شده</span>
                            <span class="sc-product-meta">زیر‌دسته: <?= $h($item['subcategory_name']) ?> · حداقل سفارش: <?= $numFa($item['moq']) ?> <?= $h($item['unit_label']) ?> · موجودی: <?= $numFa($item['stock']) ?></span>
                        </div>
                        <div class="sc-product-price">
                            <strong><?= $moneyFa($item['line_total']) ?></strong>
                            <span><?= $numFa($item['moq']) ?> × <?= $moneyFa($item['unit_price']) ?></span>
                            <button type="button" class="sc-add-one">افزودن به سبد <b aria-hidden="true">+</b></button>
                            <span class="sc-item-status" role="status" aria-live="polite"></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="sc-add-all-wrap">
                <div><strong>ترکیب پیشنهادی آماده است</strong><p>با افزودن پیشنهادها، تعداد فعلی همان کالاها افزایش می‌یابد. قیمت و موجودی در لحظه افزودن دوباره کنترل می‌شود.</p></div>
                <div class="sc-add-actions"><button type="button" id="scAddAll">افزودن همه به سبد خرید <span>✦</span></button><a href="/cart">مشاهده سبد خرید</a></div>
            </div>
        <?php else: ?>
            <div class="sc-empty">
                <span aria-hidden="true">⌕</span><h3>هنوز ترکیب قابل سفارشی پیدا نشد</h3>
                <p>بودجه را افزایش بده یا گروه دیگری را انتخاب کن. کالاهای بدون موجودی کافی یا قیمت معتبر وارد پیشنهاد نمی‌شوند.</p>
            </div>
        <?php endif; ?>
        <p class="sc-disclaimer">این ابزار پیشنهاددهنده است و ثبت سفارش را تضمین نمی‌کند. سهم گروه‌ها از تعداد محصولات واجد شرایط محاسبه می‌شود؛ شرایط مرجوعی کالاهای فروش‌نرفته تابع ضوابط همکاری رابطی است. قیمت و موجودی نهایی در سبد خرید و تسویه دوباره کنترل می‌شود.</p>
    </section>
</section>

<script>
(function () {
    'use strict';
    var form = document.getElementById('scSmartForm');
    if (form) {
        var sliders = Array.prototype.slice.call(form.querySelectorAll('.sc-share-slider'));
        var totalLabel = document.getElementById('scShareTotal');
        var toEnglish = function (value) {
            return String(value).replace(/[۰-۹]/g, function (digit) { return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)); })
                .replace(/[٠-٩]/g, function (digit) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit)); });
        };
        var toFa = function (value) {
            return String(Math.round(Number(value) || 0)).replace(/\d/g, function (digit) { return '۰۱۲۳۴۵۶۷۸۹'[digit]; });
        };
        var formatMoney = function (value) {
            return Math.round(Number(value) || 0).toLocaleString('en-US').replace(/\d/g, function (digit) { return '۰۱۲۳۴۵۶۷۸۹'[digit]; }).replace(/,/g, '٬') + ' تومان';
        };
        function updateShares() {
            var total = sliders.reduce(function (sum, slider) { return sum + (parseInt(slider.value, 10) || 0); }, 0);
            sliders.forEach(function (slider) {
                var item = slider.closest('.sc-allocation-item');
                var share = Math.max(0, Math.min(100, parseInt(slider.value, 10) || 0));
                var budget = parseInt(toEnglish(form.querySelector('#scBudget').value).replace(/[^\d]/g, ''), 10) || 0;
                item.querySelector('.sc-share-value').textContent = toFa(share) + '٪';
                item.querySelector('.sc-share-money').textContent = formatMoney(budget * share / 100);
                slider.style.setProperty('--share-progress', share + '%');
            });
            if (totalLabel) totalLabel.textContent = toFa(total) + '٪';
        }
        if (sliders.length === 1) {
            sliders[0].value = '100';
            sliders[0].disabled = true;
        }
        sliders.forEach(function (active) {
            active.addEventListener('input', function () {
                var target = Math.max(0, Math.min(100, parseInt(active.value, 10) || 0));
                var others = sliders.filter(function (slider) { return slider !== active; });
                if (!others.length) {
                    active.value = '100';
                    updateShares();
                    return;
                }
                var remaining = 100 - target;
                var weights = others.map(function (slider) { return Math.max(0, parseInt(slider.value, 10) || 0); });
                var weightTotal = weights.reduce(function (sum, value) { return sum + value; }, 0);
                var assigned = 0;
                others.forEach(function (slider, index) {
                    var next = index === others.length - 1
                        ? remaining - assigned
                        : (weightTotal > 0 ? Math.floor(remaining * weights[index] / weightTotal) : Math.floor(remaining / others.length));
                    slider.value = String(Math.max(0, next));
                    assigned += Math.max(0, next);
                });
                updateShares();
            });
        });
        var budgetInput = document.getElementById('scBudget');
        if (budgetInput) budgetInput.addEventListener('input', updateShares);
        updateShares();
    }

    var addAll = document.getElementById('scAddAll');
    var addAllWrap = document.querySelector('.sc-add-all-wrap');
    if (!addAll || !addAllWrap) return;

    var rows = Array.prototype.slice.call(document.querySelectorAll('.sc-product'));
    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? meta.content : '';
    var busy = false;

    function addProduct(row) {
        var data = new FormData();
        data.append('action', 'add');
        data.append('product_id', row.dataset.productId);
        data.append('qty', row.dataset.qty);
        return fetch('/api/cart', {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': token}
        }).then(function (response) {
            return response.json().then(function (body) {
                if (!response.ok || !body || !body.ok) throw new Error(body && body.error ? body.error : 'افزودن کالا انجام نشد.');
                return body;
            });
        });
    }

    addAllWrap.addEventListener('click', async function (event) {
        var target = event.target;
        var singleButton = target && target.closest ? target.closest('.sc-add-one') : null;
        var addAllButton = target && target.closest ? target.closest('#scAddAll') : null;
        if (!singleButton && !addAllButton) return;
        if (busy) return;
        var selected = singleButton ? [singleButton.closest('.sc-product')] : rows.filter(function (row) {
            var button = row.querySelector('.sc-add-one');
            return button && !button.dataset.added;
        });
        if (!selected.length) return;
        if (!token) {
            if (window.showToast) window.showToast('نشست امنیتی معتبر نیست؛ صفحه را تازه‌سازی کنید.');
            return;
        }

        busy = true;
        addAll.disabled = true;
        var success = 0;
        var failed = 0;
        try {
            for (var i = 0; i < selected.length; i++) {
                var row = selected[i];
                if (!row) continue;
                var button = row.querySelector('.sc-add-one');
                var status = row.querySelector('.sc-item-status');
                button.disabled = true;
                status.textContent = 'در حال افزودن…';
                status.classList.remove('is-success', 'is-error');
                try {
                    var result = await addProduct(row);
                    success++;
                    button.dataset.added = '1';
                    button.innerHTML = 'افزوده شد <b aria-hidden="true">✓</b>';
                    status.textContent = 'با موفقیت به سبد اضافه شد.';
                    status.classList.add('is-success');
                    if (window.updateCartBadges) window.updateCartBadges(result.count || 0, result);
                } catch (error) {
                    failed++;
                    button.disabled = false;
                    status.textContent = error && error.message ? error.message : 'خطا در افزودن کالا.';
                    status.classList.add('is-error');
                }
            }
        } finally {
            busy = false;
            addAll.disabled = false;
        }
        addAll.textContent = success
            ? toFa(success) + ' قلم اضافه شد' + (failed ? ' · ' + toFa(failed) + ' ناموفق' : '')
            : 'تلاش دوباره برای افزودن پیشنهادها';
        if (success && window.showToast) window.showToast('✓ ' + toFa(success) + ' قلم به سبد اضافه شد');
    });
})();
</script>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
