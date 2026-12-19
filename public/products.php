<?php
/*  products.php Auto-detect bootstrap (local + host) */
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

$h = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$catSlug     = trim((string)($_GET['cat'] ?? ''));
$searchQuery = trim((string)($_GET['q'] ?? ''));
$brandParam  = $_GET['brand'] ?? null;
// brand تکی برای مسیر صفحه اختصاصی برند است؛ brand[] آرایه فیلتر کاتالوگ است.
$brandSlug   = is_scalar($brandParam) ? trim((string)$brandParam) : '';
$activeCat   = null;
$brandProfile = null;
$brandAliases = [];

$moneyFa = static function ($amount, int $decimals = 0): string {
    $formatted = number_format((float)$amount, $decimals, '.', ',');
    $formatted = strtr($formatted, [
        '0' => '۰',
        '1' => '۱',
        '2' => '۲',
        '3' => '۳',
        '4' => '۴',
        '5' => '۵',
        '6' => '۶',
        '7' => '۷',
        '8' => '۸',
        '9' => '۹',
        ',' => '٬',
        '.' => '٫',
    ]);
    return $formatted . ' تومان';
};

$numFa = static function ($value, int $decimals = 0): string {
    $formatted = number_format((float)$value, $decimals, '.', ',');
    return strtr($formatted, [
        '0' => '۰',
        '1' => '۱',
        '2' => '۲',
        '3' => '۳',
        '4' => '۴',
        '5' => '۵',
        '6' => '۶',
        '7' => '۷',
        '8' => '۸',
        '9' => '۹',
        ',' => '٬',
        '.' => '٫',
    ]);
};

/* ============================================================
 * صفحه اختصاصی برند (همان کاتالوگ محصولات، با فیلتر برند)
 * ============================================================ */
if ($brandSlug !== '') {
    try {
        $stmt = db()->prepare("SELECT * FROM brand_profiles WHERE slug = ? AND is_active = 1 AND has_landing_page = 1 LIMIT 1");
        $stmt->execute([$brandSlug]);
        $brandProfile = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($brandProfile) {
            $aliasStmt = db()->prepare("SELECT alias_value FROM brand_profile_aliases WHERE brand_profile_id = ? ORDER BY id");
            $aliasStmt->execute([(int)$brandProfile['id']]);
            $brandAliases = $aliasStmt->fetchAll(PDO::FETCH_COLUMN);
        }
    } catch (Throwable $e) {
        error_log('Rabeti brand landing page: ' . $e->getMessage());
        $brandProfile = null;
    }

    if (!$brandProfile || !$brandAliases) {
        http_response_code(404);
        $pageTitle = 'صفحه برند پیدا نشد | رابطی';
        $pageRobots = 'noindex,follow';
        ob_start();
        echo '<div class="empty-state"><h2>این صفحه برند در دسترس نیست</h2><a href="/products" class="btn btn-orange">مشاهده همه محصولات</a></div>';
        $content = ob_get_clean();
        require ROOT_PATH . '/views/layouts/main.php';
        exit;
    }
}

/* ============================================================
 * دسته فعال
 * ============================================================ */
if ($catSlug !== '') {
    $stmt = db()->prepare("SELECT * FROM categories WHERE slug = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$catSlug]);
    $activeCat = $stmt->fetch();

    if (!$activeCat) {
        http_response_code(404);
        $pageTitle = 'دسته یافت نشد';
        $metaRobots = 'noindex';
        ob_start();
?>
        <div class="empty-state">
            <h2>این دسته پیدا نشد</h2>
            <a href="/products" class="btn btn-orange">همه محصولات</a>
        </div>
<?php
        $content = ob_get_clean();
        require ROOT_PATH . '/views/layouts/main.php';
        exit;
    }
}

/* ============================================================
 * پیدا کردن همه IDهای مرتبط
 * ============================================================ */
$categoryIds   = [];
$isParent      = false;
$activeCatPath = [];

if ($activeCat) {
    $activeId = (int)$activeCat['id'];
    $stmt = db()->prepare("SELECT id, name, slug FROM categories WHERE parent_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC");
    $stmt->execute([$activeId]);
    $children = $stmt->fetchAll();

    if ($children) {
        $isParent = true;
        $categoryIds[] = $activeId;
        foreach ($children as $ch) {
            $categoryIds[] = (int)$ch['id'];
        }
    } else {
        $categoryIds[] = $activeId;
        if (!empty($activeCat['parent_id'])) {
            $stmt = db()->prepare("SELECT id, name, slug FROM categories WHERE id = ? LIMIT 1");
            $stmt->execute([(int)$activeCat['parent_id']]);
            $parentRow = $stmt->fetch();
            if ($parentRow) {
                $activeCatPath[] = $parentRow;
            }
        }
    }
    $activeCatPath[] = [
        'id'   => $activeId,
        'name' => $activeCat['name'],
        'slug' => $activeCat['slug'],
    ];
}

/* ============================================================
 * فیلتر، مرتب‌سازی و صفحه‌بندی کاتالوگ
 * ============================================================ */
$sort = isset($_GET['sort']) && is_scalar($_GET['sort']) ? (string)$_GET['sort'] : 'newest';
$sortOrders = [
    'newest' => 'p.id DESC',
    'oldest' => 'p.id ASC',
    'code_asc' => 'CAST(p.code AS UNSIGNED) ASC, p.code ASC, p.id ASC',
    'code_desc' => 'CAST(p.code AS UNSIGNED) DESC, p.code DESC, p.id DESC',
    'stock' => 'qty_available DESC, p.id DESC',
];
$priceSorts = ['price_asc', 'price_desc'];
if (!isset($sortOrders[$sort]) && !in_array($sort, $priceSorts, true)) {
    $sort = 'newest';
}
$inStockOnly = isset($_GET['in_stock']) && is_scalar($_GET['in_stock']) && (string)$_GET['in_stock'] === '1';


/* فیلترهای چندانتخابی؛ مقادیر نهایی فقط پس از تطبیق با گزینه‌های دیتابیس پذیرفته می‌شوند. */
$readFacetInput = static function ($value, int $maxLength = 180): array {
    if (!is_array($value)) return [];
    $result = [];
    foreach ($value as $item) {
        if (!is_scalar($item)) continue;
        $item = trim((string)$item);
        if ($item === '' || strlen($item) > $maxLength) continue;
        $result[$item] = $item;
        if (count($result) >= 40) break;
    }
    return array_values($result);
};
$normalizeFacetValue = static function ($value): string {
    $value = trim((string)$value);
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
};
$requestedBrandTokens = $readFacetInput($_GET['brand'] ?? [], 180);
$requestedColorValues = $readFacetInput($_GET['color'] ?? [], 120);

$pageNumber = isset($_GET['page']) && is_scalar($_GET['page'])
    ? filter_var((string)$_GET['page'], FILTER_VALIDATE_INT)
    : 1;
$pageNumber = is_int($pageNumber) && $pageNumber > 0 ? $pageNumber : 1;
$perPage = 24;

$fromWhere = "
    FROM products p
    JOIN categories c ON c.id = p.category_id
    LEFT JOIN categories pc ON pc.id = c.parent_id
    LEFT JOIN inventory inv ON inv.product_id = p.id
    WHERE p.is_active = 1
";
$params = [];

if ($brandProfile) {
    $fromWhere .= " AND EXISTS (
        SELECT 1 FROM brand_profile_aliases bpa
        WHERE bpa.brand_profile_id = ?
          AND LOWER(CONVERT(TRIM(p.brand) USING utf8mb4)) COLLATE utf8mb4_unicode_ci
              = LOWER(CONVERT(TRIM(bpa.alias_value) USING utf8mb4)) COLLATE utf8mb4_unicode_ci
    ) ";
    $params[] = (int)$brandProfile['id'];
}
if ($categoryIds) {
    $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
    $fromWhere .= " AND p.category_id IN ($placeholders) ";
    foreach ($categoryIds as $cid) {
        $params[] = $cid;
    }
}
if ($searchQuery !== '') {
    // جستجو در نام محصول، کد، برند، دسته و دسته مادر؛ با یکسان‌سازی ی/ي و ک/ك
    $fromWhere .= " AND (
        REPLACE(REPLACE(p.name, 'ي', 'ی'), 'ك', 'ک') LIKE ?
        OR p.code LIKE ?
        OR REPLACE(REPLACE(COALESCE(p.brand, ''), 'ي', 'ی'), 'ك', 'ک') LIKE ?
        OR REPLACE(REPLACE(c.name, 'ي', 'ی'), 'ك', 'ک') LIKE ?
        OR REPLACE(REPLACE(COALESCE(pc.name, ''), 'ي', 'ی'), 'ك', 'ک') LIKE ?
    ) ";
    $like = '%' . strtr($searchQuery, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک']) . '%';
    for ($i = 0; $i < 5; $i++) {
        $params[] = $like;
    }
}
if ($inStockOnly) {
    $fromWhere .= " AND GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) >= GREATEST(COALESCE(p.base_moq, 1), 1) ";
}


$baseWhere = $fromWhere;
$baseParams = $params;

$colorExpression = "(
    COALESCE(
        NULLIF(
            CONVERT(TRIM(p.color) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
            _utf8mb4'' COLLATE utf8mb4_unicode_ci
        ),
        NULLIF(
            CONVERT(TRIM((
                SELECT ps.spec_value
                FROM product_specs ps
                WHERE ps.product_id = p.id
                  AND LOWER(CONVERT(TRIM(ps.spec_key) USING utf8mb4)) COLLATE utf8mb4_unicode_ci
                      IN (
                          _utf8mb4'رنگ' COLLATE utf8mb4_unicode_ci,
                          _utf8mb4'رنگ‌بندی' COLLATE utf8mb4_unicode_ci,
                          _utf8mb4'رنگ بندی' COLLATE utf8mb4_unicode_ci,
                          _utf8mb4'color' COLLATE utf8mb4_unicode_ci
                      )
                ORDER BY ps.sort_order ASC, ps.id ASC
                LIMIT 1
            )) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
            _utf8mb4'' COLLATE utf8mb4_unicode_ci
        )
    ) COLLATE utf8mb4_unicode_ci
)";

$brandProfileByAlias = [];
try {
    $brandAliasRows = db()->query("
        SELECT bp.id, bp.name_fa, bp.name_en, bpa.alias_value
        FROM brand_profiles bp
        INNER JOIN brand_profile_aliases bpa ON bpa.brand_profile_id = bp.id
        WHERE bp.is_active = 1
        ORDER BY bp.sort_order ASC, bp.id ASC, bpa.id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($brandAliasRows as $aliasRow) {
        $aliasKey = $normalizeFacetValue($aliasRow['alias_value'] ?? '');
        if ($aliasKey !== '' && !isset($brandProfileByAlias[$aliasKey])) {
            $brandProfileByAlias[$aliasKey] = [
                'id' => (int)$aliasRow['id'],
                'name' => trim((string)$aliasRow['name_fa']) ?: trim((string)$aliasRow['name_en']),
            ];
        }
    }
} catch (Throwable $e) {
    error_log('Products brand facet lookup: ' . $e->getMessage());
}

$brandBaseStmt = db()->prepare("
    SELECT LOWER(TRIM(p.brand)) AS brand_key,
           MIN(TRIM(p.brand)) AS brand_value,
           COUNT(DISTINCT p.id) AS product_count
    " . $baseWhere . "
      AND p.brand IS NOT NULL AND CHAR_LENGTH(TRIM(p.brand)) > 0
    GROUP BY LOWER(TRIM(p.brand))
    ORDER BY brand_value ASC
");
$brandBaseStmt->execute($baseParams);
$brandBaseRows = $brandBaseStmt->fetchAll(PDO::FETCH_ASSOC);

$brandOptions = [];
$brandTokenMeta = [];
$brandTokenByRawKey = [];
foreach ($brandBaseRows as $brandRow) {
    $rawKey = $normalizeFacetValue($brandRow['brand_key'] ?? $brandRow['brand_value'] ?? '');
    $rawLabel = trim((string)($brandRow['brand_value'] ?? ''));
    if ($rawKey === '' || $rawLabel === '') continue;

    $profileMatch = $brandProfileByAlias[$rawKey] ?? null;
    $token = $profileMatch
        ? 'bp:' . (int)$profileMatch['id']
        : 'raw:' . bin2hex($rawKey);
    $label = $profileMatch ? $profileMatch['name'] : $rawLabel;

    if (!isset($brandOptions[$token])) {
        $brandOptions[$token] = ['value' => $token, 'label' => $label, 'count' => 0];
        $brandTokenMeta[$token] = $profileMatch
            ? ['type' => 'profile', 'id' => (int)$profileMatch['id']]
            : ['type' => 'raw', 'key' => $rawKey];
    }
    $brandOptions[$token]['count'] += (int)$brandRow['product_count'];
    $brandTokenByRawKey[$rawKey] = $token;
}

$colorBaseStmt = db()->prepare("
    SELECT LOWER(TRIM($colorExpression)) AS color_key,
           MIN(
               CAST(TRIM($colorExpression) AS CHAR CHARACTER SET utf8mb4)
               COLLATE utf8mb4_unicode_ci
           ) AS color_value,
           COUNT(DISTINCT p.id) AS product_count
    " . $baseWhere . "
      AND $colorExpression IS NOT NULL
      AND TRIM(CAST($colorExpression AS CHAR CHARACTER SET utf8mb4)) COLLATE utf8mb4_unicode_ci
          <> _utf8mb4'' COLLATE utf8mb4_unicode_ci
    GROUP BY LOWER(TRIM($colorExpression))
    ORDER BY color_value ASC
");
$colorBaseStmt->execute($baseParams);
$colorBaseRows = $colorBaseStmt->fetchAll(PDO::FETCH_ASSOC);
$colorOptions = [];
$colorKeyToValue = [];
foreach ($colorBaseRows as $colorRow) {
    $colorKey = $normalizeFacetValue($colorRow['color_key'] ?? $colorRow['color_value'] ?? '');
    $colorValue = trim((string)($colorRow['color_value'] ?? ''));
    if ($colorKey === '' || $colorValue === '') continue;
    $colorOptions[$colorKey] = [
        'value' => $colorValue,
        'label' => $colorValue,
        'count' => (int)$colorRow['product_count'],
    ];
    $colorKeyToValue[$colorKey] = $colorValue;
}

$selectedBrandTokens = array_values(array_intersect($requestedBrandTokens, array_keys($brandOptions)));
if ($brandProfile) $selectedBrandTokens = [];
$selectedColors = [];
foreach ($requestedColorValues as $requestedColor) {
    $colorKey = $normalizeFacetValue($requestedColor);
    if (isset($colorKeyToValue[$colorKey])) $selectedColors[$colorKey] = $colorKey;
}
$selectedColors = array_values($selectedColors);

$appendBrandFacet = static function (string $where, array $queryParams, array $tokens) use ($brandTokenMeta): array {
    if (!$tokens) return [$where, $queryParams];
    $orParts = [];
    foreach ($tokens as $token) {
        $meta = $brandTokenMeta[$token] ?? null;
        if (!$meta) continue;
        if ($meta['type'] === 'profile') {
            $orParts[] = "EXISTS (
                SELECT 1 FROM brand_profile_aliases bpa_filter
                WHERE bpa_filter.brand_profile_id = ?
                  AND LOWER(CONVERT(TRIM(p.brand) USING utf8mb4)) COLLATE utf8mb4_unicode_ci
                      = LOWER(CONVERT(TRIM(bpa_filter.alias_value) USING utf8mb4)) COLLATE utf8mb4_unicode_ci
            )";
            $queryParams[] = (int)$meta['id'];
        } elseif ($meta['type'] === 'raw') {
            $orParts[] = "LOWER(CONVERT(TRIM(p.brand) USING utf8mb4)) COLLATE utf8mb4_unicode_ci
                         = CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci";
            $queryParams[] = (string)$meta['key'];
        }
    }
    if ($orParts) $where .= ' AND (' . implode(' OR ', $orParts) . ') ';
    return [$where, $queryParams];
};
$appendColorFacet = static function (string $where, array $queryParams, array $colors) use ($colorExpression): array {
    if (!$colors) return [$where, $queryParams];
    $placeholders = implode(',', array_fill(
        0,
        count($colors),
        'CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci'
    ));
    $where .= " AND LOWER(TRIM($colorExpression)) COLLATE utf8mb4_unicode_ci IN ($placeholders) ";
    foreach ($colors as $color) $queryParams[] = $color;
    return [$where, $queryParams];
};

/* تعداد برندها با رنگ‌های انتخابی و تعداد رنگ‌ها با برندهای انتخابی تطبیق می‌یابد. */
[$brandCountWhere, $brandCountParams] = $appendColorFacet($baseWhere, $baseParams, $selectedColors);
$brandCountStmt = db()->prepare("
    SELECT LOWER(TRIM(p.brand)) AS brand_key, COUNT(DISTINCT p.id) AS product_count
    " . $brandCountWhere . "
      AND p.brand IS NOT NULL AND CHAR_LENGTH(TRIM(p.brand)) > 0
    GROUP BY LOWER(TRIM(p.brand))
");
$brandCountStmt->execute($brandCountParams);
$brandCountsByToken = [];
foreach ($brandCountStmt->fetchAll(PDO::FETCH_ASSOC) as $brandCountRow) {
    $rawKey = $normalizeFacetValue($brandCountRow['brand_key'] ?? '');
    $token = $brandTokenByRawKey[$rawKey] ?? null;
    if ($token !== null) $brandCountsByToken[$token] = ($brandCountsByToken[$token] ?? 0) + (int)$brandCountRow['product_count'];
}
foreach ($brandOptions as $token => &$brandOption) {
    $brandOption['count'] = (int)($brandCountsByToken[$token] ?? 0);
}
unset($brandOption);

[$colorCountWhere, $colorCountParams] = $appendBrandFacet($baseWhere, $baseParams, $selectedBrandTokens);
$colorCountStmt = db()->prepare("
    SELECT LOWER(TRIM($colorExpression)) AS color_key, COUNT(DISTINCT p.id) AS product_count
    " . $colorCountWhere . "
      AND $colorExpression IS NOT NULL
      AND TRIM(CAST($colorExpression AS CHAR CHARACTER SET utf8mb4)) COLLATE utf8mb4_unicode_ci
          <> _utf8mb4'' COLLATE utf8mb4_unicode_ci
    GROUP BY LOWER(TRIM($colorExpression))
");
$colorCountStmt->execute($colorCountParams);
$colorCountsByKey = [];
foreach ($colorCountStmt->fetchAll(PDO::FETCH_ASSOC) as $colorCountRow) {
    $colorKey = $normalizeFacetValue($colorCountRow['color_key'] ?? '');
    $colorCountsByKey[$colorKey] = (int)$colorCountRow['product_count'];
}
foreach ($colorOptions as $colorKey => &$colorOption) {
    $colorOption['count'] = (int)($colorCountsByKey[$colorKey] ?? 0);
}
unset($colorOption);

/* اعمال فیلترهای انتخاب‌شده به کوئری اصلی محصولات و شمارش نتایج. */
$fromWhere = $baseWhere;
$params = $baseParams;
[$fromWhere, $params] = $appendBrandFacet($fromWhere, $params, $selectedBrandTokens);
[$fromWhere, $params] = $appendColorFacet($fromWhere, $params, $selectedColors);

$countStmt = db()->prepare("SELECT COUNT(*) " . $fromWhere);
$countStmt->execute($params);
$totalResults = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalResults / $perPage));
$pageNumber = min($pageNumber, $totalPages);
$offset = ($pageNumber - 1) * $perPage;

/* گروه قیمت‌گذاری پیش از مرتب‌سازی لازم است تا ترتیب قیمت با قیمت قابل‌نمایش کاربر یکی باشد. */
$userGroup = current_user_group();
$userGroupData = PricingService::getGroup(db(), $userGroup);
$userGroupName = $userGroupData['name'] ?? 'عادی';

/* وضعیت ورود و سطح گروه قیمت‌گذاری */
$isCustomer = is_customer_logged_in();
$groupCode = strtolower(trim((string)($userGroupData['code'] ?? '')));

$productSelect = "
    SELECT p.id, p.code, p.name, p.generated_name, p.brand, p.slug, p.base_moq, p.base_price AS price,
        (SELECT spec_value FROM product_specs WHERE product_id = p.id AND LOWER(CONVERT(TRIM(spec_key) USING utf8mb4)) COLLATE utf8mb4_unicode_ci = _utf8mb4'واحد سفارش' COLLATE utf8mb4_unicode_ci LIMIT 1) AS unit_code,
        GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS qty_available,
        c.name AS cat_name,
        (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_main DESC, pi.sort_order ASC LIMIT 1) AS img
    " . $fromWhere;

if (in_array($sort, $priceSorts, true)) {
    /*
     * مرتب‌سازی قیمت بر اساس قیمت نهایی قابل نمایش برای همین کاربر:
     * تخفیف سطح مشتری یا تخفیف پلکانی در MOQ محصول لحاظ می‌شود.
     * قیمت‌های نامشخص در انتهای فهرست قرار می‌گیرند.
     * قیمت پایه و تخفیف‌ها به‌صورت گروهی خوانده می‌شوند تا برای هر محصول
     * کوئری جداگانه اجرا نشود.
     */
    $priceStmt = db()->prepare($productSelect);
    $priceStmt->execute($params);
    $allProducts = $priceStmt->fetchAll(PDO::FETCH_ASSOC);

    if ($allProducts) {
        $productIds = array_values(array_unique(array_map(
            static fn($product) => (int)$product['id'],
            $allProducts
        )));
        $idPlaceholders = implode(',', array_fill(0, count($productIds), '?'));

        $legacyStmt = db()->prepare("
            SELECT product_id, customer_group, price
            FROM product_prices
            WHERE product_id IN ($idPlaceholders)
              AND min_qty = 1
              AND price > 0
            ORDER BY id DESC
        ");
        $legacyStmt->execute($productIds);

        $legacyWholesalePrices = [];
        $legacyFallbackPrices = [];
        foreach ($legacyStmt->fetchAll(PDO::FETCH_ASSOC) as $legacyRow) {
            $legacyProductId = (int)$legacyRow['product_id'];
            $legacyFallbackPrices[$legacyProductId] ??= (int)$legacyRow['price'];
            if ((string)$legacyRow['customer_group'] === 'wholesale') {
                $legacyWholesalePrices[$legacyProductId] ??= (int)$legacyRow['price'];
            }
        }

        $tierStmt = db()->prepare("
            SELECT product_id, min_qty, discount_percent
            FROM product_tier_discounts
            WHERE product_id IN ($idPlaceholders)
              AND is_active = 1
            ORDER BY product_id ASC, min_qty ASC
        ");
        $tierStmt->execute($productIds);

        $tiersByProduct = [];
        foreach ($tierStmt->fetchAll(PDO::FETCH_ASSOC) as $tierRow) {
            $tiersByProduct[(int)$tierRow['product_id']][] = [
                'min_qty' => (int)$tierRow['min_qty'],
                'discount_percent' => max(0.0, min(99.99, (float)$tierRow['discount_percent'])),
            ];
        }

        $groupCode = (string)($userGroupData['code'] ?? '');
        $groupDiscountPercent = max(
            0.0,
            min(99.99, (float)($userGroupData['discount_percent'] ?? 0))
        );
        $hasActiveGroupDiscount = $userGroupData !== null
            && in_array($groupCode, ['bronze', 'silver', 'gold'], true)
            && $groupDiscountPercent > 0;

        foreach ($allProducts as &$product) {
            $productId = (int)$product['id'];
            $basePrice = (int)($product['price'] ?? 0);

            if ($basePrice <= 0) {
                $basePrice = $legacyWholesalePrices[$productId]
                    ?? $legacyFallbackPrices[$productId]
                    ?? 0;
            }

            $unitPrice = $basePrice;
            $discountPercent = 0.0;

            if ($basePrice > 0) {
                if ($hasActiveGroupDiscount) {
                    $discountPercent = $groupDiscountPercent;
                } else {
                    $productMoq = max(1, (int)($product['base_moq'] ?? 1));
                    foreach ($tiersByProduct[$productId] ?? [] as $tier) {
                        if ($tier['min_qty'] > 0 && $tier['min_qty'] <= $productMoq) {
                            $discountPercent = $tier['discount_percent'];
                        }
                    }
                }

                if ($discountPercent > 0) {
                    $rawPrice = max(1, (int)round($basePrice * (1 - $discountPercent / 100)));
                    $unitPrice = min($basePrice, PricingService::roundPrice($rawPrice));
                }
            }

            $product['_sort_unit_price'] = $unitPrice;
        }
        unset($product);

        usort($allProducts, static function (array $a, array $b) use ($sort): int {
            $priceA = (int)($a['_sort_unit_price'] ?? 0);
            $priceB = (int)($b['_sort_unit_price'] ?? 0);

            if ($priceA <= 0 && $priceB > 0) return 1;
            if ($priceB <= 0 && $priceA > 0) return -1;

            if ($priceA !== $priceB) {
                return $sort === 'price_desc'
                    ? ($priceB <=> $priceA)
                    : ($priceA <=> $priceB);
            }

            $codeCompare = strnatcasecmp((string)$a['code'], (string)$b['code']);
            return $codeCompare !== 0 ? $codeCompare : ((int)$b['id'] <=> (int)$a['id']);
        });

        $products = array_slice($allProducts, $offset, $perPage);
        foreach ($products as &$product) {
            unset($product['_sort_unit_price']);
        }
        unset($product);
    } else {
        $products = [];
    }
} else {
    $sql = $productSelect . "
        ORDER BY " . $sortOrders[$sort] . "
        LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$catalogBasePath = $brandProfile
    ? '/brands/' . rawurlencode((string)$brandProfile['slug'])
    : '/products';
$paginationParams = [];
if ($activeCat) {
    $paginationParams['cat'] = $activeCat['slug'];
}
if ($searchQuery !== '') {
    $paginationParams['q'] = $searchQuery;
}
if ($sort !== 'newest') {
    $paginationParams['sort'] = $sort;
}
if ($inStockOnly) {
    $paginationParams['in_stock'] = '1';
}
if ($selectedBrandTokens) {
    $paginationParams['brand'] = $selectedBrandTokens;
}
if ($selectedColors) {
    $paginationParams['color'] = array_map(static fn($key) => $colorKeyToValue[$key], $selectedColors);
}

$activeFacetChips = [];
foreach ($selectedBrandTokens as $token) {
    if (!isset($brandOptions[$token])) continue;
    $removeParams = $paginationParams;
    $remainingBrands = array_values(array_diff($selectedBrandTokens, [$token]));
    if ($remainingBrands) $removeParams['brand'] = $remainingBrands;
    else unset($removeParams['brand']);
    unset($removeParams['page']);
    $activeFacetChips[] = [
        'label' => $brandOptions[$token]['label'],
        'url' => $catalogBasePath . ($removeParams ? '?' . http_build_query($removeParams) : ''),
    ];
}
foreach ($selectedColors as $colorKey) {
    if (!isset($colorOptions[$colorKey])) continue;
    $removeParams = $paginationParams;
    $remainingColors = array_values(array_diff($selectedColors, [$colorKey]));
    if ($remainingColors) {
        $removeParams['color'] = array_map(static fn($key) => $colorKeyToValue[$key], $remainingColors);
    } else unset($removeParams['color']);
    unset($removeParams['page']);
    $activeFacetChips[] = [
        'label' => $colorOptions[$colorKey]['label'],
        'url' => $catalogBasePath . ($removeParams ? '?' . http_build_query($removeParams) : ''),
    ];
}
$clearFacetParams = $paginationParams;
unset($clearFacetParams['brand'], $clearFacetParams['color'], $clearFacetParams['page']);
$clearFacetUrl = $catalogBasePath . ($clearFacetParams ? '?' . http_build_query($clearFacetParams) : '');

/* ============================================================
 * عنوان صفحه
 * ============================================================ */
$pageTitle = ($activeCat ? $activeCat['name'] . ' — ' : '') . 'کاتالوگ محصولات | رابطی';
$pageDescription = 'خرید عمده جوراب مردانه، زنانه، بچگانه و اسپرت رابطی با تضمین کیفیت و اصالت کالا.';
$canonicalParams = [];
if ($activeCat) {
    $canonicalParams['cat'] = $activeCat['slug'];
}
if ($pageNumber > 1) {
    $canonicalParams['page'] = $pageNumber;
}
$pageCanonical = 'https://joorabrabeti.ir' . $catalogBasePath . ($canonicalParams ? '?' . http_build_query($canonicalParams) : '');
$pageRobots = ($searchQuery !== '' || $inStockOnly || $sort !== 'newest' || $selectedBrandTokens || $selectedColors)
    ? 'noindex,follow'
    : 'index,follow,max-image-preview:large';
if ($brandProfile) {
    $pageTitle = trim((string)$brandProfile['meta_title']) ?: ('خرید عمده جوراب ' . $brandProfile['name_fa'] . ' (' . $brandProfile['name_en'] . ') | رابطی');
    $pageDescription = trim((string)$brandProfile['meta_description']) ?: trim((string)$brandProfile['intro_text']);
    $pageCanonical = 'https://joorabrabeti.ir' . $catalogBasePath . ($activeCat ? '?cat=' . rawurlencode($activeCat['slug']) : '');
    if ($pageNumber > 1) $pageCanonical .= ($activeCat ? '&' : '?') . 'page=' . $pageNumber;
    $pageOgImage = $brandProfile['og_image'] ?: ($brandProfile['hero_image'] ?: null);
    $ogType = 'website';
}

$brandRootCategory = null;
$brandSubcategories = [];
if ($brandProfile) {
    $stmt = db()->prepare("SELECT id, name, slug FROM categories WHERE parent_id IS NULL AND name = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([(string)$brandProfile['root_category_name']]);
    $brandRootCategory = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($brandRootCategory) {
        $stmt = db()->prepare("SELECT id, name, slug, image_path, (SELECT COUNT(*) FROM products p WHERE p.category_id = categories.id AND p.is_active = 1) AS product_count FROM categories WHERE parent_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC");
        $stmt->execute([(int)$brandRootCategory['id']]);
        $brandSubcategories = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

ob_start();
?>

<!-- ═══ سربرگ ═══ -->
<section class="page-head">
    <h1 class="section-title"><?= $brandProfile ? $h($brandProfile['intro_heading']) : ($activeCat ? $h($activeCat['name']) : 'همه محصولات') ?></h1>
    <p class="section-sub"><?= $brandProfile ? $h($brandProfile['tagline']) : ($numFa($totalResults) . ' محصول بدون واسطه - مستقیم از درب کارخانه') ?></p>
</section>

<?php if ($brandProfile): ?>
    <section class="brand-landing" aria-labelledby="brand-intro-title">
        <style>
            .brand-landing {
                margin: 0 0 24px;
                padding: clamp(16px, 3vw, 30px);
                border: 1px solid rgba(168, 138, 69, .22);
                border-radius: 18px;
                background: linear-gradient(135deg, #fff 0%, #fffdf9 100%);
            }

            .brand-landing-hero {
                display: grid;
                grid-template-columns: minmax(0, 1.15fr) minmax(220px, .85fr);
                gap: 24px;
                align-items: center
            }

            .brand-landing-copy {
                min-width: 0
            }

            .brand-landing-kicker {
                display: inline-block;
                color: #9a6a43;
                font-size: .75rem;
                font-weight: 700;
                letter-spacing: .04em;
                margin-bottom: 8px
            }

            .brand-landing h2 {
                font-size: clamp(1.15rem, 2.4vw, 1.65rem);
                line-height: 1.7;
                margin: 0 0 9px;
                color: #4a2c1a
            }

            .brand-landing p {
                font-size: .9rem;
                line-height: 2.1;
                color: #7d6446;
                margin: 0;
                white-space: pre-line
            }

            .brand-landing-image {
                display: block;
                width: 142px;
                height: 177px;
                max-width: 100%;
                margin-inline: auto;
                aspect-ratio: 142/177;
                object-fit: contain;
                border-radius: 13px;
                background: #f2f0eb
            }

            .brand-landing-story {
                border-top: 1px solid rgba(168, 138, 69, .22);
                margin-top: 22px;
                padding-top: 18px
            }

            .brand-landing-story h3 {
                font-size: 1rem;
                margin: 0 0 8px;
                color: #4a2c1a
            }

            .brand-landing-cats {
                display: flex;
                gap: 8px;
                overflow-x: auto;
                padding: 16px 0 2px;
                scrollbar-width: thin
            }

            .brand-landing-cats a {
                flex: 0 0 auto;
                padding: 8px 13px;
                border: 1px solid #e6e5df;
                border-radius: 999px;
                background: #fff;
                color: #6b4a2f;
                text-decoration: none;
                font-size: .78rem;
                white-space: nowrap
            }

            .brand-landing-cats a.is-active {
                background: #f5ead1;
                border-color: #e4d4bd
            }

            @media(max-width:680px) {
                .brand-landing-hero {
                    grid-template-columns: 1fr
                }

                .brand-landing-image {
                    order: -1;
                    width: 142px;
                    height: 177px;
                    aspect-ratio: 142/177
                }
            }
        </style>
        <div class="brand-landing-hero">
            <div class="brand-landing-copy">
                <span class="brand-landing-kicker"><?= $h($brandProfile['name_en']) ?> · <?= $h($brandProfile['name_fa']) ?></span>
                <h2 id="brand-intro-title"><?= $h($brandProfile['intro_heading']) ?></h2>
                <p><?= $h($brandProfile['intro_text']) ?></p>
            </div>
            <?php if (!empty($brandProfile['hero_image'])): ?>
                <img class="brand-landing-image" src="<?= $h($brandProfile['hero_image']) ?>" alt="مجموعه محصولات برند <?= $h($brandProfile['name_fa']) ?>" fetchpriority="high">
            <?php endif; ?>
        </div>
        <?php if (trim((string)$brandProfile['story_text']) !== ''): ?>
            <div class="brand-landing-story">
                <?php if (trim((string)$brandProfile['story_heading']) !== ''): ?><h3><?= $h($brandProfile['story_heading']) ?></h3><?php endif; ?>
                <p><?= $h($brandProfile['story_text']) ?></p>
            </div>
        <?php endif; ?>
        <?php if ($brandSubcategories): ?>
            <nav class="brand-landing-cats" aria-label="دسته‌بندی‌های <?= $h($brandProfile['name_fa']) ?>">
                <a class="<?= !$activeCat ? 'is-active' : '' ?>" href="/brands/<?= $h($brandProfile['slug']) ?>">همه محصولات <?= $h($brandProfile['name_fa']) ?></a>
                <?php foreach ($brandSubcategories as $brandSub): ?>
                    <a class="<?= ($activeCat['slug'] ?? '') === $brandSub['slug'] ? 'is-active' : '' ?>" href="/brands/<?= $h($brandProfile['slug']) ?>?cat=<?= $h($brandSub['slug']) ?>"><?= $h($brandSub['name']) ?> <small>(<?= $numFa((int)$brandSub['product_count']) ?>)</small></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </section>
    <script type="application/ld+json">
        <?= json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $pageTitle,
            'description' => $pageDescription,
            'url' => $pageCanonical,
            'about' => ['@type' => 'Brand', 'name' => $brandProfile['name_en'], 'alternateName' => $brandProfile['name_fa']],
            'isPartOf' => ['@type' => 'WebSite', 'name' => 'رابطی', 'url' => 'https://joorabrabeti.ir/']
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
    </script>
<?php endif; ?>

<!-- ═══ Breadcrumb ═══ -->
<nav class="breadcrumb" aria-label="مسیر صفحه">
    <a href="/">خانه</a> ›
    <?php if ($brandProfile): ?>
        <a href="/brands/<?= $h($brandProfile['slug']) ?>"><?= $h($brandProfile['name_fa']) ?> (<?= $h($brandProfile['name_en']) ?>)</a>
    <?php else: ?>
        <a href="/products">محصولات</a>
    <?php endif; ?>
    <?php foreach ($activeCatPath as $pathItem): ?>
        ›
        <?php if ($pathItem['slug'] === ($activeCat['slug'] ?? '')): ?>
            <span aria-current="page"><?= $h($pathItem['name']) ?></span>
        <?php else: ?>
            <a href="<?= $brandProfile ? '/brands/' . $h($brandProfile['slug']) . '?cat=' . $h($pathItem['slug']) : '/products?cat=' . $h($pathItem['slug']) ?>" data-scroll-preserve><?= $h($pathItem['name']) ?></a>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>

<!-- ═══ زیرمجموعه‌ها ═══ -->
<?php if ($isParent): ?>
    <?php
    $stmt = db()->prepare("
        SELECT c.id, c.name, c.slug, c.image_path,
            (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_active = 1) AS product_count
        FROM categories c
        WHERE c.parent_id = ? AND c.is_active = 1
        ORDER BY c.sort_order ASC, c.id ASC
    ");
    $stmt->execute([(int)$activeCat['id']]);
    $subCats = $stmt->fetchAll();
    ?>
    <?php if ($subCats): ?>
        <div class="prod-subcats-row" style="display:flex;gap:10px;overflow-x:auto;padding:4px 2px 16px;margin:0 0 18px;scrollbar-width:thin;">
            <?php foreach ($subCats as $sub): ?>
                <a href="/products?cat=<?= $h($sub['slug']) ?>" data-scroll-preserve class="prod-subcat-chip" style="flex:0 0 auto;display:inline-flex;align-items:center;gap:8px;padding:8px 16px;background:#fff;border:1px solid rgba(168,138,69,.24);border-radius:999px;color:var(--teal-800, #4a2c1a);text-decoration:none;font-size:.82rem;font-weight:600;white-space:nowrap;transition:all .25s ease;">
                    <?php if (!empty($sub['image_path'])): ?>
                        <img src="<?= $h($sub['image_path']) ?>" alt="" style="width:26px;height:26px;border-radius:50%;object-fit:cover;flex-shrink:0;">
                    <?php endif; ?>
                    <span><?= $h($sub['name']) ?></span>
                    <span style="background:rgba(201,169,97,.16);color:var(--teal-700, #6b4a2f);padding:1px 8px;border-radius:999px;font-size:.7rem;"><?= $numFa((int)$sub['product_count']) ?> محصول</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- ═══ سرچ پریمیوم ═══ -->
<!-- search-premium.css از وسط body به <head> منتقل شد (از طریق $pageCss قبل از require main.php) -->
<?php
/* رفع N+1: یک کوئری برای شمارش همه چیپ‌ها */
$chipCats = db()->query("
    SELECT c.id, c.name, c.slug,
        (SELECT COUNT(*) FROM products p
            INNER JOIN categories cc ON cc.id = p.category_id
            WHERE p.is_active = 1 AND (cc.id = c.id OR cc.parent_id = c.id)
        ) AS product_count
    FROM categories c
    WHERE c.is_active = 1 AND c.parent_id IS NULL
    ORDER BY c.sort_order ASC, c.id ASC
")->fetchAll();
?>
<div class="rp-search-wrap">
    <?php if ($chipCats && !$brandProfile): ?>
        <div class="rp-search-cats">
            <?php
            $allChipParams = [];
            if ($searchQuery !== '') $allChipParams['q'] = $searchQuery;
            if ($sort !== 'newest') $allChipParams['sort'] = $sort;
            if ($inStockOnly) $allChipParams['in_stock'] = '1';
            if ($selectedBrandTokens) $allChipParams['brand'] = $selectedBrandTokens;
            if ($selectedColors) $allChipParams['color'] = array_map(static fn($key) => $colorKeyToValue[$key], $selectedColors);
            $allChipUrl = $catalogBasePath . ($allChipParams ? '?' . http_build_query($allChipParams) : '');
            ?>
            <a href="<?= $h($allChipUrl) ?>" data-scroll-preserve class="rp-chip <?= !$activeCat ? 'is-active' : '' ?>">همه</a>
            <?php foreach ($chipCats as $chip): ?>
                <?php
                $isActive = $activeCat && (int)$activeCat['id'] === (int)$chip['id'];
                $chipParams = ['cat' => $chip['slug']];
                if ($searchQuery !== '') $chipParams['q'] = $searchQuery;
                if ($sort !== 'newest') $chipParams['sort'] = $sort;
                if ($inStockOnly) $chipParams['in_stock'] = '1';
                if ($selectedBrandTokens) $chipParams['brand'] = $selectedBrandTokens;
                if ($selectedColors) $chipParams['color'] = array_map(static fn($key) => $colorKeyToValue[$key], $selectedColors);
                $chipUrl = $catalogBasePath . '?' . http_build_query($chipParams);
                ?>
                <a href="<?= $h($chipUrl) ?>" data-scroll-preserve class="rp-chip <?= $isActive ? 'is-active' : '' ?>" <?= $isActive ? 'aria-current="page"' : '' ?>><?= $h($chip['name']) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form method="get" action="<?= $h($catalogBasePath) ?>" class="rp-search" id="rpSearchForm" role="search">
        <?php if ($activeCat): ?>
            <input type="hidden" name="cat" value="<?= $h($activeCat['slug']) ?>">
        <?php endif; ?>
        <?php if ($sort !== 'newest'): ?>
            <input type="hidden" name="sort" value="<?= $h($sort) ?>">
        <?php endif; ?>
        <?php if ($inStockOnly): ?>
            <input type="hidden" name="in_stock" value="1">
        <?php endif; ?>
        <?php foreach ($selectedBrandTokens as $selectedBrandToken): ?>
            <input type="hidden" name="brand[]" value="<?= $h($selectedBrandToken) ?>">
        <?php endforeach; ?>
        <?php foreach ($selectedColors as $selectedColorKey): ?>
            <input type="hidden" name="color[]" value="<?= $h($colorKeyToValue[$selectedColorKey]) ?>">
        <?php endforeach; ?>
        <div class="rp-search-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="7" />
                <path d="M21 21l-4.35-4.35" />
            </svg>
        </div>
        <input type="text" name="q" class="rp-search-input" placeholder="دنبال چی می‌گردی؟ مثلاً مچی مردانه..." value="<?= $h($searchQuery) ?>" autocomplete="off" id="rpSearchInput" aria-label="جستجوی محصول">
        <button type="button" class="rp-search-clear <?= $searchQuery !== '' ? 'is-visible' : '' ?>" id="rpSearchClear" aria-label="پاک کردن جستجو">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 6L6 18M6 6l12 12" />
            </svg>
        </button>
        <button type="submit" class="rp-search-submit">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="7" />
                <path d="M21 21l-4.35-4.35" />
            </svg>
            <span>جستجو</span>
        </button>
    </form>

</div>

<style id="catalog-smart-filters-css">
    .catalog-toolbar {
        position: relative;
        z-index: 20;
        margin: 12px 0 10px;
        padding: 12px 14px;
        background: #fffdf9;
        border: 1px solid rgba(168, 138, 69, .20);
        border-radius: 14px;
        box-sizing: border-box;
    }

    .catalog-toolbar-controls {
        display: flex;
        align-items: center;
        gap: 9px;
        flex-wrap: wrap;
        min-width: 0;
    }

    .catalog-sort-label {
        font-size: .82rem;
        font-weight: 700;
        color: #70513a;
    }

    #catalogSort {
        box-sizing: border-box;
        min-width: 170px;
        max-width: 100%;
        padding: 9px 12px;
        border: 1px solid #e6ddcf;
        border-radius: 10px;
        background: #fff;
        color: #4a2c1a;
        font: inherit;
        font-size: .82rem;
    }

    .catalog-stock-filter {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        min-width: 0;
        box-sizing: border-box;
        padding: 8px 11px;
        border: 1px solid #eee4d6;
        border-radius: 10px;
        background: #fffaf2;
        color: #70513a;
        font-size: .78rem;
        line-height: 1.6;
        cursor: pointer;
    }

    .catalog-stock-filter input {
        accent-color: #9b7048;
        flex: 0 0 auto;
        margin: 0;
    }

    .catalog-facet {
        position: relative;
        min-width: 135px;
    }

    .catalog-facet>summary {
        box-sizing: border-box;
        list-style: none;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        min-width: 0;
        min-height: 40px;
        padding: 8px 11px;
        border: 1px solid #e6ddcf;
        border-radius: 10px;
        background: #fff;
        color: #5a3d2b;
        font-size: .82rem;
        font-weight: 700;
        line-height: 1.5;
        cursor: pointer;
        user-select: none;
        white-space: nowrap;
    }

    .catalog-facet>summary::-webkit-details-marker {
        display: none;
    }

    .catalog-facet>summary:after {
        content: '⌄';
        flex: 0 0 auto;
        font-size: 1rem;
        color: #a27c4b;
        line-height: 1;
    }

    .catalog-facet[open]>summary {
        border-color: #c9a961;
        background: #fffaf0;
    }

    .catalog-facet-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        min-width: 20px;
        height: 20px;
        padding: 0 5px;
        border-radius: 99px;
        background: #f4ead8;
        color: #805b37;
        font-size: .7rem;
    }

    .catalog-facet-panel {
        position: absolute;
        z-index: 60;
        top: calc(100% + 7px);
        right: 0;
        box-sizing: border-box;
        width: min(310px, calc(100vw - 36px));
        max-height: min(52vh, 320px);
        overflow-x: hidden;
        overflow-y: auto;
        overscroll-behavior: contain;
        -webkit-overflow-scrolling: touch;
        padding: 8px;
        background: #fff;
        border: 1px solid #e8dfd2;
        border-radius: 12px;
        box-shadow: 0 12px 32px rgba(67, 45, 25, .16);
    }

    .catalog-facet-option {
        display: flex;
        align-items: center;
        gap: 8px;
        box-sizing: border-box;
        width: 100%;
        min-width: 0;
        min-height: 38px;
        padding: 7px 6px;
        border-radius: 8px;
        color: #5b4635;
        font-size: .8rem;
        line-height: 1.55;
        cursor: pointer;
    }

    .catalog-facet-option:hover {
        background: #fbf6ed;
    }

    .catalog-facet-option input {
        width: 15px;
        height: 15px;
        accent-color: #9a7046;
        flex: 0 0 15px;
        margin: 0;
    }

    .catalog-facet-option.is-unavailable {
        opacity: .42;
    }

    .catalog-facet-option-label {
        flex: 1 1 auto;
        min-width: 0;
        line-height: 1.6;
        white-space: normal;
        overflow-wrap: anywhere;
        word-break: normal;
    }

    .catalog-facet-option-count {
        flex: 0 0 auto;
        margin-inline-start: auto;
        color: #9a8876;
        font-size: .72rem;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .catalog-color-dot {
        width: 17px;
        height: 17px;
        flex: 0 0 17px;
        border: 1px solid rgba(80, 60, 40, .22);
        border-radius: 50%;
        box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .25);
    }

    .catalog-active-filters {
        display: flex;
        align-items: center;
        gap: 7px;
        flex-wrap: wrap;
        min-width: 0;
        margin: 0 0 16px;
        padding: 0 2px;
        color: #81684f;
        font-size: .75rem;
    }

    .catalog-active-filter {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        max-width: 100%;
        padding: 5px 9px;
        border: 1px solid #e7dac6;
        border-radius: 999px;
        background: #fffaf1;
        color: #755338;
        text-decoration: none;
        white-space: nowrap;
    }

    .catalog-active-filter span {
        font-size: .95rem;
        color: #a16c43;
    }

    .catalog-clear-facets {
        margin-inline-start: 4px;
        color: #9b6845;
        text-decoration: underline;
        text-underline-offset: 3px;
        white-space: nowrap;
    }

    @media(max-width:680px) {
        .catalog-toolbar {
            padding: 10px;
            border-radius: 12px;
        }

        .catalog-toolbar-controls {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: start;
            gap: 8px;
        }

        .catalog-sort-label {
            grid-column: 1/-1;
            min-width: 0;
        }

        #catalogSort {
            grid-column: 1/-1;
            width: 100%;
            min-width: 0;
            min-height: 40px;
        }

        .catalog-stock-filter {
            grid-column: 1/-1;
            width: 100%;
            min-height: 40px;
        }

        .catalog-facet {
            width: 100%;
            min-width: 0;
        }

        .catalog-facet:only-of-type {
            grid-column: 1/-1;
        }

        .catalog-facet>summary {
            width: 100%;
            min-height: 40px;
            padding: 7px 9px;
            font-size: .78rem;
        }

        /* پنل روی محتوا باز می‌شود و ارتفاع ردیف‌های گرید را تغییر نمی‌دهد. */
        .catalog-facet-panel {
            top: calc(100% + 6px);
            width: min(350px, calc(100vw - 32px));
            max-height: min(48vh, 300px);
            margin: 0;
            box-shadow: 0 12px 30px rgba(67, 45, 25, .18);
        }

        /* برند در ستون راست و رنگ در ستون چپ؛ هر دو پنل داخل عرض صفحه می‌مانند. */
        .catalog-facet:first-of-type .catalog-facet-panel {
            right: 0;
            left: auto;
        }

        .catalog-facet:nth-of-type(2) .catalog-facet-panel {
            right: auto;
            left: 0;
        }

        .catalog-facet-option {
            gap: 7px;
            padding: 7px 5px;
            font-size: .78rem;
        }

        .catalog-facet-option-label {
            font-size: .78rem;
        }

        .catalog-facet-option-count {
            font-size: .7rem;
        }

        .catalog-active-filters {
            gap: 6px;
            margin-bottom: 12px;
            font-size: .72rem;
        }
    }
</style>

<form method="get" action="<?= $h($catalogBasePath) ?>" class="catalog-toolbar" id="catalogToolbarForm" aria-label="مرتب‌سازی و فیلتر محصولات">
    <?php if ($activeCat): ?>
        <input type="hidden" name="cat" value="<?= $h($activeCat['slug']) ?>">
    <?php endif; ?>
    <?php if ($searchQuery !== ''): ?>
        <input type="hidden" name="q" value="<?= $h($searchQuery) ?>">
    <?php endif; ?>
    <div class="catalog-toolbar-controls">
        <label class="catalog-sort-label" for="catalogSort">مرتب‌سازی:</label>
        <select id="catalogSort" name="sort">
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>گران‌ترین</option>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>ارزان‌ترین</option>
            <option value="code_desc" <?= $sort === 'code_desc' ? 'selected' : '' ?>>کد محصول: نزولی</option>
            <option value="code_asc" <?= $sort === 'code_asc' ? 'selected' : '' ?>>کد محصول: صعودی</option>
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>جدیدترین</option>
            <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>قدیمی‌ترین</option>
            <option value="stock" <?= $sort === 'stock' ? 'selected' : '' ?>>بیشترین موجودی قابل فروش</option>
        </select>

        <?php if (!$brandProfile && $brandOptions): ?>
            <details class="catalog-facet">
                <summary>برند <span class="catalog-facet-count"><?= $selectedBrandTokens ? $numFa(count($selectedBrandTokens)) : 'همه' ?></span></summary>
                <div class="catalog-facet-panel">
                    <?php foreach ($brandOptions as $brandToken => $brandOption): ?>
                        <?php $brandChecked = in_array($brandToken, $selectedBrandTokens, true); ?>
                        <label class="catalog-facet-option <?= ((int)$brandOption['count'] === 0 && !$brandChecked) ? 'is-unavailable' : '' ?>">
                            <input class="catalog-facet-input" type="checkbox" name="brand[]" value="<?= $h($brandToken) ?>" <?= $brandChecked ? 'checked' : '' ?> <?= ((int)$brandOption['count'] === 0 && !$brandChecked) ? 'disabled' : '' ?>>
                            <span class="catalog-facet-option-label"><?= $h($brandOption['label']) ?></span>
                            <small class="catalog-facet-option-count"><?= $numFa((int)$brandOption['count']) ?></small>
                        </label>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($colorOptions): ?>
            <details class="catalog-facet">
                <summary>رنگ <span class="catalog-facet-count"><?= $selectedColors ? $numFa(count($selectedColors)) : 'همه' ?></span></summary>
                <div class="catalog-facet-panel">
                    <?php
                    $knownColorSwatches = [
                        'مشکی' => '#242424',
                        'سفید' => '#ffffff',
                        'طوسی' => '#929292',
                        'خاکستری' => '#929292',
                        'سرمه‌ای' => '#243654',
                        'سرمه ای' => '#243654',
                        'آبی' => '#3978b9',
                        'قرمز' => '#c94b4b',
                        'صورتی' => '#e9a9bb',
                        'کرم' => '#ddc9a7',
                        'قهوه‌ای' => '#80563d',
                        'قهوه ای' => '#80563d',
                        'سبز' => '#4d805b',
                        'زرد' => '#e5c34f',
                        'بنفش' => '#9270ad',
                    ];
                    foreach ($colorOptions as $colorKey => $colorOption):
                        $colorChecked = in_array($colorKey, $selectedColors, true);
                        $swatch = $knownColorSwatches[$colorOption['label']] ?? '#e8e1d7';
                        if (preg_match('/^\d+\s*رنگ/u', $colorOption['label'])) {
                            $swatch = 'linear-gradient(135deg,#e7a5a5 0 25%,#e9d27b 25% 50%,#8fb7a2 50% 75%,#9e9bc9 75% 100%)';
                        }
                    ?>
                        <label class="catalog-facet-option <?= ((int)$colorOption['count'] === 0 && !$colorChecked) ? 'is-unavailable' : '' ?>">
                            <input class="catalog-facet-input" type="checkbox" name="color[]" value="<?= $h($colorOption['value']) ?>" <?= $colorChecked ? 'checked' : '' ?> <?= ((int)$colorOption['count'] === 0 && !$colorChecked) ? 'disabled' : '' ?>>
                            <span class="catalog-color-dot" style="background:<?= $h($swatch) ?>"></span>
                            <span class="catalog-facet-option-label"><?= $h($colorOption['label']) ?></span>
                            <small class="catalog-facet-option-count"><?= $numFa((int)$colorOption['count']) ?></small>
                        </label>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>

        <label class="catalog-stock-filter">
            <input type="checkbox" name="in_stock" value="1" <?= $inStockOnly ? 'checked' : '' ?>>
            <span>فقط کالاهای قابل سفارش</span>
        </label>
    </div>
</form>

<?php if ($activeFacetChips): ?>
    <div class="catalog-active-filters" aria-label="فیلترهای انتخاب‌شده">
        <strong>فیلترهای فعال:</strong>
        <?php foreach ($activeFacetChips as $activeFacetChip): ?>
            <a class="catalog-active-filter" href="<?= $h($activeFacetChip['url']) ?>" title="حذف این فیلتر">
                <?= $h($activeFacetChip['label']) ?> <span aria-hidden="true">×</span>
            </a>
        <?php endforeach; ?>
        <a class="catalog-clear-facets" href="<?= $h($clearFacetUrl) ?>">حذف همه فیلترها</a>
    </div>
<?php endif; ?>

<script>
    (function() {
        'use strict';
        var toolbar = document.getElementById('catalogToolbarForm');
        if (!toolbar) return;

        var facets = Array.prototype.slice.call(toolbar.querySelectorAll('.catalog-facet'));
        var sortSelect = document.getElementById('catalogSort');
        var scrollStorageKey = 'catalogFilterScroll:' + window.location.pathname;

        /* موقع اعمال فیلتر، موقعیت فعلی صفحه ذخیره می‌شود تا پس از پاسخ سرور
           کاربر دقیقاً همان قسمت را ببیند و صفحه به بالای فهرست نپرد. */
        function saveFilterScroll() {
            try {
                var currentY = Math.max(0, window.scrollY || window.pageYOffset || 0);
                sessionStorage.setItem(scrollStorageKey, String(currentY));
                if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
            } catch (error) {
                /* در صورت غیرفعال بودن sessionStorage، ارسال عادی فرم ادامه پیدا می‌کند. */
            }
        }

        function restoreFilterScroll() {
            var savedY = null;
            try {
                savedY = sessionStorage.getItem(scrollStorageKey);
                if (savedY !== null) sessionStorage.removeItem(scrollStorageKey);
            } catch (error) {
                savedY = null;
            }

            if (savedY === null || savedY === '') return;
            var targetY = parseInt(savedY, 10);
            if (!Number.isFinite(targetY) || targetY < 0) return;

            requestAnimationFrame(function() {
                var root = document.documentElement;
                var previousScrollBehavior = root.style.scrollBehavior;
                root.style.scrollBehavior = 'auto';
                window.scrollTo(0, targetY);
                requestAnimationFrame(function() {
                    window.scrollTo(0, targetY);
                    root.style.scrollBehavior = previousScrollBehavior;
                    if ('scrollRestoration' in history) history.scrollRestoration = 'auto';
                });
            });
        }

        /* pageshow بعد از آماده شدن سند اجرا می‌شود؛ موقعیت قبل از فیلتر را برمی‌گردانیم. */
        window.addEventListener('pageshow', restoreFilterScroll, {
            once: true
        });
        toolbar.addEventListener('submit', saveFilterScroll);

        function closeFacets(exceptFacet) {
            facets.forEach(function(facet) {
                if (facet !== exceptFacet && facet.open) facet.removeAttribute('open');
            });
        }

        function submitToolbar() {
            /* ذخیره قبل از بستن پنل و ارسال فرم؛ تیک‌ها از GET دوباره خوانده می‌شوند. */
            saveFilterScroll();
            closeFacets();
            if (typeof toolbar.requestSubmit === 'function') {
                toolbar.requestSubmit();
            } else {
                toolbar.submit();
            }
        }

        /* با لمس بیرون منو، همه فیلترهای باز بسته می‌شوند؛ لمس منوی دیگر فقط قبلی را می‌بندد. */
        document.addEventListener('pointerdown', function(event) {
            var clickedFacet = event.target && typeof event.target.closest === 'function' ?
                event.target.closest('.catalog-facet') :
                null;
            if (!clickedFacet || !toolbar.contains(clickedFacet)) {
                closeFacets();
                return;
            }
            closeFacets(clickedFacet);
        });

        document.addEventListener('keydown', function(event) {
            if (event.key !== 'Escape') return;
            var openFacet = toolbar.querySelector('.catalog-facet[open]');
            if (!openFacet) return;
            openFacet.removeAttribute('open');
            var summary = openFacet.querySelector('summary');
            if (summary) summary.focus();
        });

        if (sortSelect) {
            sortSelect.addEventListener('change', submitToolbar);
        }

        toolbar.querySelectorAll('input[name="in_stock"], .catalog-facet-input').forEach(function(control) {
            control.addEventListener('change', submitToolbar);
        });
    })();
</script>

<script>
    (function() {
        'use strict';
        var input = document.getElementById('rpSearchInput');
        var clear = document.getElementById('rpSearchClear');
        var form = document.getElementById('rpSearchForm');
        var search = form ? form.querySelector('.rp-search') : null;
        if (!input || !search) return;
        input.addEventListener('focus', function() {
            search.classList.add('is-focused');
        });
        input.addEventListener('blur', function() {
            search.classList.remove('is-focused');
        });

        function toggleClear() {
            if (!clear) return;
            clear.classList.toggle('is-visible', input.value.trim().length > 0);
        }
        input.addEventListener('input', toggleClear);
        toggleClear();
        if (clear) {
            clear.addEventListener('click', function() {
                input.value = '';
                toggleClear();
                input.focus();
            });
        }
        input.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                input.value = '';
                toggleClear();
            }
        });
    })();
</script>

<!-- ═══ استایل مشخصات سه‌خطی کارت محصول + حذف فضای تخفیف در حالت بدون تخفیف ═══ -->
<style>
    .prod-card-identity {
        width: 100%;
        margin: 0 0 5px;
        text-align: center;
        direction: rtl;
    }

    .prod-card-identity a {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 2px;
        color: inherit;
        text-decoration: none;
    }

    .prod-card-category {
        display: block;
        max-width: 100%;
        color: #4a2c1a;
        font-size: .9rem;
        font-weight: 800;
        line-height: 1.55;
        overflow-wrap: anywhere;
    }

    .prod-card-brand {
        display: block;
        color: #765536;
        font-size: .9rem;
        font-weight: 700;
        line-height: 1.5;
        overflow-wrap: anywhere;
    }

    .prod-card-code {
        display: block;
        color: #8a6a4c;
        font-size: .9rem;
        font-weight: 700;
        line-height: 1.5;
        direction: rtl;
    }

    /* ─── مرکزی‌سازی کامل باکس قیمت و همه خطوط داخل آن ─── */
    .prod-card .prod-price,
    .prod-price {
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        justify-content: center !important;
        text-align: center !important;
        direction: rtl !important;
        width: 100% !important;
        gap: 4px !important;
        min-height: 0 !important;
        height: auto !important;
    }

    .prod-card .prod-price>*,
    .prod-price>* {
        float: none !important;
        align-self: center !important;
        justify-content: center !important;
        text-align: center !important;
        margin-inline: auto !important;
        max-width: 100% !important;
    }

    .prod-card .prod-price .prod-price-now,
    .prod-card .prod-price [data-price-final],
    .prod-price .prod-price-now,
    .prod-price [data-price-final] {
        display: block !important;
        width: 100% !important;
        text-align: center !important;
        font-size: 1.15rem !important;
        font-weight: 900 !important;
        color: #4a2c1a !important;
        line-height: 1.5 !important;
        margin: 0 auto !important;
        padding: 0 !important;
    }

    .prod-card .prod-price .prod-price-base,
    .prod-price .prod-price-base {
        display: block !important;
        width: 100% !important;
        text-align: center !important;
        color: #8a6a4c !important;
        font-size: .72rem !important;
        font-weight: 600 !important;
        line-height: 1.7 !important;
        margin: 0 auto !important;
        padding: 0 !important;
        border: 0 !important;
        background: transparent !important;
    }

    .prod-card .prod-price .prod-price-badge,
    .prod-price .prod-price-badge {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        align-self: center !important;
        width: auto !important;
        margin: 3px auto 0 !important;
        padding: 3px 11px !important;
        border-radius: 999px !important;
        background: #fdf6e3 !important;
        border: 1px solid #e6d2a2 !important;
        color: #8a6324 !important;
        font-size: .72rem !important;
        font-weight: 700 !important;
        line-height: 1.6 !important;
        text-align: center !important;
    }

    /* ─── حذف فضای رزروشده وقتی تخفیف سطح فعال نیست ─── */
    .prod-card .prod-price.no-discount,
    .prod-price.no-discount {
        min-height: 0 !important;
        height: auto !important;
        gap: 0 !important;
        row-gap: 0 !important;
        grid-template-rows: auto !important;
    }

    .prod-card .prod-price.no-discount .prod-price-base,
    .prod-card .prod-price.no-discount .prod-price-badge,
    .prod-card .prod-price .prod-price-base:empty,
    .prod-card .prod-price .prod-price-badge:empty,
    .prod-price.no-discount .prod-price-base,
    .prod-price.no-discount .prod-price-badge,
    .prod-price .prod-price-base:empty,
    .prod-price .prod-price-badge:empty {
        display: none !important;
        visibility: hidden !important;
        height: 0 !important;
        min-height: 0 !important;
        max-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        line-height: 0 !important;
        border: 0 !important;
        overflow: hidden !important;
    }
</style>

<!-- ═══ گرید محصولات ═══ -->
<?php if ($products): ?>
    <?php if ($searchQuery !== '' || $activeCat): ?>
        <div class="rp-search-info">
            <div class="rp-search-info-text">
                <?php if ($searchQuery !== '' && $activeCat): ?>
                    نتیجه‌ی جستجوی «<b><?= $h($searchQuery) ?></b>» در دسته‌ی <b><?= $h($activeCat['name']) ?></b> — <b><?= $numFa($totalResults) ?></b> مورد یافت شد
                <?php elseif ($searchQuery !== ''): ?>
                    نتیجه‌ی جستجوی «<b><?= $h($searchQuery) ?></b>» در همه محصولات — <b><?= $numFa($totalResults) ?></b> مورد یافت شد
                <?php elseif ($activeCat): ?>
                    نمایش <b><?= $numFa($totalResults) ?></b> محصول در دسته‌ی <b><?= $h($activeCat['name']) ?></b>
                <?php else: ?>
                    نمایش <b><?= $numFa($totalResults) ?></b> محصول
                <?php endif; ?>
            </div>
            <?php if ($searchQuery !== '' || $activeCat): ?>
                <a href="/products" class="rp-search-info-clear" data-scroll-preserve>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 6L6 18M6 6l12 12" />
                    </svg>
                    پاک کردن فیلترها
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="prod-grid">
        <?php foreach ($products as $p): ?>
            <?php
            $stock   = (int)($p['qty_available'] ?? 0);
            $moq     = max(1, (int)($p['base_moq'] ?? 1));
            $canOrder = $stock >= $moq;

            /* محاسبه قیمت با MOQ (پایه) برای نمایش اولیه */
            $userPricing      = PricingService::calculate(db(), (int)$p['id'], $moq, $userGroup);
            $hasGroupDiscount = ($userPricing['discount_source'] ?? '') === 'group';
            $baseUnitPrice    = (float)($userPricing['base_price'] ?? 0);
            $finalUnitPrice   = (float)($userPricing['unit_price'] ?? 0);
            $discountPercent  = (float)($userPricing['discount_percent'] ?? 0);
            $priceAvailable   = $finalUnitPrice > 0 || $baseUnitPrice > 0;

            /*
             * فقط مشتری واردشده با سطح واقعی برنزی/نقره‌ای/طلایی و تخفیف گروهی فعال،
             * دو ردیف «قیمت پایه» و «درصد تخفیف سطح» را می‌بیند.
             * برای مهمان و گروه عادی هیچ‌کدام از این عناصر اصلاً تولید نمی‌شوند.
             */
            $showGroupDiscount = $isCustomer
                && in_array($groupCode, ['bronze', 'silver', 'gold'], true)
                && $hasGroupDiscount
                && $discountPercent > 0;

            $unitLabel = unit_label($p['unit_code'] ?? 'جفتی');
            ?>

            <?php
            $cardProductRouteName = trim((string)($p['generated_name'] ?? ''));
            $cardProductName = $cardProductRouteName;
            if ($cardProductName === '') {
                $cardProductName = trim((string)($p['name'] ?? ''));
            }
            if ($cardProductName !== '' && !preg_match('/^جوراب(?:\s|$)/u', $cardProductName)) {
                $cardProductName = 'جوراب ' . $cardProductName;
            }
            // SEO route is built from generated_name: prefix "جوراب", replace spaces with hyphens,
            // and lowercase Latin characters while preserving Persian text and model-code hyphens.
            $cardProductSlug = '';
            if ($cardProductRouteName !== '') {
                $cardRouteLabel = $cardProductRouteName;
                if (!preg_match('/^جوراب(?:\\s|$)/u', $cardRouteLabel)) {
                    $cardRouteLabel = 'جوراب ' . $cardRouteLabel;
                }
                $cardProductSlug = preg_replace('/\\s+/u', '-', trim($cardRouteLabel)) ?? trim($cardRouteLabel);
                $cardProductSlug = mb_strtolower(trim($cardProductSlug, '-'), 'UTF-8');
            }
            $cardProductHref = $cardProductSlug !== ''
                ? '/product/' . rawurlencode($cardProductSlug) . '/'
                : '/products';
            ?>
            <article class="prod-card card <?= $canOrder ? '' : 'is-out' ?>" data-product-id="<?= (int)$p['id'] ?>">

                <!-- ─── عکس محصول ─── -->
                <a href="<?= $h($cardProductHref) ?>" class="prod-img" aria-label="<?= $h($cardProductName) ?>">
                    <?php if (!empty($p['img'])): ?>
                        <img src="<?= $h($p['img']) ?>" alt="<?= $h($cardProductName) ?>" loading="lazy">
                    <?php else: ?>
                        <span aria-hidden="true">🧦</span>
                    <?php endif; ?>

                    <div class="in-cart-badge" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                        <span>در سبد</span>
                    </div>
                </a>

                <!-- ─── اطلاعات محصول ─── -->
                <div class="prod-info">
                    <div class="prod-card-identity">
                        <a href="<?= $h($cardProductHref) ?>" aria-label="<?= $h($cardProductName) ?>">
                            <span class="prod-card-category"><?= $h($p['cat_name']) ?></span>
                            <?php if (trim((string)($p['brand'] ?? '')) !== ''): ?>
                                <span class="prod-card-brand">برند <?= $h(trim((string)$p['brand'])) ?></span>
                            <?php endif; ?>
                            <span class="prod-card-code">کد <?= $h($p['code']) ?></span>
                        </a>
                    </div>

                    <div class="prod-code">
                        حداقل <?= $numFa($moq) ?> <?= $h($unitLabel) ?>
                    </div>

                    <!-- ─── قیمت (داینامیک) ─── -->
                    <!-- ─── قیمت (داینامیک) ─── -->
                    <div class="prod-price<?= $showGroupDiscount ? '' : ' no-discount' ?>"
                        data-price-box
                        data-base-unit="<?= $baseUnitPrice ?>"
                        data-discount-percent="<?= $discountPercent ?>"
                        data-discount-source="<?= $h($userPricing['discount_source'] ?? '') ?>"
                        data-group-name="<?= $h($userGroupName) ?>"
                        data-decimals="0">
                        <?php if ($priceAvailable): ?>
                            <?php if ($showGroupDiscount): ?>
                                <span class="prod-price-now" data-price-final><?= $moneyFa($finalUnitPrice) ?></span>
                                <small class="prod-price-base">
                                    قیمت پایه: <span data-price-base style="text-decoration: line-through;"><?= $moneyFa($baseUnitPrice) ?></span>
                                </small>
                                <div class="prod-price-badge">
                                    <?= $numFa($discountPercent, 0) ?>٪ تخفیف سطح <?= $h($userGroupName) ?>
                                </div>
                            <?php else: ?>
                                <span class="prod-price-now" data-price-final style="font-size:1.15rem;font-weight:900;color:#4a2c1a;">
                                    <?= $moneyFa($finalUnitPrice) ?>
                                </span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="prod-price-now" style="font-size:1.05rem;font-weight:800;color:#936b08;">استعلام قیمت</span>
                            <small style="display:block;margin-top:4px;font-size:0.7rem;color:#7d6446;">برای قیمت تماس بگیرید</small>
                        <?php endif; ?>
                    </div>

                    <!-- ─── موجودی ─── -->
                    <div class="prod-stock <?= $stock > 0 ? 'in' : 'out' ?>">
                        <?php if ($stock > 0): ?>
                            ● موجود در انبار (<?= $numFa($stock) ?> <?= $h($unitLabel) ?>)
                        <?php else: ?>
                            ● ناموجود
                        <?php endif; ?>
                    </div>

                    <?php require ROOT_PATH . '/views/product-cart-controls.php'; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
    <?php if ($totalPages > 1): ?>
        <?php
        $pageStart = max(1, $pageNumber - 2);
        $pageEnd = min($totalPages, $pageNumber + 2);
        $paginationUrl = static function (int $targetPage) use ($catalogBasePath, $paginationParams): string {
            return $catalogBasePath . '?' . http_build_query(array_merge($paginationParams, ['page' => $targetPage]));
        };
        ?>
        <nav class="catalog-pagination" aria-label="صفحه‌بندی محصولات">
            <?php if ($pageNumber > 1): ?>
                <a class="catalog-page-link" href="<?= $h($paginationUrl($pageNumber - 1)) ?>" rel="prev" aria-label="صفحه قبلی">قبلی</a>
            <?php endif; ?>
            <div class="catalog-page-numbers">
                <?php for ($pageIndex = $pageStart; $pageIndex <= $pageEnd; $pageIndex++): ?>
                    <?php if ($pageIndex === $pageNumber): ?>
                        <span class="catalog-page-link is-current" aria-current="page"><?= $numFa($pageIndex) ?></span>
                    <?php else: ?>
                        <a class="catalog-page-link" href="<?= $h($paginationUrl($pageIndex)) ?>"><?= $numFa($pageIndex) ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
            <span class="catalog-page-status">صفحه <?= $numFa($pageNumber) ?> از <?= $numFa($totalPages) ?></span>
            <?php if ($pageNumber < $totalPages): ?>
                <a class="catalog-page-link" href="<?= $h($paginationUrl($pageNumber + 1)) ?>" rel="next" aria-label="صفحه بعدی">بعدی</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php else: ?>
    <?php if ($searchQuery !== ''): ?>
        <div class="rp-search-empty">
            <div class="rp-search-empty-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="7" />
                    <path d="M21 21l-4.35-4.35" />
                    <path d="M8.5 11h5M11 8.5v5" />
                </svg>
            </div>
            <h3>چیزی پیدا نشد</h3>
            <p>برای «<b><?= $h($searchQuery) ?></b>» محصولی پیدا نکردیم.<br>امتحان کن با کلمه‌ی دیگه یا یه دسته رو انتخاب کن.</p>
            <a href="/products" class="btn btn-orange">مشاهده همه محصولات</a>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <div class="empty-icon" aria-hidden="true">📦</div>
            <h2>فعلاً محصولی در این دسته نیست</h2>
            <a href="/products" class="btn btn-orange">مشاهده همه محصولات</a>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- ═══ کنترل یکپارچه سبد خرید و قیمت داینامیک؛ مشابه index.php ═══ -->
<script src="/assets/js/product-cart.js?v=6" defer></script>

<?php
$content = ob_get_clean();
// search-premium.css: قوانین لیست محصولات با فیلتر جستجو — فقط صفحه products
$pageCss = ['/assets/css/search-premium.css?v=1023'];
require ROOT_PATH . '/views/layouts/main.php';
