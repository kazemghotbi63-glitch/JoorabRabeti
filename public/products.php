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
        $pageRobots = 'noindex,follow';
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
      AND p.status = 'active'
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
        WHERE bp.is_active = 1 AND p.status = 'active'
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
$pageDescription = 'خرید عمده جوراب مردانه، زنانه، بچگانه و اسپرت رابطی؛ مشاهده مدل‌ها، مشخصات و شرایط سفارش عمده.';
if ($activeCat) {
    $categoryNameForSeo = trim((string)$activeCat['name']);
    if ($categoryNameForSeo !== '' && !preg_match('/جوراب/u', $categoryNameForSeo)) {
        $categoryNameForSeo = 'جوراب ' . $categoryNameForSeo;
    }
    $pageTitle = trim((string)($activeCat['meta_title'] ?? ''))
        ?: ('خرید عمده ' . $categoryNameForSeo . ' از تولیدکننده | رابطی');
    $pageDescription = trim((string)($activeCat['meta_description'] ?? ''))
        ?: ('مشاهده مدل‌ها و مشخصات ' . $categoryNameForSeo . ' تولید رابطی؛ بررسی محصولات و شرایط خرید عمده مستقیم از تولیدکننده.');
}
$canonicalParams = [];
if ($activeCat) {
    $canonicalParams['cat'] = $activeCat['slug'];
}
if ($pageNumber > 1) {
    $canonicalParams['page'] = $pageNumber;
}
$pageCanonical = 'https://joorabrabeti.ir' . $catalogBasePath . ($canonicalParams ? '?' . http_build_query($canonicalParams) : '');
$pageRobots = (
    $searchQuery !== ''
    || $inStockOnly
    || $sort !== 'newest'
    || $selectedBrandTokens
    || $selectedColors
    || ($activeCat && (int)$totalResults === 0)
)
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
        $stmt = db()->prepare("SELECT id, name, slug, image_path, (SELECT COUNT(*) FROM products p WHERE p.category_id = categories.id AND p.is_active = 1 AND p.status = 'active') AS product_count FROM categories WHERE parent_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC");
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

<?php if ($activeCat && !$brandProfile && trim((string)($activeCat['seo_intro'] ?? '')) !== ''): ?>
    <section class="catalog-seo-intro" aria-label="راهنمای <?= $h($activeCat['name']) ?>">
        <div class="catalog-seo-intro-content">
            <?= nl2br($h(trim((string)$activeCat['seo_intro']))) ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($brandProfile): ?>
    <section class="brand-landing" aria-labelledby="brand-intro-title">
        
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

<?php if ($activeCat && !$brandProfile): ?>
    <?php
    $categoryBreadcrumbs = [
        ['خانه', site_url('/')],
        ['محصولات', site_url('/products')],
    ];
    foreach ($activeCatPath as $pathItem) {
        $pathItemUrl = (($pathItem['slug'] ?? '') === ($activeCat['slug'] ?? ''))
            ? $pageCanonical
            : site_url('/products?cat=' . rawurlencode((string)$pathItem['slug']));
        $categoryBreadcrumbs[] = [(string)$pathItem['name'], $pathItemUrl];
    }

    $categoryItemList = [];
    foreach ($products as $productIndex => $categoryProduct) {
        $productPath = rabeti_product_path_from_name((string)($categoryProduct['generated_name'] ?? ''));
        if ($productPath === '') {
            continue;
        }
        $itemName = trim((string)($categoryProduct['generated_name'] ?? ''));
        if ($itemName !== '' && !preg_match('/^جوراب(?:\\s|$)/u', $itemName)) {
            $itemName = 'جوراب ' . $itemName;
        }
        $categoryItemList[] = [
            '@type' => 'ListItem',
            'position' => count($categoryItemList) + 1,
            'name' => $itemName,
            'url' => site_url($productPath),
        ];
    }

    $categoryCollectionSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => $pageTitle,
        'description' => $pageDescription,
        'url' => $pageCanonical,
        'inLanguage' => 'fa-IR',
        'isPartOf' => ['@type' => 'WebSite', 'name' => 'رابطی', 'url' => site_url('/')],
        'breadcrumb' => [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(static function ($crumb, $index) {
                return [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'name' => $crumb[0],
                    'item' => $crumb[1],
                ];
            }, $categoryBreadcrumbs, array_keys($categoryBreadcrumbs)),
        ],
        'mainEntity' => [
            '@type' => 'ItemList',
            'itemListElement' => $categoryItemList,
        ],
    ];
    ?>
    <script type="application/ld+json"><?= json_encode($categoryCollectionSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>

<!-- ═══ زیرمجموعه‌ها ═══ -->
<?php if ($isParent): ?>
    <?php
    $stmt = db()->prepare("
        SELECT c.id, c.name, c.slug, c.image_path,
            (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_active = 1 AND p.status = 'active') AS product_count
        FROM categories c
        WHERE c.parent_id = ? AND c.is_active = 1
        ORDER BY c.sort_order ASC, c.id ASC
    ");
    $stmt->execute([(int)$activeCat['id']]);
    $subCats = $stmt->fetchAll();
    ?>
    <?php if ($subCats): ?>
        <div class="prod-subcats-row">
            <?php foreach ($subCats as $sub): ?>
                <a href="/products?cat=<?= $h($sub['slug']) ?>" data-scroll-preserve class="prod-subcat-chip" class="rbt-category-chip-link">
                    <?php if (!empty($sub['image_path'])): ?>
                        <img src="<?= $h($sub['image_path']) ?>" alt="" class="rbt-category-chip-image">
                    <?php endif; ?>
                    <span><?= $h($sub['name']) ?></span>
                    <span class="prod-subcat-count"><?= $numFa((int)$sub['product_count']) ?> محصول</span>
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
            WHERE p.is_active = 1 AND p.status = 'active' AND (cc.id = c.id OR cc.parent_id = c.id)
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
                            <span class="catalog-color-dot" style="--catalog-swatch-color: <?= $h($swatch) ?>"></span>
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
                root.classList.add('rbt-scroll-behavior-auto');
                window.scrollTo(0, targetY);
                requestAnimationFrame(function() {
                    window.scrollTo(0, targetY);
                    root.classList.remove('rbt-scroll-behavior-auto');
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
            $cardProductName = $cardProductRouteName !== ''
                ? $cardProductRouteName
                : trim((string)($p['name'] ?? ''));
            if ($cardProductName !== '' && !preg_match('/^جوراب(?:\\s|$)/u', $cardProductName)) {
                $cardProductName = 'جوراب ' . $cardProductName;
            }
            $cardProductHref = rabeti_product_path_from_name($cardProductRouteName) ?: '/products';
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
                                    قیمت پایه: <span data-price-base><?= $moneyFa($baseUnitPrice) ?></span>
                                </small>
                                <div class="prod-price-badge">
                                    <?= $numFa($discountPercent, 0) ?>٪ تخفیف سطح <?= $h($userGroupName) ?>
                                </div>
                            <?php else: ?>
                                <span class="prod-price-now" data-price-final>
                                    <?= $moneyFa($finalUnitPrice) ?>
                                </span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="prod-price-now prod-price-now--quote">استعلام قیمت</span>
                            <small class="prod-price-contact-note">برای قیمت تماس بگیرید</small>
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
if (!empty($brandProfile)) {
    $pageCss[] = '/assets/css/brand-landing.css';
}
$pageCss[] = '/assets/css/catalog-filters.css';
$pageCss[] = '/assets/css/product-listing.css';
$pageCss[] = '/assets/css/product-card.css';
require ROOT_PATH . '/views/layouts/main.php';
