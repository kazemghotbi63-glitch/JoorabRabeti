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
  
// Inline SVG icons (stroke-based, inherit currentColor).  
$svg = static function (string $name, int $size = 14): string {  
    $paths = [  
        'spark'  => '<path d="M12 2l2.1 6.1L20 10l-5.9 1.9L12 18l-2.1-6.1L4 10l5.9-1.9z"/>',  
        'star'   => '<path d="M12 3l2.7 5.6 6.1.8-4.5 4.2 1.1 6-5.4-3-5.4 3 1.1-6L3.2 9.4l6.1-.8z"/>',  
        'lock'   => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',  
        'unlock' => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 7.8-1.3"/>',  
        'sock'   => '<path d="M9 3h6v8l4 5a4 4 0 0 1-6.4 4.7L7 15z"/><path d="M9 7h6"/>',  
        'plus'   => '<path d="M12 5v14M5 12h14"/>',  
        'check'  => '<path d="M4 12.5l5 5L20 6.5"/>',  
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L21 21"/>',  
        'cart'   => '<path d="M3 4h2l2.4 12.2A2 2 0 0 0 9.4 18h8.2a2 2 0 0 0 2-1.6L21 8H6"/><circle cx="10" cy="21" r="1.4"/><circle cx="18" cy="21" r="1.4"/>',  
        'grid'   => '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>' ,
        'trash'  => '<path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/>',  
    ];  
    $d = $paths[$name] ?? '';  
    return '<svg class="sc-ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';  
};  
  
$packageOptions = [
    'economic' => ['label'=>'بسته کوچک','total'=>25,'popularPercent'=>80,'tagline'=>'شروع سبک و کم‌ریسک','code'=>'01'],
    'balanced' => ['label'=>'بسته متوسط','total'=>40,'popularPercent'=>75,'tagline'=>'ترکیب متوازن برای فروشگاه‌های در حال رشد','code'=>'02'],
    'professional' => ['label'=>'بسته حرفه‌ای','total'=>55,'popularPercent'=>73,'tagline'=>'تنوع گسترده برای فروشگاه‌های فعال','code'=>'03'],
];

$mode = isset($_GET['mode']) && is_scalar($_GET['mode']) ? (string)$_GET['mode'] : '';
$modeSelected = in_array($mode, ['store','custom'], true);
$requestedPackage = isset($_GET['package']) && is_scalar($_GET['package']) ? (string)$_GET['package'] : '';
$packageSelected = $mode === 'store' && isset($packageOptions[$requestedPackage]);
$packageKey = $packageSelected ? $requestedPackage : '';
$package = $packageSelected ? $packageOptions[$packageKey] : null;
$buildRequested = isset($_GET['build']) && (string)$_GET['build'] === '1';
$rawBudget = isset($_GET['budget']) && is_scalar($_GET['budget']) ? $normalizeDigits($_GET['budget']) : '';
$budget = $mode === 'custom'
    ? ($rawBudget === '' ? 50000000 : (ctype_digit($rawBudget) ? (int)$rawBudget : 0))
    : 0;
$budget = min($budget, 5000000000);
$hasBudget = $budget >= 100000;
$budgetError = ($mode === 'custom' && $buildRequested && !$hasBudget)
    ? 'برای ساخت چیدمان، بودجه معتبر و حداقل ۱۰۰٬۰۰۰ تومان وارد کن.' : '';
$defaultPopularPercent = $packageSelected ? (int)$package['popularPercent'] : 75;
$popularPercent = isset($_GET['popular_percent']) && is_scalar($_GET['popular_percent']) && preg_match('/^\d{1,3}$/', (string)$_GET['popular_percent'])
    ? max(0, min(100, (int)$_GET['popular_percent']))
    : $defaultPopularPercent;
$newPercent = 100 - $popularPercent;
$maxProducts = $packageSelected ? (int)$package['total'] : 0;
$planRequested = $packageSelected || ($mode === 'custom' && $buildRequested && $hasBudget);

// A product may use at most one quarter of currently sellable stock.
$stockShareCap = 0.25;
$userGroup = current_user_group();
$customerId = is_customer_logged_in() ? (int)($_SESSION['customer_id'] ?? 0) : 0;

$plan = ['items'=>[],'total'=>0,'remaining'=>0,'budget'=>$budget];
$eligibleCount = 0;
$candidates = [];
$categoryCounts = [];
$categoryCatalogCounts = [];
$categoryNames = [];
$categoryShares = [];
$categoryBudgets = [];
$categoryOptions = [];
$fixedCategoryKeys = [];
$categoryBuckets = [];

$categoryType = static function (string $label): string {
    if (strpos($label, 'بچ') !== false || strpos($label, 'کودک') !== false || strpos($label, 'نوزاد') !== false || strpos($label, 'نوجوان') !== false || strpos($label, 'دخترانه') !== false || strpos($label, 'پسرانه') !== false) return 'kids';
    if (strpos($label, 'زن') !== false || strpos($label, 'بانوان') !== false || strpos($label, 'خانم') !== false) return 'women';
    if (strpos($label, 'مرد') !== false || strpos($label, 'آقایان') !== false || strpos($label, 'اقایان') !== false || strpos($label, 'آقايان') !== false) return 'men';
    return 'other';
};

// Build the three merchandising groups from the complete category path,
// not only the top-level database category name. This keeps 20/50/30 aligned
// even when gender is stored on a child category.
if ($modeSelected) {
    $pathSql = "CONCAT_WS(' ', c.name, parent.name, root.name, p.name)";
    $kidsSql = "({$pathSql} LIKE '%بچ%' OR {$pathSql} LIKE '%کودک%' OR {$pathSql} LIKE '%نوزاد%' OR {$pathSql} LIKE '%نوجوان%' OR {$pathSql} LIKE '%دخترانه%' OR {$pathSql} LIKE '%پسرانه%')";
    $womenSql = "({$pathSql} LIKE '%زنانه%' OR {$pathSql} LIKE '%بانوان%' OR {$pathSql} LIKE '%خانم%')";
    $menSql = "({$pathSql} LIKE '%مردانه%' OR {$pathSql} LIKE '%آقایان%' OR {$pathSql} LIKE '%اقایان%' OR {$pathSql} LIKE '%آقايان%' OR {$pathSql} LIKE '%اقايان%')";
    $catalogCountSql = "
        SELECT
            CASE WHEN {$kidsSql} THEN 'kids'
                 WHEN {$womenSql} THEN 'women'
                 WHEN {$menSql} THEN 'men'
                 ELSE 'other' END AS group_key,
            CASE WHEN {$kidsSql} THEN 'بچگانه'
                 WHEN {$womenSql} THEN 'زنانه'
                 WHEN {$menSql} THEN 'مردانه'
                 ELSE 'سایر گروه‌ها' END AS group_name,
            COUNT(DISTINCT CASE
                WHEN FLOOR(GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) * {$stockShareCap}) >= GREATEST(1, p.base_moq)
                 AND (p.base_price > 0 OR EXISTS (
                    SELECT 1 FROM product_prices pp WHERE pp.product_id = p.id AND pp.min_qty = 1 AND pp.price > 0
                 ))
                THEN p.id ELSE NULL END) AS product_count
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id AND c.is_active = 1
        LEFT JOIN categories parent ON parent.id = c.parent_id AND parent.is_active = 1
        LEFT JOIN categories root ON root.id = parent.parent_id AND root.is_active = 1
        LEFT JOIN inventory inv ON inv.product_id = p.id
        WHERE p.is_active = 1 AND p.status = 'active'
        GROUP BY group_key, group_name
        ORDER BY FIELD(group_key, 'kids', 'women', 'men', 'other')
    ";
    foreach (db()->query($catalogCountSql)->fetchAll(PDO::FETCH_ASSOC) as $catalogRow) {
        $key = (string)$catalogRow['group_key'];
        if ($key === '') continue;
        $categoryCatalogCounts[$key] = (int)$catalogRow['product_count'];
        $categoryNames[$key] = (string)$catalogRow['group_name'];
        $categoryOptions[$key] = [
            'id' => $key,
            'label' => (string)$catalogRow['group_name'],
            'count' => (int)$catalogRow['product_count'],
            'type' => $key,
        ];
    }

    // Default store mix: kids 20%, women 50%, men 30%.
    $defaultShares = [];
    $defaultByType = ['kids'=>20, 'women'=>50, 'men'=>30, 'other'=>0];
    foreach ($categoryOptions as $key => $option) {
        $defaultShares[$key] = (int)($defaultByType[$option['type']] ?? 0);
    }
    $defaultTotal = array_sum($defaultShares);
    if ($defaultTotal <= 0) {
        foreach ($categoryOptions as $key => $option) $defaultShares[$key] = max(0, (int)$option['count']);
        $defaultTotal = array_sum($defaultShares);
    }
    if ($defaultTotal <= 0 && $categoryOptions) {
        foreach ($categoryOptions as $key => $option) $defaultShares[$key] = 1;
        $defaultTotal = count($categoryOptions);
    }

    $submittedShares = isset($_GET['share']) && is_array($_GET['share']) ? $_GET['share'] : [];
    $submittedFixed = isset($_GET['fixed']) && is_array($_GET['fixed']) ? $_GET['fixed'] : [];
    $shareDriver = isset($_GET['share_driver']) && is_scalar($_GET['share_driver'])
        ? trim((string)$_GET['share_driver'])
        : '';
    $hasSubmittedShares = !empty($submittedShares);
    $rawShares = [];
    foreach ($categoryOptions as $key => $option) {
        if ($hasSubmittedShares && isset($submittedShares[$key]) && is_scalar($submittedShares[$key]) && preg_match('/^\d{1,3}$/', (string)$submittedShares[$key])) {
            $rawShares[$key] = min(100, (int)$submittedShares[$key]);
        } else {
            $rawShares[$key] = $defaultTotal > 0 ? (int)round(100 * ($defaultShares[$key] ?? 0) / $defaultTotal) : 0;
        }
    }

    // Strict rule: at least two categories must remain adjustable.
    $maxFixedCategories = max(0, count($categoryOptions) - 2);
    $fixedTotal = 0;
    foreach ($categoryOptions as $key => $option) {
        if (!isset($submittedFixed[$key]) || (string)$submittedFixed[$key] !== '1') continue;
        if (count($fixedCategoryKeys) >= $maxFixedCategories) break;

        $fixedShare = (int)($rawShares[$key] ?? 0);
        // Never silently change a locked share. Reject an invalid lock set
        // rather than clipping a fixed category's percentage.
        if ($fixedShare < 0 || $fixedTotal + $fixedShare > 100) continue;

        $fixedCategoryKeys[$key] = true;
        $fixedTotal += $fixedShare;
        $categoryShares[$key] = $fixedShare;
    }
    $unlockedKeys = array_values(array_diff(array_keys($categoryOptions), array_keys($fixedCategoryKeys)));
    $remainingShare = max(0, 100 - $fixedTotal);

    // A normal slider change is allowed to affect exactly two categories:
    // the category the customer moved and one unlocked compensator. All other
    // unlocked percentages, as well as every locked percentage, remain intact.
    $singleCompensationApplied = false;
    $shareDriverKey = null;
    foreach ($unlockedKeys as $key) {
        if ((string)$key === $shareDriver) {
            $shareDriverKey = $key;
            break;
        }
    }
    if ($hasSubmittedShares && $shareDriver !== '' && count($unlockedKeys) >= 2 && $shareDriverKey !== null) {
        $compensatorKey = null;
        for ($i = count($unlockedKeys) - 1; $i >= 0; $i--) {
            if ($unlockedKeys[$i] !== $shareDriverKey) {
                $compensatorKey = $unlockedKeys[$i];
                break;
            }
        }

        if ($compensatorKey !== null) {
            // Preserve all categories except the active slider and its single
            // compensator. If the active value would make the remainder negative,
            // clamp only the active value and let the compensator reach zero.
            $protectedTotal = $fixedTotal;
            foreach ($unlockedKeys as $key) {
                if ($key === $shareDriverKey || $key === $compensatorKey) continue;
                $protectedTotal += max(0, (int)($rawShares[$key] ?? 0));
            }

            if ($protectedTotal <= 100) {
                $maxDriverShare = max(0, 100 - $protectedTotal);
                $driverShare = min(max(0, (int)($rawShares[$shareDriver] ?? 0)), $maxDriverShare);

                foreach ($unlockedKeys as $key) {
                    if ($key === $shareDriverKey) {
                        $categoryShares[$key] = $driverShare;
                    } elseif ($key === $compensatorKey) {
                        $categoryShares[$key] = 100 - $protectedTotal - $driverShare;
                    } else {
                        $categoryShares[$key] = max(0, (int)($rawShares[$key] ?? 0));
                    }
                }
                $singleCompensationApplied = true;
            }
        }
    }

    if (!$singleCompensationApplied) {
        // If the submitted values already form a valid 100% allocation, keep
        // them exactly as entered. This also preserves shares when only a lock,
        // budget, or popular/new ratio is changed.
        if ($hasSubmittedShares && array_sum($rawShares) === 100) {
            foreach ($categoryOptions as $key => $option) {
                $categoryShares[$key] = max(0, (int)($rawShares[$key] ?? 0));
            }
        } else {
            // Initial defaults or malformed/incomplete requests are normalized
            // server-side with the largest-remainder method.
            $weightTotal = 0;
            foreach ($unlockedKeys as $key) $weightTotal += max(0, (int)($rawShares[$key] ?? 0));
            $assigned = 0;
            $remainders = [];
            foreach ($unlockedKeys as $key) {
                $weight = max(0, (int)($rawShares[$key] ?? 0));
                $exact = $weightTotal > 0 ? ($remainingShare * $weight / $weightTotal) : ($remainingShare / max(1, count($unlockedKeys)));
                $categoryShares[$key] = (int)floor($exact);
                $remainders[$key] = $exact - floor($exact);
                $assigned += $categoryShares[$key];
            }
            $remainderKeys = array_keys($remainders);
            usort($remainderKeys, static fn($a, $b) => $remainders[$b] <=> $remainders[$a]);
            for ($i = 0; $i < $remainingShare - $assigned && $remainderKeys; $i++) {
                $categoryShares[$remainderKeys[$i % count($remainderKeys)]]++;
            }
        }
    }
}

// Fetch live products only after the visitor has chosen a mode and requested a plan.
if ($planRequested) {
    $sql = "
        SELECT
            p.id, p.code, p.name, p.slug, p.base_moq, p.base_price, p.unit, p.created_at,
            COALESCE(p.is_admin_featured, 0) AS is_admin_featured,
            c.id AS leaf_category_id, c.name AS category_name,
            c.id AS subcategory_id, c.name AS subcategory_name,
            parent.id AS parent_category_id, parent.name AS parent_category_name,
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
            FROM order_items oi INNER JOIN orders o ON o.id = oi.order_id
            WHERE o.status IN ('delivered', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari')
            GROUP BY oi.product_id
        ) sold ON sold.product_id = p.id
        LEFT JOIN (
            SELECT oi.product_id, SUM(GREATEST(0, oi.qty - COALESCE(oi.qty_cancelled, 0))) AS personal_sold
            FROM order_items oi INNER JOIN orders o ON o.id = oi.order_id
            WHERE o.user_id = ?
              AND o.status IN ('delivered', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari')
            GROUP BY oi.product_id
        ) personal ON personal.product_id = p.id
        WHERE p.is_active = 1 AND p.status = 'active'
        ORDER BY personal_sales_score DESC, sales_score DESC, p.id DESC
    ";
    $productStmt = db()->prepare($sql);
    $productStmt->execute([$customerId]);
    $rows = $productStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $moq = max(1, (int)$row['base_moq']);
        $stock = max(0, (int)$row['qty_available']);
        $qtyCap = (int)floor($stock * $stockShareCap);
        if ($qtyCap < $moq) continue;
        $qty = $moq;
        $categoryPath = implode(' ', array_filter([
            (string)($row['category_name'] ?? ''),
            (string)($row['parent_category_name'] ?? ''),
            (string)($row['subcategory_name'] ?? ''),
            (string)($row['root_category_name'] ?? ''),
            (string)($row['name'] ?? ''),
        ]));
        $groupType = $categoryType($categoryPath);
        $categoryKey = $groupType;
        $categoryName = ['kids'=>'بچگانه','women'=>'زنانه','men'=>'مردانه','other'=>'سایر گروه‌ها'][$groupType] ?? 'سایر گروه‌ها';
        $pricing = PricingService::calculate(db(), (int)$row['id'], $qty, $userGroup);
        $unitPrice = max(0, (int)($pricing['unit_price'] ?? 0));
        if ($unitPrice < 1) continue;
        $row['moq'] = $qty;
        $row['stock'] = $stock;
        $row['stock_cap'] = $qtyCap;
        $row['unit_price'] = $unitPrice;
        $row['line_total'] = $unitPrice * $qty;
        $row['category_group_id'] = $categoryKey;
        $row['category_group_name'] = $categoryName;
        $row['category_key'] = (string)$categoryKey;
        $row['subcategory_id'] = (int)($row['subcategory_id'] ?? $row['leaf_category_id'] ?? 0);
        $row['subcategory_name'] = (string)($row['subcategory_name'] ?? $row['category_name'] ?? 'سایر');
        $row['sales_score'] = (int)$row['sales_score'];
        $row['personal_sales_score'] = (int)$row['personal_sales_score'];
        $row['is_admin_featured'] = (int)($row['is_admin_featured'] ?? 0) === 1 ? 1 : 0;
        $row['unit_label'] = unit_label($row['unit_code'] ?: $row['unit']);
        $candidates[] = $row;
        $categoryCounts[(string)$categoryKey] = ($categoryCounts[(string)$categoryKey] ?? 0) + 1;
        $categoryNames[(string)$categoryKey] = $categoryName;
    }
    $eligibleCount = count($candidates);
    foreach ($candidates as $candidate) $categoryBuckets[$candidate['category_key']][] = $candidate;

    $popularCompare = static function (array $a, array $b): int {
        // Previous purchases and real delivered sales keep their existing priority.
        $personal = (int)$b['personal_sales_score'] <=> (int)$a['personal_sales_score'];
        if ($personal !== 0) return $personal;
        $sales = (int)$b['sales_score'] <=> (int)$a['sales_score'];
        if ($sales !== 0) return $sales;
        // Manager curation is the next tier; it never changes the real sales score.
        $featured = (int)($b['is_admin_featured'] ?? 0) <=> (int)($a['is_admin_featured'] ?? 0);
        return $featured !== 0 ? $featured : ((int)$b['id'] <=> (int)$a['id']);
    };
    $newCompare = static function (array $a, array $b): int {
        $date = strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        return $date !== 0 ? $date : ((int)$b['id'] <=> (int)$a['id']);
    };

    $selectedItems = [];
    $pickedIds = [];
    if ($packageSelected) {
        $categoryCaps = [];
        $categoryWeights = [];
        foreach ($categoryOptions as $key => $option) {
            $categoryCaps[$key] = count($categoryBuckets[$key] ?? []);
            $categoryWeights[$key] = (int)($categoryShares[$key] ?? 0);
        }
        $categoryQuotas = SmartCartPlanner::allocateProportional($categoryWeights, $maxProducts, $categoryCaps);
        $popularTarget = (int)round($maxProducts * $popularPercent / 100);
        $popularCaps = $categoryQuotas;
        $popularQuotas = SmartCartPlanner::allocateProportional($categoryWeights, $popularTarget, $popularCaps);
        $actualPopularByCategory = [];

        foreach ($categoryBuckets as $key => $bucket) {
            $popularPool = array_values(array_filter($bucket, static fn($item) => (int)$item['sales_score'] > 0 || (int)($item['is_admin_featured'] ?? 0) === 1));
            usort($popularPool, $popularCompare);
            $popularQuota = (int)($popularQuotas[$key] ?? 0);
            $popularSelected = SmartCartPlanner::selectDiverse($popularPool, $popularQuota, $popularCompare);
            foreach ($popularSelected as $item) {
                $item['is_new'] = 0;
                $selectedItems[] = $item;
                $pickedIds[(int)$item['id']] = true;
                $actualPopularByCategory[$key] = ($actualPopularByCategory[$key] ?? 0) + 1;
            }
        }

        // If a category has too few sales-backed products, fill its remaining quota with new/assortment items.
        $newTarget = max(0, $maxProducts - count($selectedItems));
        $remainingCategoryCaps = [];
        foreach ($categoryQuotas as $key => $quota) $remainingCategoryCaps[$key] = max(0, (int)$quota - (int)($actualPopularByCategory[$key] ?? 0));

        $newWeights = [];
        $newCaps = [];
        foreach ($categoryBuckets as $key => $bucket) {
            $newWeights[$key] = (int)($categoryShares[$key] ?? 0);
            $remaining = array_values(array_filter($bucket, static fn($item) => !isset($pickedIds[(int)$item['id']]) && (int)$item['sales_score'] === 0 && (int)($item['is_admin_featured'] ?? 0) === 0));
            $newCaps[$key] = min(count($remaining), (int)($remainingCategoryCaps[$key] ?? 0));
        }
        $newQuotas = SmartCartPlanner::allocateProportional($newWeights, $newTarget, $newCaps);
        foreach ($categoryBuckets as $key => $bucket) {
            $remaining = array_values(array_filter($bucket, static fn($item) => !isset($pickedIds[(int)$item['id']]) && (int)$item['sales_score'] === 0 && (int)($item['is_admin_featured'] ?? 0) === 0));
            usort($remaining, $newCompare);
            $newSelected = SmartCartPlanner::selectDiverse($remaining, (int)($newQuotas[$key] ?? 0), $newCompare);
            foreach ($newSelected as $item) {
                $item['is_new'] = 1;
                $selectedItems[] = $item;
                $pickedIds[(int)$item['id']] = true;
            }
        }

        // Fill only genuine catalog shortages; never use budget as a product-count ceiling.
        if (count($selectedItems) < $maxProducts) {
            // Keep the main gender quotas intact and diversify every fallback round by
            // the real leaf subcategory (e.g. mچی / نیم‌ساق / ساق‌بلند).
            $fallbackQueues = [];
            foreach ($categoryBuckets as $key => $bucket) {
                if ((int)($categoryShares[$key] ?? 0) <= 0) continue;
                $pool = array_values(array_filter(
                    $bucket,
                    static fn($item) => !isset($pickedIds[(int)$item['id']])
                ));
                $fallbackCompare = static function (array $a, array $b) use ($popularCompare, $newCompare): int {
                    $rank = $popularCompare($a, $b);
                    return $rank !== 0 ? $rank : $newCompare($a, $b);
                };
                $fallbackQueues[$key] = SmartCartPlanner::selectDiverse(
                    $pool,
                    count($pool),
                    $fallbackCompare
                );
            }

            $fallbackPositions = array_fill_keys(array_keys($fallbackQueues), 0);
            $fallbackProgress = true;
            while (count($selectedItems) < $maxProducts && $fallbackProgress) {
                $fallbackProgress = false;
                foreach ($fallbackQueues as $key => $queue) {
                    if (count($selectedItems) >= $maxProducts) break;
                    $position = $fallbackPositions[$key];
                    if (!isset($queue[$position])) continue;
                    $item = $queue[$position];
                    $fallbackPositions[$key]++;
                    $fallbackProgress = true;
                    $item['is_new'] = ((int)$item['sales_score'] > 0 || (int)($item['is_admin_featured'] ?? 0) === 1) ? 0 : 1;
                    $selectedItems[] = $item;
                    $pickedIds[(int)$item['id']] = true;
                }
            }
        }
        $selectedItems = array_slice($selectedItems, 0, $maxProducts);
        $totalValue = array_sum(array_map(static fn($item) => (int)$item['line_total'], $selectedItems));
        $plan = ['items'=>array_values($selectedItems),'total'=>$totalValue,'remaining'=>0,'budget'=>0];
    } elseif ($mode === 'custom' && $buildRequested && $hasBudget) {
        // User layout is budget-led: category percentages split the spending target,
        // while popular/new percentages split each category's target between the two pools.
        $selectedIds = [];
        $spent = 0;
        foreach ($categoryOptions as $key => $option) {
            $bucket = $categoryBuckets[$key] ?? [];
            if (!$bucket) continue;
            $categoryBudget = (int)floor($budget * ((int)($categoryShares[$key] ?? 0)) / 100);
            if ($categoryBudget <= 0) continue;
            $popularBudget = (int)floor($categoryBudget * $popularPercent / 100);
            $newBudget = max(0, $categoryBudget - $popularBudget);
            $categorySpent = 0;

            $popularPool = array_values(array_filter($bucket, static fn($item) => (int)$item['sales_score'] > 0 || (int)($item['is_admin_featured'] ?? 0) === 1));
            $popularPool = SmartCartPlanner::selectDiverse($popularPool, count($popularPool), $popularCompare);
            foreach ($popularPool as $item) {
                $cost = (int)$item['line_total'];
                if ($cost <= 0 || $cost > $popularBudget - min($popularBudget, $categorySpent) || $cost > $budget - $spent) continue;
                $item['is_new'] = 0;
                $selectedItems[] = $item; $selectedIds[(int)$item['id']] = true;
                $spent += $cost; $categorySpent += $cost;
            }

            $newPool = array_values(array_filter($bucket, static fn($item) => !isset($selectedIds[(int)$item['id']]) && (int)$item['sales_score'] === 0 && (int)($item['is_admin_featured'] ?? 0) === 0));
            $newPool = SmartCartPlanner::selectDiverse($newPool, count($newPool), $newCompare);
            $newSpent = 0;
            foreach ($newPool as $item) {
                $cost = (int)$item['line_total'];
                if ($cost <= 0 || $cost > $newBudget - $newSpent || $cost > $budget - $spent) continue;
                $item['is_new'] = 1;
                $selectedItems[] = $item; $selectedIds[(int)$item['id']] = true;
                $spent += $cost; $categorySpent += $cost; $newSpent += $cost;
            }

            // Use an unspent category allocation on the next best products in that category.
            $categoryLeft = max(0, $categoryBudget - $categorySpent);
            if ($categoryLeft > 0) {
                $fillPool = array_values(array_filter($bucket, static fn($item) => !isset($selectedIds[(int)$item['id']])));
                $fillPool = SmartCartPlanner::selectDiverse($fillPool, count($fillPool), $popularCompare);
                foreach ($fillPool as $item) {
                    $cost = (int)$item['line_total'];
                    if ($cost <= 0 || $cost > $categoryLeft || $cost > $budget - $spent) continue;
                    $item['is_new'] = ((int)$item['sales_score'] > 0 || (int)($item['is_admin_featured'] ?? 0) === 1) ? 0 : 1;
                    $selectedItems[] = $item; $selectedIds[(int)$item['id']] = true;
                    $spent += $cost; $categorySpent += $cost; $categoryLeft -= $cost;
                }
            }
        }

        // Reinvest unused budget in the strongest remaining eligible products.
        if ($spent < $budget) {
            $fallback = array_values(array_filter($candidates, static fn($item) => !isset($selectedIds[(int)$item['id']]) && (int)($categoryShares[$item['category_key']] ?? 0) > 0));
            $fallbackCompare = static function (array $a, array $b) use ($popularCompare, $newCompare): int {
                $rank = $popularCompare($a, $b);
                return $rank !== 0 ? $rank : $newCompare($a, $b);
            };
            $fallback = SmartCartPlanner::selectDiverse($fallback, count($fallback), $fallbackCompare);
            foreach ($fallback as $item) {
                $cost = (int)$item['line_total'];
                if ($cost <= 0 || $cost > $budget - $spent) continue;
                $item['is_new'] = ((int)$item['sales_score'] > 0 || (int)($item['is_admin_featured'] ?? 0) === 1) ? 0 : 1;
                $selectedItems[] = $item; $selectedIds[(int)$item['id']] = true;
                $spent += $cost;
            }
        }
        $totalValue = array_sum(array_map(static fn($item) => (int)$item['line_total'], $selectedItems));
        $plan = ['items'=>array_values($selectedItems),'total'=>$totalValue,'remaining'=>max(0, $budget - $totalValue),'budget'=>$budget];
    }
}

$pageTitle = 'دستیار هوشمند خرید | رابطی';
$pageDescription = 'دستیار خرید رابطی؛ انتخاب پکیج پیشنهادی فروشگاه یا ساخت چیدمان اختصاصی بر اساس بودجه و سهم دسته‌ها.';
$pageRobots = 'noindex,follow';
$pageCss = ['/assets/css/smart-cart.css?v=1012'];

$modeUrl = static function (string $nextMode): string {
    return '/smart-cart?' . http_build_query(['mode'=>$nextMode]);
};
$packageUrl = static function (string $key): string {
    return '/smart-cart?' . http_build_query(['mode'=>'store','package'=>$key]);
};

$groupedItems = [];
foreach ($plan['items'] as $plannedItem) {
    $groupKey = (string)($plannedItem['category_key'] ?? 'other');
    if ($groupKey === '') $groupKey = 'other';
    if (!isset($groupedItems[$groupKey])) {
        $groupedItems[$groupKey] = [
            'id' => (string)($plannedItem['category_group_id'] ?? 'other'),
            'name' => (string)($plannedItem['category_group_name'] ?? 'سایر گروه‌ها'),
            'items' => [], 'total' => 0,
            'share' => (int)($categoryShares[$groupKey] ?? 0),
            'budget_target' => (int)($budget > 0 ? floor($budget * ((int)($categoryShares[$groupKey] ?? 0)) / 100) : 0),
        ];
    }
    $groupedItems[$groupKey]['items'][] = $plannedItem;
    $groupedItems[$groupKey]['total'] += (int)$plannedItem['line_total'];
}
$groupOrder = ['kids'=>0,'women'=>1,'men'=>2,'other'=>3];
uksort($groupedItems, static function ($a, $b) use ($groupedItems, $categoryType, $groupOrder): int {
    $typeA = $categoryType((string)($groupedItems[$a]['name'] ?? ''));
    $typeB = $categoryType((string)($groupedItems[$b]['name'] ?? ''));
    return ($groupOrder[$typeA] ?? 9) <=> ($groupOrder[$typeB] ?? 9);
});

$recommendationInsights = ['sales_products'=>0,'manager_featured_products'=>0,'new_products'=>0,'personal_products'=>0,'category_count'=>count($groupedItems)];
foreach ($plan['items'] as $recommendedItem) {
    if ((int)($recommendedItem['sales_score'] ?? 0) > 0) $recommendationInsights['sales_products']++;
    if ((int)($recommendedItem['is_admin_featured'] ?? 0) === 1) $recommendationInsights['manager_featured_products']++;
    if (!empty($recommendedItem['is_new'])) $recommendationInsights['new_products']++;
    if ((int)($recommendedItem['personal_sales_score'] ?? 0) > 0) $recommendationInsights['personal_products']++;
}
$actualPopularCount = count(array_filter($plan['items'], static fn($item) => empty($item['is_new'])));
$actualNewCount = count($plan['items']) - $actualPopularCount;

ob_start();
?>
<section class="smart-cart-page" data-mode="<?= $h($mode) ?>" data-plan-ready="<?= $planRequested && $plan['items'] ? '1' : '0' ?>">
    <header class="sc-hero">
        <div class="sc-hero-copy">
            <span class="sc-eyebrow"><span class="sc-pulse"></span> RABETI · INTELLIGENCE ENGINE</span>
            <h1>دستیار هوشمند چیدمان خرید</h1>
        </div>
        <div class="sc-ai-orb" aria-label="موتور هوشمند رابطی">
            <canvas id="scAiCanvas" width="240" height="240" aria-hidden="true"></canvas>
            <span class="sc-ai-core">AI</span><span class="sc-ai-orb-caption">RABETI SMART</span>
        </div>
        <div class="sc-hero-scan" aria-hidden="true"></div>
    </header>

    <section class="sc-mode-shell" aria-label="انتخاب روش چیدمان">
        <?php if (!$modeSelected): ?>
            <div class="sc-mode-grid">
                <a class="sc-mode-card sc-mode-store" href="<?= $h($modeUrl('store')) ?>" data-mode-link>
                    <span class="sc-mode-icon"><?= $svg('spark', 23) ?></span><span class="sc-mode-card-copy"><strong>پکیج پیشنهادی فروشگاه</strong><small>انتخاب بسته آماده بر پایه فروش، منتخب فروشگاه و موجودی</small></span><span class="sc-mode-arrow">←</span>
                </a>
                <a class="sc-mode-card sc-mode-custom" href="<?= $h($modeUrl('custom')) ?>" data-mode-link>
                    <span class="sc-mode-icon"><?= $svg('grid', 23) ?></span><span class="sc-mode-card-copy"><strong>چیدمان کاربر</strong><small>تعیین بودجه، سهم دسته‌ها و ترکیب محصولات</small></span><span class="sc-mode-arrow">←</span>
                </a>
            </div>
        <?php else: ?>
            <div class="sc-mode-selected">
                <div class="sc-mode-selected-main">
                    <span class="sc-mode-selected-icon"><?= $mode === 'store' ? $svg('spark', 21) : $svg('grid', 21) ?></span>
                    <span><small>روش انتخاب‌شده</small><strong><?= $mode === 'store' ? 'پکیج پیشنهادی فروشگاه' : 'چیدمان کاربر' ?></strong></span>
                </div>
                <a class="sc-mode-switch" href="<?= $h($modeUrl($mode === 'store' ? 'custom' : 'store')) ?>" data-mode-link>
                    <span><?= $mode === 'store' ? 'می‌خواهم خودم بچینم' : 'پیشنهاد آماده فروشگاه' ?></span><b>تغییر روش ↗</b>
                </a>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($mode === 'store' && !$packageSelected): ?>
        <section class="sc-package-section sc-stage-in" aria-labelledby="sc-package-title">
            <div class="sc-section-heading"><div><span class="sc-eyebrow">STORE CURATED PACKS</span><h2 id="sc-package-title">یک پکیج پیشنهادی انتخاب کن</h2></div><p>در همه بسته‌ها ترکیب پیش‌فرض ۲۰٪ بچگانه، ۵۰٪ زنانه و ۳۰٪ مردانه است؛ بسته‌ها سقف قیمتی ندارند.</p></div>
            <div class="sc-package-grid">
                <?php foreach ($packageOptions as $key => $option): ?>
                    <a class="sc-package-card" href="<?= $h($packageUrl($key)) ?>" data-package-select data-package-name="<?= $h($option['label']) ?>">
                        <span class="sc-package-index"><?= $h($option['code']) ?></span><span class="sc-package-name"><?= $h($option['label']) ?></span>
                        <strong class="sc-package-total"><?= $numFa($option['total']) ?><small>محصول</small></strong>
                        <span class="sc-package-breakdown">ترکیب اولیه <b><?= $numFa($option['popularPercent']) ?>٪</b> اولویت‌دار <i>·</i> <b><?= $numFa(100-$option['popularPercent']) ?>٪</b> جدید</span>
                        <span class="sc-package-tagline"><?= $h($option['tagline']) ?></span><span class="sc-package-cta">انتخاب این پکیج <span>←</span></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="sc-package-loading" id="scPackageLoading" role="status" aria-live="polite" hidden><span class="sc-loading-orbit"></span><span>موتور هوشمند در حال تحلیل و چیدمان است…</span></div>
        </section>
    <?php endif; ?>

    <?php if ($mode === 'custom' || $packageSelected): ?>
        <form method="get" action="/smart-cart" class="sc-config-form sc-stage-in" id="scSmartForm" data-share-mode="<?= $mode === 'store' ? 'products' : 'budget' ?>" data-package-total="<?= $packageSelected ? (int)$package['total'] : 0 ?>" data-max-fixed="<?= (int)$maxFixedCategories ?>">
            <input type="hidden" name="mode" value="<?= $h($mode) ?>">
            <input type="hidden" name="share_driver" id="scShareDriver" value="<?= $h($shareDriver) ?>">
            <?php if ($packageSelected): ?><input type="hidden" name="package" value="<?= $h($packageKey) ?>"><?php endif; ?>
            <?php if ($mode === 'custom'): ?><input type="hidden" name="build" value="1"><?php endif; ?>
            <div class="sc-config-heading"><div><span class="sc-eyebrow"><?= $mode === 'store' ? 'FINE TUNE THE STORE PACK' : 'BUILD YOUR OWN ASSORTMENT' ?></span><h2><?= $mode === 'store' ? 'شخصی‌سازی پکیج فروشگاه' : 'چیدمان اختصاصی خودت را بساز' ?></h2><p><?= $mode === 'store' ? 'پیشنهاد فروشگاه را نگه دار یا سهم دسته‌ها و ترکیب اولویت‌دار/جدید را تغییر بده.' : 'بودجه و اولویت دسته‌ها را مشخص کن؛ موتور رابطی بر اساس موجودی و فروش، محصولات مناسب را پیدا می‌کند.' ?></p></div>
                <?php if ($packageSelected): ?><span class="sc-config-pack-tools"><span class="sc-config-pack-badge"><?= $h($package['label']) ?> · <?= $numFa($package['total']) ?> محصول</span><a class="sc-change-package" href="/smart-cart?mode=store">تغییر پکیج</a></span><?php else: ?><span class="sc-config-pack-badge">چیدمان آزاد</span><?php endif; ?>
            </div>
            <?php if ($mode === 'custom'): ?>
                <div class="sc-budget-input-row"><label for="scBudget">بودجه کل خرید</label><div class="sc-budget-input-wrap"><input id="scBudget" name="budget" type="text" inputmode="numeric" value="<?= $h($numFa($budget)) ?>" placeholder="مثلاً ۵۰٬۰۰۰٬۰۰۰" autocomplete="off"><span>تومان</span></div></div>
                <p class="sc-budget-note">در چیدمان کاربر، بودجه سقف هزینه است؛ تعداد و ترکیب محصولات بر اساس قیمت همکاری، حداقل سفارش و موجودی محاسبه می‌شود.</p>
            <?php else: ?>
                <div class="sc-budget-note sc-no-budget-note"><span>✦</span> این پکیج بر اساس تعداد ثابت محصول پیشنهاد می‌شود؛ محدودیت بودجه ندارد و ارزش نهایی آن فقط جهت اطلاع نمایش داده می‌شود.</div>
            <?php endif; ?>

            <?php if ($categoryOptions): ?>
                <div class="sc-config-subhead"><strong>سهم دسته‌های اصلی</strong><span>مجموع سهم‌ها <b id="scShareTotal">۱۰۰٪</b></span></div>
                <div class="sc-allocation-list">
                    <?php foreach ($categoryOptions as $key => $option): ?>
                        <?php $share = (int)($categoryShares[$key] ?? 0); $target = $mode === 'store' ? (int)round(($package['total'] ?? 0) * $share / 100) : (int)floor($budget * $share / 100); ?>
                        <?php $isFixed = isset($fixedCategoryKeys[$key]); ?>
                        <div class="sc-allocation-item" data-category="<?= $h($key) ?>" data-fixed="<?= $isFixed ? '1' : '0' ?>">
                            <span class="sc-allocation-main"><span class="sc-allocation-name"><?= $h($option['label']) ?></span><small><?= $numFa($option['count']) ?> محصول واجد شرایط</small></span>
                            <span class="sc-allocation-value"><b class="sc-share-value"><?= $numFa($share) ?>٪</b><small class="sc-share-money"><?= $mode === 'store' ? $numFa($target) . ' محصول' : $moneyFa($target) ?></small></span>
                            <input class="sc-share-slider" type="range" min="0" max="100" step="1" value="<?= $share ?>" aria-label="سهم <?= $h($option['label']) ?>" <?= $isFixed ? 'disabled' : '' ?>>
                            <input type="hidden" name="share[<?= $h($key) ?>]" value="<?= $share ?>" data-share-input>
                            <button type="button" class="sc-share-lock" data-share-lock aria-pressed="<?= $isFixed ? 'true' : 'false' ?>">
                                <span data-share-lock-icon aria-hidden="true"><?= $isFixed ? '🔒' : '🔓' ?></span>
                                <span data-share-lock-label><?= $isFixed ? 'آزاد کردن سهم' : 'ثابت‌کردن سهم' ?></span>
                            </button>
                            <input type="hidden" name="fixed[<?= $h($key) ?>]" value="<?= $isFixed ? '1' : '0' ?>" data-fixed-input>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="sc-share-rule-note" id="scShareRuleNote" role="status">
                    <?php if (count($categoryOptions) >= 3): ?>
                        حداکثر <?= $numFa($maxFixedCategories) ?> دسته قابل تثبیت است؛ دست‌کم دو دسته آزاد می‌مانند. با تغییر هر سهم، فقط همان دسته و آخرین دسته آزاد برای جبران تغییر می‌کنند؛ اگر آخرین دسته را تغییر دهید، دسته آزاد قبلی جبران می‌کند.
                    <?php elseif (count($categoryOptions) === 2): ?>
                        هر دو دسته آزاد می‌مانند؛ با تغییر سهم هرکدام، فقط سهم دسته دیگر برای تکمیل ۱۰۰٪ جبران می‌شود.
                    <?php else: ?>
                        سهم تنها دسته فعال به‌صورت خودکار ۱۰۰٪ است.
                    <?php endif; ?>
                </p>
            <?php else: ?>
                <div class="sc-availability-note">دسته اصلی فعالی برای تنظیم سهم پیدا نشد؛ محصولات پس از بررسی موجودی نمایش داده می‌شوند.</div>
            <?php endif; ?>

            <div class="sc-popular-new-control">
                <div class="sc-config-subhead"><strong>ترکیب اولویت‌دار و جدید</strong><span>اولویت‌دار = پرفروش + منتخب فروشگاه</span></div>
                <div class="sc-popular-new-values"><span>اولویت‌دار <b id="scPopularValue"><?= $numFa($popularPercent) ?>٪</b></span><span>جدید <b id="scNewValue"><?= $numFa($newPercent) ?>٪</b></span></div>
                <input id="scPopularRange" class="sc-popular-range" type="range" min="0" max="100" step="1" name="popular_percent" value="<?= $popularPercent ?>" aria-label="درصد محصولات اولویت‌دار شامل پرفروش و منتخب فروشگاه">
            </div>
            <div class="sc-smart-form-footer"><span><?= $mode === 'store' ? 'تعداد پکیج ثابت می‌ماند؛ فقط ترکیب و سهم دسته‌ها تغییر می‌کند.' : 'پس از ساخت چیدمان، همه محصولات پیشنهادی انتخاب‌شده خواهند بود و می‌توانی هرکدام را حذف کنی.' ?></span><button type="submit" id="scBuildPlan"><?= $mode === 'store' ? 'اعمال تغییرات پکیج' : 'ساخت چیدمان هوشمند من' ?> <span>✦</span></button></div>
            <?php if ($budgetError !== ''): ?><p class="sc-form-error" role="alert"><?= $h($budgetError) ?></p><?php endif; ?>
        </form>
    <?php endif; ?>

    <?php if ($planRequested): ?>
        <section class="sc-results sc-stage-in" aria-labelledby="sc-results-title">
            <div class="sc-results-heading"><div><span class="sc-eyebrow">YOUR SMART ASSORTMENT</span><h2 id="sc-results-title"><?= $mode === 'store' ? $h($package['label']) . '؛ پیشنهاد اختصاصی فروشگاه' : 'چیدمان اختصاصی شما آماده است' ?></h2><p>تمام محصولات زیر در پیشنهاد خرید انتخاب شده‌اند؛ هر مورد را نخواستی حذف کن.</p></div><span class="sc-count"><?= $numFa(count($plan['items'])) ?> محصول پیشنهادی</span></div>
            <?php if ($plan['items']): ?>
                <div class="sc-smart-summary" id="scSmartSummary">
                    <div><span>محصولات انتخاب‌شده</span><strong id="scSummaryCount"><?= $numFa(count($plan['items'])) ?> <small>محصول</small></strong></div>
                    <div><span>ارزش ترکیب</span><strong id="scSummaryValue"><?= $moneyFa($plan['total']) ?></strong></div>
                    <?php if ($mode === 'custom'): ?><div><span>بودجه باقی‌مانده</span><strong id="scSummaryRemaining"><?= $moneyFa($plan['remaining']) ?></strong></div><?php else: ?><div><span>ترکیب محصولات</span><strong id="scSummaryMix"><?= $numFa($actualPopularCount) ?> <small>اولویت‌دار</small> · <?= $numFa($actualNewCount) ?> <small>جدید</small></strong></div><?php endif; ?>
                    <div><span>دسته‌های اصلی</span><strong id="scSummaryCategories"><?= $numFa(count($groupedItems)) ?> <small>دسته</small></strong></div>
                </div>
                <?php if ($mode === 'store' && count($plan['items']) < $package['total']): ?><div class="sc-availability-note" role="status">از <?= $numFa($package['total']) ?> محصول پکیج، فعلاً <?= $numFa(count($plan['items'])) ?> محصول با قیمت معتبر و موجودی کافی پیدا شد. کمبود موجودی باعث نمایش تعداد کمتر شده است.</div><?php endif; ?>
                <?php if ($mode === 'custom' && $plan['remaining'] > 0): ?><div class="sc-engine-note"><span class="sc-engine-dot"></span> ترکیب زیر در محدوده بودجه ساخته شده؛ <?= $moneyFa($plan['remaining']) ?> از بودجه استفاده‌نشده باقی مانده است.</div><?php endif; ?>
                <div class="sc-category-toolbar"><div><b>ترکیب دسته‌ها</b><span>برای بازکردن محصولات هر دسته لمس کن؛ همه کالاها از ابتدا انتخاب شده‌اند.</span></div></div>
                <div class="sc-category-list" id="scCategoryList">
                    <?php $groupIndex = 0; foreach ($groupedItems as $groupKey => $group): $groupIndex++; $panelId = 'sc-category-panel-' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$groupKey); ?>
                        <section class="sc-category-card" data-reveal data-category-card="<?= $h($groupKey) ?>" style="--reveal-order:<?= (int)$groupIndex ?>">
                            <button type="button" class="sc-category-toggle" data-accordion-toggle aria-expanded="false" aria-controls="<?= $h($panelId) ?>">
                                <span class="sc-category-title-wrap"><span class="sc-category-kicker">دسته اصلی <?= $numFa($groupIndex) ?></span><strong><?= $h($group['name']) ?></strong><small><b data-category-count><?= $numFa(count($group['items'])) ?></b> محصول در پیشنهاد</small></span>
                                <span class="sc-category-finance"><strong data-category-value><?= $moneyFa($group['total']) ?></strong><small>ارزش محصولات انتخاب‌شده</small><em>سهم چیدمان: <span data-category-share><?= $numFa($group['share']) ?></span>٪</em></span>
                                <span class="sc-category-chevron" aria-hidden="true">⌄</span>
                            </button>
                            <div class="sc-category-panel" id="<?= $h($panelId) ?>" data-category-panel hidden>
                                <div class="sc-category-panel-inner">
                                    <div class="sc-category-panel-head"><span>این کالا در پیشنهاد انتخاب شده؛ برای خارج‌کردن از سبد پیشنهادی «حذف» را بزن.</span><span><?= $numFa(count($group['items'])) ?> کالا</span></div>
                                    <div class="sc-product-list">
                                    <?php foreach ($group['items'] as $item): ?>
                                        <article class="sc-product" data-product-id="<?= (int)$item['id'] ?>" data-category-key="<?= $h($groupKey) ?>" data-qty="<?= (int)$item['moq'] ?>" data-line-total="<?= (int)$item['line_total'] ?>" data-is-new="<?= !empty($item['is_new']) ? '1' : '0' ?>" data-product-name="<?= $h($item['name']) ?>">
                                            <a class="sc-product-image" href="/product/<?= $h($item['slug']) ?>?from=smart-cart" tabindex="-1" aria-hidden="true"><?php if (!empty($item['image_path'])): ?><img src="<?= $h($item['image_path']) ?>" alt="" loading="lazy" width="72" height="72"><?php else: ?><span><?= $svg('sock', 24) ?></span><?php endif; ?></a>
                                            <div class="sc-product-main"><div class="sc-product-tags"><span class="sc-included-mark">✓ در ترکیب</span><?php if (!empty($item['is_new'])): ?><span class="sc-reason is-new">جدید</span><?php elseif ((int)$item['sales_score'] > 0): ?><span class="sc-reason is-popular">پرفروش</span><?php elseif ((int)($item['is_admin_featured'] ?? 0) === 1): ?><span class="sc-reason is-manager">منتخب مدیر</span><?php else: ?><span class="sc-reason is-fit">تکمیل تنوع</span><?php endif; ?><?php if ((int)$item['sales_score'] > 0 && (int)($item['is_admin_featured'] ?? 0) === 1): ?><span class="sc-reason is-manager">منتخب مدیر</span><?php endif; ?><?php if ((int)$item['personal_sales_score'] > 0): ?><span class="sc-reason is-personal">خرید قبلی شما</span><?php endif; ?></div><a href="/product/<?= $h($item['slug']) ?>?from=smart-cart" class="sc-product-name"><?= $h($item['name']) ?></a><span class="sc-product-meta">کد <?= $h($item['code']) ?> · <?= $h($item['subcategory_name']) ?></span></div>
                                            <div class="sc-product-price"><strong><?= $moneyFa($item['line_total']) ?></strong><small><?= $numFa($item['moq']) ?> <?= $h($item['unit_label']) ?> × <?= $moneyFa($item['unit_price']) ?></small><span class="sc-item-status" role="status" aria-live="polite"></span></div>
                                            <button type="button" class="sc-product-remove" data-remove-product aria-label="حذف <?= $h($item['name']) ?> از پیشنهاد"><span aria-hidden="true">🗑</span> حذف</button>
                                            <div class="sc-product-dust" aria-hidden="true"></div>
                                        </article>
                                    <?php endforeach; ?>
                                    </div>
                                    <div class="sc-category-empty" hidden>همه محصولات این دسته حذف شده یا به سبد منتقل شده‌اند.</div>
                                </div>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
                <div class="sc-selection-dock" id="scSelectionDock" aria-live="polite">
                    <div class="sc-selection-top"><strong><span id="scSelectedCount"><?= $numFa(count($plan['items'])) ?></span> محصول در ترکیب خرید</strong><b id="scSelectedValue"><?= $moneyFa($plan['total']) ?></b></div>
                    <div class="sc-selection-chips" id="scSelectionChips" hidden></div>
                    <div class="sc-selection-actions"><button type="button" id="scRestoreRemoved" class="sc-restore-removed" disabled>بازگردانی حذف‌شده‌ها</button><button type="button" id="scAddAll"><span id="scAddLabel">افزودن همه به سبد</span> <span aria-hidden="true">↗</span><small class="sc-add-progress" hidden></small></button><a href="/cart">مشاهده سبد</a></div>
                </div>
            <?php else: ?>
                <div class="sc-empty"><span aria-hidden="true">✧</span><h3><?= $mode === 'store' ? 'محصول واجد شرایط کافی پیدا نشد' : 'با این بودجه محصولی پیدا نشد' ?></h3><p><?= $mode === 'store' ? 'تعداد محصولات فعال با قیمت معتبر و موجودی کافی برای تکمیل این پکیج کافی نیست.' : 'بودجه را افزایش بده یا سهم دسته‌ها و نسبت اولویت‌دار/جدید را تغییر بده.' ?></p></div>
            <?php endif; ?>
            <p class="sc-disclaimer">پیشنهادها بر پایه فروش تحویل‌شده، قیمت همکاری و موجودی قابل فروش هستند. مقدار سفارش هر کالا از حداقل سفارش و سقف ۲۵٪ موجودی قابل فروش بیشتر نمی‌شود؛ قیمت و موجودی هنگام افزودن به سبد دوباره کنترل خواهد شد.</p>
        </section>
    <?php endif; ?>
</section>

<script>
(function () {
    'use strict';
    var root = document.querySelector('.smart-cart-page');
    if (!root) return;
    var toEnglish = function (value) { return String(value).replace(/[۰-۹]/g, function (d) { return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)); }).replace(/[٠-٩]/g, function (d) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)); }); };
    var toFa = function (value) { return String(Math.round(Number(value) || 0)).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
    var formatMoney = function (value) { return Math.round(Number(value) || 0).toLocaleString('en-US').replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }).replace(/,/g, '٬') + ' تومان'; };

    // Return-state storage is scoped to this tab and only restored for the exact smart-cart URL.
    var smartCartReturnKey = 'rabeti.smartCart.return.v1';
    var pendingReturnState = null;
    function clearSmartCartReturnState() {
        try { window.sessionStorage.removeItem(smartCartReturnKey); } catch (error) {}
    }
    try {
        var storedReturnState = window.sessionStorage.getItem(smartCartReturnKey);
        if (storedReturnState) {
            var parsedReturnState = JSON.parse(storedReturnState);
            var currentSmartCartUrl = window.location.pathname + window.location.search;
            var returnStateAge = Date.now() - Number(parsedReturnState.savedAt || 0);
            if (parsedReturnState && parsedReturnState.version === 1 &&
                parsedReturnState.url === currentSmartCartUrl &&
                returnStateAge >= 0 && returnStateAge < 4 * 60 * 60 * 1000) {
                pendingReturnState = parsedReturnState;
            } else {
                clearSmartCartReturnState();
            }
        }
    } catch (error) {
        clearSmartCartReturnState();
    }
    // A BFCache restore already brings the live DOM/JS state back; discard the fallback snapshot.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) clearSmartCartReturnState();
    });

    // Preserve the animated AI orbit, nodes and signal field in the hero.
    (function initAiNetwork() {
        var canvas = document.getElementById('scAiCanvas');
        if (!canvas || !canvas.getContext) return;
        var ctx = canvas.getContext('2d'); if (!ctx) return;
        var size = 240, center = size / 2;
        var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var nodes = [];
        for (var i = 0; i < 22; i++) nodes.push({ angle:(Math.PI*2*i/22), radius:58+(i%4)*13, speed:(i%2?1:-1)*(0.00016+(i%5)*0.000025), phase:i*0.7 });
        var frame = 0;
        function draw(time) {
            ctx.clearRect(0,0,size,size); var t = reduced ? 0 : time; ctx.save(); ctx.translate(center,center);
            [54,77,99].forEach(function(r,index){ctx.beginPath();ctx.arc(0,0,r,0,Math.PI*2);ctx.strokeStyle=index===1?'rgba(177,139,82,.28)':'rgba(177,139,82,.13)';ctx.lineWidth=index===1?1.4:1;ctx.setLineDash(index===1?[3,7]:[]);ctx.stroke();});
            ctx.setLineDash([]);
            var points=nodes.map(function(node,index){var angle=node.angle+t*node.speed+node.phase*.002;var pulse=Math.sin(t*.0015+index)*4;return{x:Math.cos(angle)*(node.radius+pulse),y:Math.sin(angle)*(node.radius+pulse),alpha:.45+(Math.sin(t*.002+index)+1)*.22};});
            points.forEach(function(point,i){points.forEach(function(other,j){if(j<=i)return;var dx=point.x-other.x,dy=point.y-other.y,distance=Math.sqrt(dx*dx+dy*dy);if(distance<54){ctx.beginPath();ctx.moveTo(point.x,point.y);ctx.lineTo(other.x,other.y);ctx.strokeStyle='rgba(157,124,75,'+((1-distance/54)*.22)+')';ctx.lineWidth=.8;ctx.stroke();}});ctx.beginPath();ctx.arc(point.x,point.y,1.7+point.alpha,0,Math.PI*2);ctx.fillStyle='rgba(177,139,82,'+point.alpha+')';ctx.fill();});
            var sweep=(t*.00055)%(Math.PI*2);ctx.beginPath();ctx.arc(0,0,94,sweep,sweep+.72);ctx.strokeStyle='rgba(94,143,112,.58)';ctx.lineWidth=2.2;ctx.stroke();
            for(var n=0;n<18;n++){var a=n*2.399+t*.00008,r=30+((n*17)%70),flicker=.25+(Math.sin(t*.003+n*2)+1)*.25;ctx.fillStyle='rgba(194,159,103,'+flicker+')';ctx.fillRect(Math.cos(a)*r,Math.sin(a)*r,1.2,1.2);}
            ctx.restore();if(!reduced&&!document.hidden)frame=requestAnimationFrame(draw);
        }
        if(reduced) draw(0); else {frame=requestAnimationFrame(draw);document.addEventListener('visibilitychange',function(){if(document.hidden){cancelAnimationFrame(frame);frame=0;}else if(!frame)frame=requestAnimationFrame(draw);});}
    })();

    // Mode/package navigation: a short, controlled 3D page turn instead of a sudden jump.
    function navigateWithSoftTurn(link, delay, onStart){
        if(!link || link.classList.contains('is-loading'))return;
        link.classList.add('is-loading');
        clearSmartCartReturnState();
        if(typeof onStart==='function')onStart();
        root.classList.add('sc-route-leaving');
        window.setTimeout(function(){window.location.assign(link.href);},delay);
    }
    document.querySelectorAll('[data-mode-link]').forEach(function(link){link.addEventListener('click',function(event){
        if(event.metaKey||event.ctrlKey||event.shiftKey||event.altKey||event.button!==0)return;
        event.preventDefault();
        navigateWithSoftTurn(link,390,function(){var label=link.querySelector('b');if(label)label.textContent='در حال تغییر چیدمان…';});
    });});
    document.querySelectorAll('[data-package-select]').forEach(function(link){link.addEventListener('click',function(event){
        if(event.metaKey||event.ctrlKey||event.shiftKey||event.altKey||event.button!==0)return;
        event.preventDefault();
        navigateWithSoftTurn(link,390,function(){var loading=document.getElementById('scPackageLoading');if(loading)loading.hidden=false;var cta=link.querySelector('.sc-package-cta');if(cta)cta.textContent='در حال تحلیل…';});
    });});
    document.querySelectorAll('.sc-change-package').forEach(function(link){link.addEventListener('click',function(event){
        if(event.metaKey||event.ctrlKey||event.shiftKey||event.altKey||event.button!==0)return;
        event.preventDefault();
        navigateWithSoftTurn(link,390,function(){});
    });});

    var revealCards=document.querySelectorAll('[data-reveal]');
    if('IntersectionObserver' in window){var observer=new IntersectionObserver(function(entries){entries.forEach(function(entry){if(entry.isIntersecting){entry.target.classList.add('is-visible');observer.unobserve(entry.target);}});},{threshold:.08,rootMargin:'0px 0px -24px 0px'});revealCards.forEach(function(card){observer.observe(card);});}else revealCards.forEach(function(card){card.classList.add('is-visible');});

    // Category accordion: exclusive panels, GPU-friendly 3D reveal and viewport anchoring.
    var categoryToggles=Array.prototype.slice.call(document.querySelectorAll('[data-accordion-toggle]'));
    var categoryMotionMs=590;
    var categoryAnchorLockId=0;
    var categoryScrollRestore=null;
    function lockCategoryViewport(anchor,duration){
        if(!anchor)return;
        var lockId=++categoryAnchorLockId;
        var start=performance.now();
        var anchorTop=anchor.getBoundingClientRect().top;
        var htmlStyle=document.documentElement.style;
        var bodyStyle=document.body.style;
        // If a second category is selected mid-animation, cancel the previous lock
        // but retain the original scroll styles until the newest lock finishes.
        if(!categoryScrollRestore)categoryScrollRestore={html:htmlStyle.scrollBehavior,body:bodyStyle.scrollBehavior};
        htmlStyle.scrollBehavior='auto';
        bodyStyle.scrollBehavior='auto';
        function restoreScrollBehavior(){
            if(lockId!==categoryAnchorLockId||!categoryScrollRestore)return;
            htmlStyle.scrollBehavior=categoryScrollRestore.html;
            bodyStyle.scrollBehavior=categoryScrollRestore.body;
            categoryScrollRestore=null;
        }
        function keepAnchor(now){
            if(lockId!==categoryAnchorLockId)return;
            if(!anchor.isConnected){restoreScrollBehavior();return;}
            var delta=anchor.getBoundingClientRect().top-anchorTop;
            if(Math.abs(delta)>.45)window.scrollBy(0,delta);
            if(now-start<duration){requestAnimationFrame(keepAnchor);}
            else{restoreScrollBehavior();}
        }
        requestAnimationFrame(keepAnchor);
    }
    function closeCategory(toggle){
        var panel=document.getElementById(toggle.getAttribute('aria-controls'));
        var card=toggle.closest('.sc-category-card');
        if(!panel||toggle.getAttribute('aria-expanded')!=='true')return;
        if(panel._scTransitionTimer)window.clearTimeout(panel._scTransitionTimer);
        toggle.setAttribute('aria-expanded','false');
        if(card)card.classList.remove('is-open');
        panel.dataset.scOpen='0';
        panel._scTransitionTimer=window.setTimeout(function(){
            if(panel.dataset.scOpen==='0')panel.hidden=true;
        },categoryMotionMs+35);
    }
    function openCategory(toggle){
        var panel=document.getElementById(toggle.getAttribute('aria-controls'));
        var card=toggle.closest('.sc-category-card');
        if(!panel)return;
        if(panel._scTransitionTimer)window.clearTimeout(panel._scTransitionTimer);
        panel.hidden=false;
        panel.dataset.scOpen='1';
        toggle.setAttribute('aria-expanded','true');
        requestAnimationFrame(function(){
            if(panel.dataset.scOpen!=='1')return;
            if(card)card.classList.add('is-open');
        });
    }
    function setPanel(toggle,open){
        var card=toggle.closest('.sc-category-card');
        if(open){
            // Close any previously expanded category before revealing the next one.
            categoryToggles.forEach(function(other){if(other!==toggle)closeCategory(other);});
            openCategory(toggle);
        }else{
            closeCategory(toggle);
        }
        // Keep the selected category at the same viewport coordinate while an earlier
        // open panel collapses. This prevents the small but irritating scroll twitch.
        lockCategoryViewport(card,categoryMotionMs+40);
    }
    categoryToggles.forEach(function(toggle){toggle.addEventListener('click',function(){setPanel(toggle,toggle.getAttribute('aria-expanded')!=='true');});});

    // Live category mix and popular/new mix controls.
    var form=document.getElementById('scSmartForm');
    if(form){
        var sliders=Array.prototype.slice.call(form.querySelectorAll('.sc-share-slider'));
        var totalLabel=document.getElementById('scShareTotal');
        var budgetInput=document.getElementById('scBudget');
        var popularRange=document.getElementById('scPopularRange');
        var maxFixedCategories=Math.max(0,parseInt(form.dataset.maxFixed,10)||0);
        var shareDriverInput=document.getElementById('scShareDriver');
        var budgetValue=function(){return parseInt(toEnglish(budgetInput?budgetInput.value:'0').replace(/[^\d]/g,''),10)||0;};
        var groupDigits=function(digits){return digits.replace(/\B(?=(\d{3})+(?!\d))/g,'٬');};
        function isFixedSlider(slider){var item=slider.closest('.sc-allocation-item');return !!item&&item.dataset.fixed==='1';}
        function fixedCount(){return sliders.filter(isFixedSlider).length;}
        function updateFixedControls(){
            var count=fixedCount();
            sliders.forEach(function(slider){
                var item=slider.closest('.sc-allocation-item');
                if(!item)return;
                var fixed=item.dataset.fixed==='1';
                var singleCategory=sliders.length===1;
                if(singleCategory)slider.value='100';
                var button=item.querySelector('[data-share-lock]');
                var shareInput=item.querySelector('[data-share-input]');
                var fixedInput=item.querySelector('[data-fixed-input]');
                slider.disabled=fixed||singleCategory;
                slider.setAttribute('aria-disabled',(fixed||singleCategory)?'true':'false');
                if(shareInput)shareInput.value=String(Math.max(0,Math.min(100,parseInt(slider.value,10)||0)));
                if(fixedInput)fixedInput.value=fixed?'1':'0';
                if(button){
                    button.setAttribute('aria-pressed',fixed?'true':'false');
                    button.disabled=singleCategory||(!fixed&&(count>=maxFixedCategories||maxFixedCategories===0));
                    var icon=button.querySelector('[data-share-lock-icon]');
                    var label=button.querySelector('[data-share-lock-label]');
                    if(icon)icon.textContent=fixed?'🔒':'🔓';
                    if(label)label.textContent=fixed?'آزاد کردن سهم':'ثابت‌کردن سهم';
                    button.title=fixed?'برای آزاد کردن این سهم کلیک کن':'این درصد را ثابت کن';
                }
            });
            var note=document.getElementById('scShareRuleNote');
            if(note){
                if(sliders.length===1)note.textContent='سهم تنها دسته فعال به‌صورت خودکار ۱۰۰٪ است.';
                else if(sliders.length===2)note.textContent='هر دو دسته آزاد می‌مانند؛ با تغییر سهم هرکدام، فقط سهم دسته دیگر برای تکمیل ۱۰۰٪ جبران می‌شود.';
                else note.textContent='دسته‌های ثابت: '+toFa(count)+' از '+toFa(maxFixedCategories)+'؛ دست‌کم دو دسته آزاد می‌مانند. با تغییر هر سهم، فقط همان دسته و آخرین دسته آزاد جبران‌کننده تغییر می‌کنند؛ اگر آخرین دسته را تغییر دهید، دسته آزاد قبلی جبران می‌کند.';
            }
        }
        function applyFormReturnState(){
            if(!pendingReturnState||!pendingReturnState.form)return;
            var state=pendingReturnState.form;
            if(state.shares&&typeof state.shares==='object'){
                sliders.forEach(function(slider){
                    var key=slider.closest('.sc-allocation-item').dataset.category;
                    if(Object.prototype.hasOwnProperty.call(state.shares,key)){
                        var value=Number(state.shares[key]);
                        if(Number.isFinite(value))slider.value=String(Math.max(0,Math.min(100,Math.round(value))));
                    }
                });
            }
            if(budgetInput&&typeof state.budget==='string')budgetInput.value=state.budget;
            if(popularRange&&Number.isFinite(Number(state.popularPercent)))popularRange.value=String(Math.max(0,Math.min(100,Number(state.popularPercent))));
            if(Array.isArray(state.fixedKeys)){
                var fixedSet=new Set(state.fixedKeys.map(String));
                var restoredFixedCount=0;
                sliders.forEach(function(slider){
                    var item=slider.closest('.sc-allocation-item');
                    var shouldFix=fixedSet.has(String(item.dataset.category))&&restoredFixedCount<maxFixedCategories;
                    item.dataset.fixed=shouldFix?'1':'0';
                    if(shouldFix)restoredFixedCount++;
                });
            }
            if(shareDriverInput&&typeof state.shareDriver==='string')shareDriverInput.value=state.shareDriver;
        }
        if(pendingReturnState&&pendingReturnState.form)applyFormReturnState();
        function updateShares(){
            var total=sliders.reduce(function(sum,s){return sum+(parseInt(s.value,10)||0);},0);
            var budget=budgetValue();
            sliders.forEach(function(slider){
                var item=slider.closest('.sc-allocation-item');
                var share=Math.max(0,Math.min(100,parseInt(slider.value,10)||0));
                var shareValue=item.querySelector('.sc-share-value');
                var shareMoney=item.querySelector('.sc-share-money');
                var shareInput=item.querySelector('[data-share-input]');
                if(shareInput)shareInput.value=String(share);
                if(shareValue)shareValue.textContent=toFa(share)+'٪';
                if(shareMoney){
                    var target=form.dataset.shareMode==='products'?Math.round((parseInt(form.dataset.packageTotal,10)||0)*share/100):Math.floor(budget*share/100);
                    shareMoney.textContent=form.dataset.shareMode==='products'?toFa(target)+' محصول':formatMoney(target);
                }
                slider.style.setProperty('--share-progress',share+'%');
            });
            if(totalLabel)totalLabel.textContent=toFa(total)+'٪';
        }
        function redistributeFrom(active){
            if(!active||isFixedSlider(active))return;

            var unlocked=sliders.filter(function(slider){return !isFixedSlider(slider);});
            if(unlocked.length<2)return;

            // The last unlocked category is the default compensator. If the
            // customer moves that category itself, the previous unlocked one
            // becomes the compensator for this change. No third category moves.
            var compensator=unlocked[unlocked.length-1]!==active
                ? unlocked[unlocked.length-1]
                : unlocked[unlocked.length-2];
            if(!compensator)return;

            var protectedTotal=sliders.filter(function(slider){return slider!==active&&slider!==compensator;})
                .reduce(function(sum,slider){return sum+(parseInt(slider.value,10)||0);},0);
            var maxActive=Math.max(0,100-protectedTotal);
            var activeValue=Math.max(0,Math.min(maxActive,parseInt(active.value,10)||0));
            active.value=String(activeValue);
            compensator.value=String(Math.max(0,100-protectedTotal-activeValue));

            var activeItem=active.closest('.sc-allocation-item');
            if(shareDriverInput&&activeItem)shareDriverInput.value=String(activeItem.dataset.category||'');
        }
        function toggleFixedCategory(button){
            var item=button.closest('.sc-allocation-item');
            var slider=item&&item.querySelector('.sc-share-slider');
            if(!item||!slider)return;
            var currentlyFixed=item.dataset.fixed==='1';
            if(!currentlyFixed&&fixedCount()>=maxFixedCategories){
                if(window.showToast)window.showToast('حداکثر '+toFa(maxFixedCategories)+' دسته را می‌توان ثابت کرد؛ دو دسته باید آزاد بمانند.');
                return;
            }
            item.dataset.fixed=currentlyFixed?'0':'1';
            updateFixedControls();
            updateShares();
        }
        sliders.forEach(function(slider){
            slider.addEventListener('input',function(){
                if(isFixedSlider(slider))return;
                redistributeFrom(slider);
                updateShares();
            });
        });
        form.querySelectorAll('[data-share-lock]').forEach(function(button){
            button.addEventListener('click',function(){toggleFixedCategory(button);});
        });
        updateFixedControls();
        if(budgetInput)budgetInput.addEventListener('input',function(){var digits=toEnglish(budgetInput.value).replace(/[^\d]/g,'').slice(0,10);budgetInput.value=groupDigits(digits).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d];});updateShares();});
        function updatePopular(){var value=Math.max(0,Math.min(100,parseInt(popularRange?popularRange.value:'75',10)||0));var pop=document.getElementById('scPopularValue'),fresh=document.getElementById('scNewValue');if(pop)pop.textContent=toFa(value)+'٪';if(fresh)fresh.textContent=toFa(100-value)+'٪';if(popularRange)popularRange.style.setProperty('--share-progress',value+'%');}
        if(popularRange)popularRange.addEventListener('input',updatePopular);
        updateShares();updatePopular();
        form.addEventListener('submit',function(event){
            if(form.dataset.scRoutePending==='1')return;
            event.preventDefault();
            clearSmartCartReturnState();
            var button=document.getElementById('scBuildPlan');
            if(button){button.disabled=true;button.classList.add('is-processing');button.dataset.originalText=button.textContent;button.textContent='موتور هوشمند در حال محاسبه…';}
            form.dataset.scRoutePending='1';
            root.classList.add('sc-route-leaving');
            window.setTimeout(function(){form.submit();},310);
        });
    }

    // Every recommended product starts selected. Removing a product is the opt-out action.
    var productRows=Array.prototype.slice.call(document.querySelectorAll('.sc-product'));
    var selectedProducts=new Map(),removedProducts=new Map();
    var dock=document.getElementById('scSelectionDock'),chips=document.getElementById('scSelectionChips');
    var selectedCount=document.getElementById('scSelectedCount'),selectedValue=document.getElementById('scSelectedValue');
    var addAll=document.getElementById('scAddAll'),restoreRemoved=document.getElementById('scRestoreRemoved');
    var addBusy=false;
    productRows.forEach(function(row){selectedProducts.set(String(row.dataset.productId),row);var button=row.querySelector('[data-remove-product]');if(button)button.addEventListener('click',function(){if(!addBusy)removeProduct(row);});});
    function createDust(row){var layer=row.querySelector('.sc-product-dust');if(!layer)return;layer.innerHTML='';for(var i=0;i<34;i++){var particle=document.createElement('span');var angle=(Math.PI*2*i/34)+(Math.random()-.5)*.42;var distance=24+Math.random()*84;particle.className='sc-dust-particle';particle.style.left=(7+Math.random()*86)+'%';particle.style.top=(10+Math.random()*80)+'%';particle.style.setProperty('--dust-x',(Math.cos(angle)*distance)+'px');particle.style.setProperty('--dust-y',(Math.sin(angle)*distance)+'px');particle.style.setProperty('--dust-delay',(Math.random()*180)+'ms');layer.appendChild(particle);}}
    function captureProductPositions(list,exclude){var positions=new Map();if(!list)return positions;Array.prototype.forEach.call(list.querySelectorAll('.sc-product'),function(item){if(item!==exclude&&!item.hidden)positions.set(item,{left:item.getBoundingClientRect().left,top:item.getBoundingClientRect().top});});return positions;}
    function animateProductReflow(list,positions){if(!list||!positions||!positions.size)return;requestAnimationFrame(function(){positions.forEach(function(before,item){if(!item.isConnected||item.hidden)return;var after=item.getBoundingClientRect();var dx=before.left-after.left,dy=before.top-after.top;if(Math.abs(dx)+Math.abs(dy)<1)return;if(item.animate)item.animate([{transform:'translate3d('+dx+'px,'+dy+'px,0)'},{transform:'translate3d(0,0,0)'}],{duration:420,easing:'cubic-bezier(.22,.75,.25,1)'});});});}
    function updateCategoryStats(){var total=0;var categoryCards=document.querySelectorAll('[data-category-card]');categoryCards.forEach(function(card){var key=String(card.dataset.categoryCard);var rows=Array.prototype.slice.call(card.querySelectorAll('.sc-product'));var active=rows.filter(function(row){return selectedProducts.has(String(row.dataset.productId));});var value=active.reduce(function(sum,row){return sum+(parseInt(row.dataset.lineTotal,10)||0);},0);total+=value;var countEl=card.querySelector('[data-category-count]');var valueEl=card.querySelector('[data-category-value]');var empty=card.querySelector('.sc-category-empty');if(countEl)countEl.textContent=toFa(active.length);if(valueEl)valueEl.textContent=formatMoney(value);if(empty)empty.hidden=rows.some(function(row){return selectedProducts.has(String(row.dataset.productId))&&row.dataset.added!=='1'&&!row.hidden;});});var count=selectedProducts.size;var summaryCount=document.getElementById('scSummaryCount');var summaryValue=document.getElementById('scSummaryValue');var summaryRemaining=document.getElementById('scSummaryRemaining');if(selectedCount)selectedCount.textContent=toFa(count);if(selectedValue)selectedValue.textContent=formatMoney(total);if(summaryCount)summaryCount.innerHTML=toFa(count)+' <small>محصول</small>';if(summaryValue)summaryValue.textContent=formatMoney(total);if(summaryRemaining){var budget=parseInt(toEnglish((document.getElementById('scBudget')||{}).value||'0').replace(/[^\d]/g,''),10)||0;summaryRemaining.textContent=formatMoney(Math.max(0,budget-total));}var summaryCategories=document.getElementById('scSummaryCategories');if(summaryCategories)summaryCategories.innerHTML=toFa(Array.prototype.filter.call(categoryCards,function(card){return Array.prototype.some.call(card.querySelectorAll('.sc-product'),function(row){return selectedProducts.has(String(row.dataset.productId));});}).length)+' <small>دسته</small>';var summaryMix=document.getElementById('scSummaryMix');if(summaryMix){var popular=0,fresh=0;selectedProducts.forEach(function(row){if(row.dataset.isNew==='1')fresh++;else popular++;});summaryMix.innerHTML=toFa(popular)+' <small>اولویت‌دار</small> · '+toFa(fresh)+' <small>جدید</small>'; }} 
    function updateDock(){if(!dock)return;var total=0;selectedProducts.forEach(function(row){total+=parseInt(row.dataset.lineTotal,10)||0;});if(chips){chips.innerHTML='';removedProducts.forEach(function(row,id){var chip=document.createElement('button');chip.type='button';chip.className='sc-selected-chip';chip.dataset.restoreProduct=id;var name=document.createElement('span');name.textContent=row.dataset.productName;var undo=document.createElement('i');undo.textContent='↶';undo.setAttribute('aria-hidden','true');chip.appendChild(name);chip.appendChild(undo);chips.appendChild(chip);});chips.hidden=removedProducts.size===0;}if(addAll){var pending=Array.from(selectedProducts.values()).filter(function(row){return row.dataset.added!=='1';}).length;addAll.disabled=pending===0||addBusy;var label=document.getElementById('scAddLabel');if(label)label.textContent=pending===0?'همه محصولات به سبد اضافه شدند':'افزودن همه به سبد';var progress=addAll.querySelector('.sc-add-progress');if(progress&&!addBusy)progress.hidden=true;}if(restoreRemoved)restoreRemoved.disabled=removedProducts.size===0||addBusy;updateCategoryStats();}
    function removeProduct(row){
        if(!row||row.dataset.added==='1')return;
        var id=String(row.dataset.productId);
        if(!selectedProducts.has(id))return;
        selectedProducts.delete(id);
        removedProducts.set(id,row);
        createDust(row);
        row.classList.add('is-disintegrating');
        updateDock();
        window.setTimeout(function(){
            if(!removedProducts.has(id))return;
            var rowHeight=Math.max(1,Math.ceil(row.getBoundingClientRect().height));
            row.style.height=rowHeight+'px';
            row.style.maxHeight=rowHeight+'px';
            row.getBoundingClientRect();
            row.classList.add('is-collapsing');
            requestAnimationFrame(function(){
                if(!removedProducts.has(id))return;
                row.style.height='0px';
                row.style.maxHeight='0px';
                row.style.minHeight='0px';
                row.style.paddingTop='0px';
                row.style.paddingBottom='0px';
                row.style.marginTop='0px';
                row.style.marginBottom='0px';
                row.style.borderTopWidth='0px';
                row.style.borderBottomWidth='0px';
            });
            window.setTimeout(function(){
                if(!removedProducts.has(id))return;
                var productList=row.closest('.sc-product-list');
                var positions=captureProductPositions(productList,row);
                row.hidden=true;
                row.classList.remove('is-disintegrating','is-collapsing');
                row.style.cssText='';
                animateProductReflow(productList,positions);
            },300);
        },680);
    }
    function restoreProduct(id){
        id=String(id);
        var row=removedProducts.get(id);
        if(!row)return;
        removedProducts.delete(id);
        selectedProducts.set(id,row);
        var productList=row.closest('.sc-product-list');
        var positions=captureProductPositions(productList,row);
        row.style.cssText='';
        row.hidden=false;
        animateProductReflow(productList,positions);
        row.classList.remove('is-disintegrating','is-collapsing');
        row.classList.add('is-restoring');
        var status=row.querySelector('.sc-item-status');
        if(status){status.textContent='';status.classList.remove('is-error');}
        window.setTimeout(function(){row.classList.remove('is-restoring');},520);
        updateDock();
    }
    if(chips)chips.addEventListener('click',function(event){var chip=event.target.closest('[data-restore-product]');if(chip&&!addBusy)restoreProduct(chip.dataset.restoreProduct);});
    function restoreAllRemoved(){if(addBusy)return;Array.from(removedProducts.keys()).forEach(restoreProduct);}
    if(restoreRemoved)restoreRemoved.addEventListener('click',restoreAllRemoved);

    function applyProductReturnState(state){
        if(!state)return;
        var selectedIds=new Set(Array.isArray(state.selectedIds)?state.selectedIds.map(String):[]);
        var removedIds=new Set(Array.isArray(state.removedIds)?state.removedIds.map(String):[]);
        var addedIds=new Set(Array.isArray(state.addedIds)?state.addedIds.map(String):[]);
        productRows.forEach(function(row){
            var id=String(row.dataset.productId);
            row.style.cssText='';
            row.classList.remove('is-disintegrating','is-collapsing','is-restoring');
            var wasAdded=addedIds.has(id);
            if(wasAdded)row.dataset.added='1';else delete row.dataset.added;
            if(selectedIds.has(id))selectedProducts.set(id,row);
            else selectedProducts.delete(id);
            if(removedIds.has(id)){
                selectedProducts.delete(id);
                removedProducts.set(id,row);
                row.hidden=true;
            }else{
                removedProducts.delete(id);
                row.hidden=wasAdded||!selectedIds.has(id);
            }
            if(state.statuses&&Object.prototype.hasOwnProperty.call(state.statuses,id)){
                var status=row.querySelector('.sc-item-status');
                if(status)status.textContent=String(state.statuses[id]||'');
            }
        });
        var openKey=state.openCategory===null?null:String(state.openCategory);
        if(openKey!==null){
            categoryToggles.forEach(function(toggle){
                var card=toggle.closest('[data-category-card]');
                var isOpen=!!card&&String(card.dataset.categoryCard)===openKey;
                var panel=document.getElementById(toggle.getAttribute('aria-controls'));
                toggle.setAttribute('aria-expanded',isOpen?'true':'false');
                if(panel&&isOpen){
                    var motionNodes=[panel];
                    Array.prototype.push.apply(motionNodes,Array.prototype.slice.call(panel.querySelectorAll('*')));
                    var chevron=card&&card.querySelector('.sc-category-chevron');
                    if(chevron)motionNodes.push(chevron);
                    var savedMotionStyles=motionNodes.map(function(node){
                        var saved={node:node,transition:node.style.transition,animation:node.style.animation};
                        node.style.transition='none';
                        node.style.animation='none';
                        return saved;
                    });
                    panel.hidden=false;
                    panel.dataset.scOpen='1';
                    if(card)card.classList.add('is-open');
                    panel.getBoundingClientRect();
                    savedMotionStyles.forEach(function(saved){
                        saved.node.style.transition=saved.transition;
                        saved.node.style.animation=saved.animation;
                    });
                }else{
                    if(panel){panel.hidden=true;panel.dataset.scOpen='0';}
                    if(card)card.classList.remove('is-open');
                }
            });
        }
        updateDock();
        if(Number.isFinite(Number(state.scrollY))){
            var restoreY=Math.max(0,Number(state.scrollY));
            requestAnimationFrame(function(){
                requestAnimationFrame(function(){
                    document.documentElement.style.scrollBehavior='auto';
                    document.body.style.scrollBehavior='auto';
                    window.scrollTo(0,restoreY);
                    requestAnimationFrame(function(){
                        document.documentElement.style.scrollBehavior='';
                        document.body.style.scrollBehavior='';
                    });
                });
            });
        }
    }
    function saveSmartCartReturnState(){
        var formState=null;
        if(form){
            var shares={},fixedKeys=[];
            sliders.forEach(function(slider){
                var item=slider.closest('.sc-allocation-item');
                if(!item)return;
                var key=String(item.dataset.category);
                shares[key]=Math.max(0,Math.min(100,parseInt(slider.value,10)||0));
                if(item.dataset.fixed==='1')fixedKeys.push(key);
            });
            formState={
                shares:shares,
                fixedKeys:fixedKeys,
                budget:budgetInput?String(budgetInput.value||''):'',
                popularPercent:popularRange?Number(popularRange.value):75,
                shareDriver:shareDriverInput?String(shareDriverInput.value||''):''
            };
        }
        var openToggle=document.querySelector('[data-accordion-toggle][aria-expanded="true"]');
        var openCard=openToggle&&openToggle.closest('[data-category-card]');
        var statuses={};
        productRows.forEach(function(row){
            var status=row.querySelector('.sc-item-status');
            if(status&&status.textContent)statuses[String(row.dataset.productId)]=status.textContent;
        });
        var state={
            version:1,
            url:window.location.pathname+window.location.search,
            savedAt:Date.now(),
            scrollY:window.scrollY||window.pageYOffset||0,
            form:formState,
            openCategory:openCard?String(openCard.dataset.categoryCard):null,
            selectedIds:Array.from(selectedProducts.keys()),
            removedIds:Array.from(removedProducts.keys()),
            addedIds:productRows.filter(function(row){return row.dataset.added==='1';}).map(function(row){return String(row.dataset.productId);}),
            statuses:statuses
        };
        try{window.sessionStorage.setItem(smartCartReturnKey,JSON.stringify(state));}catch(error){}
    }
    if(pendingReturnState){
        applyProductReturnState(pendingReturnState);
        clearSmartCartReturnState();
    }
    document.querySelectorAll('.sc-product a[href*="/product/"]').forEach(function(link){
        link.addEventListener('click',function(event){
            if(event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
            if(link.target&&link.target!=='_self')return;
            saveSmartCartReturnState();
        },true);
    });

    function addProduct(row){var data=new FormData();data.append('action','add');data.append('product_id',row.dataset.productId);data.append('qty',row.dataset.qty);var meta=document.querySelector('meta[name="csrf-token"]');var token=meta?meta.content:'';return fetch('/api/cart',{method:'POST',body:data,credentials:'same-origin',cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':token}}).then(function(response){return response.json().then(function(body){if(!response.ok||!body||!body.ok)throw new Error(body&&body.error?body.error:'افزودن کالا انجام نشد.');return body;});});}
    if(addAll)addAll.addEventListener('click',async function(){if(addBusy||selectedProducts.size===0)return;var meta=document.querySelector('meta[name="csrf-token"]');if(!meta||!meta.content){if(window.showToast)window.showToast('نشست امنیتی معتبر نیست؛ صفحه را رفرش کنید.');return;}addBusy=true;addAll.disabled=true;var batch=Array.from(selectedProducts.entries()).filter(function(entry){return entry[1].dataset.added!=='1';});if(!batch.length){addBusy=false;updateDock();return;}var success=0,failed=0;var progress=addAll.querySelector('.sc-add-progress');if(progress)progress.hidden=false;for(var i=0;i<batch.length;i++){var id=batch[i][0],row=batch[i][1];if(progress)progress.textContent=toFa(i+1)+' از '+toFa(batch.length);try{var result=await addProduct(row);success++;row.dataset.added='1';row.hidden=true;if(window.updateCartBadges)window.updateCartBadges(result.count||0,result);}catch(error){failed++;var status=row.querySelector('.sc-item-status');if(status){status.textContent=error&&error.message?error.message:'افزودن کالا ناموفق بود.';status.classList.add('is-error');}}updateDock();}addBusy=false;if(progress)progress.hidden=true;updateDock();if(success&&window.showToast)window.showToast(toFa(success)+' محصول به سبد خرید اضافه شد.');if(failed&&window.showToast)window.showToast(toFa(failed)+' محصول اضافه نشد؛ دوباره تلاش کن.');});
    updateDock();
})();
</script>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
