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
$brandSlug   = trim((string)($_GET['brand'] ?? ''));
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
    'name_asc' => 'p.name ASC, p.id DESC',
    'name_desc' => 'p.name DESC, p.id DESC',
    'stock' => 'qty_available DESC, p.id DESC',
];
if (!isset($sortOrders[$sort])) {
    $sort = 'newest';
}
$inStockOnly = isset($_GET['in_stock']) && is_scalar($_GET['in_stock']) && (string)$_GET['in_stock'] === '1';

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
          AND LOWER(TRIM(p.brand)) = LOWER(TRIM(bpa.alias_value))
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
    // قابل سفارش یعنی موجودی قابل فروش حداقل به اندازه MOQ باشد.
    $fromWhere .= " AND GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) >= GREATEST(COALESCE(p.base_moq, 1), 1) ";
}

$countStmt = db()->prepare("SELECT COUNT(*) " . $fromWhere);
$countStmt->execute($params);
$totalResults = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalResults / $perPage));
$pageNumber = min($pageNumber, $totalPages);
$offset = ($pageNumber - 1) * $perPage;

$sql = "
    SELECT p.id, p.code, p.name, p.slug, p.base_moq, p.base_price AS price,
        (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
        GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS qty_available,
        c.name AS cat_name,
        (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_main DESC, pi.sort_order ASC LIMIT 1) AS img
    " . $fromWhere . "
    ORDER BY " . $sortOrders[$sort] . "
    LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;

$stmt = db()->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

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
$pageRobots = ($searchQuery !== '' || $inStockOnly || $sort !== 'newest')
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

/* ============================================================
 * گروه کاربر (یکبار برای همه محصولات)
 * ============================================================ */
$userGroup = current_user_group();
$userGroupData = PricingService::getGroup(db(), $userGroup);
$userGroupName = $userGroupData['name'] ?? 'عادی';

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
            .brand-landing{margin:0 0 24px;padding:clamp(16px,3vw,30px);border:1px solid rgba(168,138,69,.22);border-radius:18px;background:linear-gradient(135deg,#fff 0%,#fffdf9 100%);}
            .brand-landing-hero{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(220px,.85fr);gap:24px;align-items:center}
            .brand-landing-copy{min-width:0}.brand-landing-kicker{display:inline-block;color:#9a6a43;font-size:.75rem;font-weight:700;letter-spacing:.04em;margin-bottom:8px}
            .brand-landing h2{font-size:clamp(1.15rem,2.4vw,1.65rem);line-height:1.7;margin:0 0 9px;color:#4a2c1a}
            .brand-landing p{font-size:.9rem;line-height:2.1;color:#7d6446;margin:0;white-space:pre-line}
            .brand-landing-image{display:block;width:142px;height:177px;max-width:100%;margin-inline:auto;aspect-ratio:142/177;object-fit:contain;border-radius:13px;background:#f2f0eb}
            .brand-landing-story{border-top:1px solid rgba(168,138,69,.22);margin-top:22px;padding-top:18px}
            .brand-landing-story h3{font-size:1rem;margin:0 0 8px;color:#4a2c1a}.brand-landing-cats{display:flex;gap:8px;overflow-x:auto;padding:16px 0 2px;scrollbar-width:thin}
            .brand-landing-cats a{flex:0 0 auto;padding:8px 13px;border:1px solid #e6e5df;border-radius:999px;background:#fff;color:#6b4a2f;text-decoration:none;font-size:.78rem;white-space:nowrap}
            .brand-landing-cats a.is-active{background:#f5ead1;border-color:#e4d4bd}
            @media(max-width:680px){.brand-landing-hero{grid-template-columns:1fr}.brand-landing-image{order:-1;width:142px;height:177px;aspect-ratio:142/177}}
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
    <script type="application/ld+json"><?= json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => $pageTitle,
        'description' => $pageDescription,
        'url' => $pageCanonical,
        'about' => ['@type' => 'Brand', 'name' => $brandProfile['name_en'], 'alternateName' => $brandProfile['name_fa']],
        'isPartOf' => ['@type' => 'WebSite', 'name' => 'رابطی', 'url' => 'https://joorabrabeti.ir/']
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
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

<form method="get" action="<?= $h($catalogBasePath) ?>" class="catalog-toolbar" aria-label="مرتب‌سازی و فیلتر محصولات">
    <?php if ($activeCat): ?>
        <input type="hidden" name="cat" value="<?= $h($activeCat['slug']) ?>">
    <?php endif; ?>
    <?php if ($searchQuery !== ''): ?>
        <input type="hidden" name="q" value="<?= $h($searchQuery) ?>">
    <?php endif; ?>
    <div class="catalog-toolbar-summary">
        <strong><?= $numFa($totalResults) ?></strong>
        <span>محصول</span>
    </div>
    <div class="catalog-toolbar-controls">
        <label class="catalog-sort-label" for="catalogSort">مرتب‌سازی:</label>
        <select id="catalogSort" name="sort">
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>جدیدترین</option>
            <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>قدیمی‌ترین</option>
            <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>نام محصول: الف تا ی</option>
            <option value="name_desc" <?= $sort === 'name_desc' ? 'selected' : '' ?>>نام محصول: ی تا الف</option>
            <option value="stock" <?= $sort === 'stock' ? 'selected' : '' ?>>بیشترین موجودی قابل فروش</option>
        </select>
        <label class="catalog-stock-filter">
            <input type="checkbox" name="in_stock" value="1" <?= $inStockOnly ? 'checked' : '' ?>>
            <span>فقط کالاهای قابل سفارش</span>
        </label>
        <button type="submit" class="catalog-apply">اعمال</button>
    </div>
</form>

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
            $unitLabel        = unit_label($p['unit_code'] ?? 'جفتی');
            ?>

            <article class="prod-card card <?= $canOrder ? '' : 'is-out' ?>" data-product-id="<?= (int)$p['id'] ?>">

                <!-- ─── عکس محصول ─── -->
                <a href="/product/<?= $h($p['slug']) ?>" class="prod-img" aria-label="<?= $h($p['name']) ?>">
                    <?php if (!empty($p['img'])): ?>
                        <img src="<?= $h($p['img']) ?>" alt="<?= $h($p['name']) ?>" loading="lazy">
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
                    <!-- <div class="prod-cat"><?= $h($p['cat_name']) ?></div> -->

                    <div class="prod-name">
                        <a href="/product/<?= $h($p['slug']) ?>"><?= $h($p['name']) ?></a>
                    </div>

                    <div class="prod-price">
                        کد <?= $h($p['code']) ?>
                    </div>

                    <div class="prod-code">
                        حداقل <?= $numFa($moq) ?> <?= $h($unitLabel) ?>
                    </div>

                    <!-- ─── قیمت (داینامیک) ─── -->
                    <div class="prod-price"
                        data-price-box
                        data-base-unit="<?= $baseUnitPrice ?>"
                        data-discount-percent="<?= $discountPercent ?>"
                        data-discount-source="<?= $h($userPricing['discount_source'] ?? '') ?>"
                        data-group-name="<?= $h($userGroupName) ?>"
                        data-decimals="0">
                        <?php if ($priceAvailable): ?>
                            <?php if ($hasGroupDiscount): ?>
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
$pageCss = ['/assets/css/search-premium.css?v=1023', '/assets/css/product-cart.css?v=7'];
require ROOT_PATH . '/views/layouts/main.php';
