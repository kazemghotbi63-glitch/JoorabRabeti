<?php
define('RABETI_THUMB_OFF', false);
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
require_once ROOT_PATH . '/config/settings.php';


$h = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};

$categories = db()->query("
    SELECT *
    FROM categories
    WHERE is_active = 1
    ORDER BY sort_order
")->fetchAll();

$heroBanners = db()->query("
    SELECT
        id,
        title,
        subtitle,
        image_path,
        mobile_image_path,
        link,
        sort_order
    FROM banners
    WHERE position = 'hero'
      AND is_active = 1
    ORDER BY sort_order ASC, id ASC
")->fetchAll();

$storyHighlights = [];
try {
    $storyHighlights = db()->query("
        SELECT id, title, cover_image, media_type, media_path, link_url
        FROM story_highlights
        WHERE is_active = 1
          AND (starts_at IS NULL OR starts_at <= NOW())
          AND (ends_at IS NULL OR ends_at >= NOW())
        ORDER BY sort_order ASC, id ASC
        LIMIT 20
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Rabeti story highlights: ' . $e->getMessage());
    $storyHighlights = [];
}

$numFa = static function ($value, int $decimals = 0): string {
    $formatted = number_format((float)$value, $decimals, '.', ',');
    return strtr($formatted, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬', '.' => '٫']);
};
$moneyFa = static function ($amount, int $decimals = 0) use ($numFa): string {
    return $numFa($amount, $decimals) . ' تومان';
};

$parentCategories = db()->query("
    SELECT id, name, slug, icon, image_path, sort_order
    FROM categories
    WHERE is_active = 1
      AND parent_id IS NULL
    ORDER BY sort_order ASC, id ASC
")->fetchAll();

$allChildren = db()->query("
    SELECT
        c.id,
        c.parent_id,
        c.name,
        c.slug,
        c.icon,
        c.image_path,
        c.sort_order,
        (
            SELECT COUNT(*)
            FROM products p
            WHERE p.category_id = c.id
              AND p.is_active = 1
        ) AS product_count
    FROM categories c
    WHERE c.is_active = 1
      AND c.parent_id IS NOT NULL
    ORDER BY c.sort_order ASC, c.id ASC
")->fetchAll();

$childrenByParent = [];
foreach ($allChildren as $child) {
    $childrenByParent[(int)$child['parent_id']][] = $child;
}

$parentProductCounts = [];
foreach ($parentCategories as $parent) {
    $pid = (int)$parent['id'];

    $stmt = db()->prepare("
        SELECT COUNT(*) FROM products
        WHERE category_id = ? AND is_active = 1
    ");
    $stmt->execute([$pid]);
    $total = (int)$stmt->fetchColumn();

    foreach ($childrenByParent[$pid] ?? [] as $child) {
        $total += (int)$child['product_count'];
    }

    $parentProductCounts[$pid] = $total;
}

/* برندهای فعال دارای صفحه اختصاصی؛ مستقل از دسته‌بندی‌ها */
$homepageBrands = [];
try {
    $homepageBrands = db()->query("
        SELECT id, slug, name_fa, hero_image
        FROM brand_profiles
        WHERE is_active = 1
          AND has_landing_page = 1
          AND name_fa IS NOT NULL
          AND TRIM(name_fa) <> ''
          AND slug IS NOT NULL
          AND TRIM(slug) <> ''
          AND slug REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$'
        ORDER BY sort_order ASC, id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Rabeti homepage brand showcase: ' . $e->getMessage());
    $homepageBrands = [];
}

/* ═══════════════════════════════════════════════
   پرفروش‌ها — بر اساس تعداد واقعی فروش
   ══════════════════════════════════════════════ */
$bestSellers = db()->query("
    SELECT
        p.id,
        p.slug,
        p.code,
        p.name,
        p.generated_name,
        p.brand,
        p.base_moq,
        c.name AS cat_name,
        p.base_price AS price,
        (SELECT spec_value FROM product_specs 
         WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
        GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS qty_available,
        COALESCE(sold.total_sold, 0) AS total_sold,
        (
            SELECT image_path
            FROM product_images pi
            WHERE pi.product_id = p.id
            ORDER BY pi.is_main DESC, pi.sort_order ASC
            LIMIT 1
        ) AS img
    FROM products p

    JOIN categories c ON c.id = p.category_id

    LEFT JOIN inventory inv
        ON inv.product_id = p.id

    LEFT JOIN (
        SELECT
            oi.product_id,
            SUM(oi.qty) AS total_sold
        FROM order_items oi
        INNER JOIN orders o
            ON o.id = oi.order_id
        WHERE o.status IN (
            'delivered',
            'shipped',
            'shipped-pik',
            'shipped-post'
        )
        GROUP BY oi.product_id
    ) AS sold
        ON sold.product_id = p.id

    WHERE p.is_active = 1

    ORDER BY total_sold DESC, p.id DESC

    LIMIT 4
")->fetchAll();

/* ═══════════════════════════════════════════════
   تازه‌ها
══════════════════════════════════════════════ */
$newArrivals = db()->query("
    SELECT
        p.id,
        p.slug,
        p.code,
        p.name,
        p.generated_name,
        p.brand,
        p.base_moq,
        p.base_price AS price,
        c.name AS cat_name,
                (SELECT spec_value FROM product_specs 
         WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,


        GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS qty_available,
        (
            SELECT image_path
            FROM product_images pi
            WHERE pi.product_id = p.id
            ORDER BY pi.is_main DESC, pi.sort_order ASC
            LIMIT 1
        ) AS img
    FROM products p
    JOIN categories c ON c.id = p.category_id

    LEFT JOIN inventory inv
        ON inv.product_id = p.id

    WHERE p.is_active = 1

    ORDER BY p.created_at DESC, p.id DESC

    LIMIT 4
")->fetchAll();

$pageTitle = 'رابطی — خرید عمده جوراب مستقیم از تولیدکننده';


if (!function_exists('rabeti_thumb_url')) {

    function rabeti_thumb_url(?string $path, int $w, int $h = 0): ?string
    {
        $path = trim((string)$path);
        if ($path === '') {
            return null;
        }


        if (defined('RABETI_THUMB_OFF') && RABETI_THUMB_OFF) {
            return null;
        }

        if (
            preg_match('#^(https?:)?//#i', $path)
            || !preg_match('/\.(jpe?g|png|gif|webp)$/i', $path)
        ) {
            return null;
        }

        if (!function_exists('imagecreatetruecolor') || !function_exists('imagewebp')) {
            return null;
        }

        $abs = __DIR__ . '/' . ltrim(str_replace('\\', '/', $path), '/');
        if (!is_file($abs)) {
            return null;
        }

        return '/thumb.php?f=' . rawurlencode(ltrim($path, '/'))
            . '&w=' . $w
            . ($h > 0 ? '&h=' . $h : '');
    }

    function rabeti_thumb(string $path, int $w, int $h = 0): string
    {
        $u = rabeti_thumb_url($path, $w, $h);
        return $u !== null ? $u : trim((string)$path);
    }


    function rabeti_srcset(string $path, int $w, int $h = 0): string
    {
        $u1 = rabeti_thumb_url($path, $w, $h);
        if ($u1 === null) {
            return '';
        }
        $u2 = rabeti_thumb_url($path, $w * 2, $h > 0 ? $h * 2 : 0);
        return $u1 . ' 1x' . ($u2 !== null ? ', ' . $u2 . ' 2x' : '');
    }
}


$jsonLd = [
    [
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        'name'     => 'رابطی',
        'url'      => SITE_URL . '/',
        'logo'     => SITE_URL . '/Image/logo3.jpg',
    ],
    [
        '@context'        => 'https://schema.org',
        '@type'           => 'WebSite',
        'name'            => 'رابطی',
        'url'             => SITE_URL . '/',
        'inLanguage'      => 'fa-IR',
        'potentialAction' => [
            '@type'       => 'SearchAction',
            'target'      => SITE_URL . '/products?q={search_term_string}',
            'query-input' => 'required name=search_term_string',
        ],
    ],
];

/* گالری اینستاگرام */
$instagramPosts = [];
try {
    $instagramPosts = db()->query("
        SELECT id, image_path, caption, link
        FROM instagram_posts
        WHERE is_active = 1
        ORDER BY sort_order ASC, id DESC
        LIMIT 50
    ")->fetchAll();
} catch (Throwable $e) {
    $instagramPosts = [];
}

/* تازه‌ترین مقاله‌های منتشرشده مجله رابطی؛ تا پیش از نصب Migration صفحه اصلی سالم می‌ماند. */
$homepageMagazineArticles = [];
try {
    $homepageMagazineArticles = db()->query("
        SELECT a.id, a.title, a.slug, a.excerpt, a.cover_image, a.cover_alt, a.published_at,
               c.name AS category_name
        FROM magazine_articles a
        LEFT JOIN magazine_categories c ON c.id = a.category_id
        WHERE a.status = 'published'
          AND a.published_at IS NOT NULL
          AND a.published_at <= NOW()
        ORDER BY a.published_at DESC, a.id DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Rabeti homepage magazine: ' . $e->getMessage());
    $homepageMagazineArticles = [];
}
$homepageMagazineCover = '';
try {
    $homepageMagazineCover = trim((string) Setting::get('magazine_home_cover', ''));
} catch (Throwable $e) {
    error_log('Rabeti magazine cover setting: ' . $e->getMessage());
}

require_once ROOT_PATH . '/app/services/PricingService.php';
require_once ROOT_PATH . '/config/auth.php';

$userGroup = current_user_group();
$userGroupData = PricingService::getGroup(db(), $userGroup);
$userGroupName = $userGroupData['name'] ?? 'عادی';

$isCustomer = is_customer_logged_in();
$groupCode = strtolower(trim((string)($userGroupData['code'] ?? '')));

ob_start();
?>

<?php
$assetVersion = '1023';

$pageCss = [
    '/assets/css/categories-premium.css?v=' . $assetVersion,
    '/assets/css/home.css?v=' . $assetVersion,
    '/assets/css/product-cart.css?v=' . $assetVersion,
    '/assets/css/story-highlights.css?v=' . $assetVersion,
    '/assets/css/brand-showcase.css?v=' . $assetVersion,
    '/assets/css/magazine.css?v=' . $assetVersion,
    '/assets/css/product-page.css?v=' . $assetVersion,
];
?>

<?php if (!empty($storyHighlights)): ?>
    <!-- <section class="r6-stories" aria-label="هایلایت‌های رابطی">
        <div class="r6-stories-heading">
            <div class="r6-stories-heading-copy">
                <h2 id="r6StoriesHeading">هایلایت‌های رابطی</h2>
            </div>
            <span class="r6-stories-count" aria-label="تعداد استوری‌ها">
                <b><?= $numFa(count($storyHighlights)) ?></b>
                <span>استوری</span>
                <i aria-hidden="true">✦</i>
            </span>
        </div> -->
    <div class="r6-stories-track" role="list">
        <?php foreach ($storyHighlights as $storyIndex => $st): ?>
            <button type="button" class="r6-story" role="listitem"
                data-title="<?= $h($st['title']) ?>"
                data-media-type="<?= $h($st['media_type']) ?>"
                data-media="<?= $h($st['media_path'] ?? '') ?>"
                data-link="<?= $h($st['link_url'] ?? '') ?>"
                aria-label="نمایش استوری <?= $h($st['title']) ?>">
                <span class="r6-story-ring">
                    <span class="r6-story-circle">
                        <?php if (!empty($st['cover_image'])): ?>
                            <img src="<?= $h($st['cover_image']) ?>" alt="" width="84" height="84" loading="lazy" decoding="async">
                        <?php else: ?>
                            <span class="r6-story-fallback" aria-hidden="true">R</span>
                        <?php endif; ?>
                    </span>
                </span>
                <span class="r6-story-title"><?= $h($st['title']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
    </section>
    <div class="r6-story-modal" id="r6StoryModal" hidden aria-hidden="true">
        <div class="r6-story-modal-backdrop" data-story-close></div>
        <div class="r6-story-modal-box" role="dialog" aria-modal="true" aria-label="نمایش استوری" tabindex="-1">
            <div class="r6-story-modal-top">
                <div class="r6-story-progress" aria-hidden="true"><span></span></div>
                <span class="r6-story-modal-title"></span>
                <button type="button" class="r6-story-modal-close" aria-label="بستن استوری">×</button>
            </div>
            <button type="button" class="r6-story-modal-nav r6-story-modal-prev" aria-label="استوری قبلی">›</button>
            <div class="r6-story-modal-media"></div>
            <button type="button" class="r6-story-modal-nav r6-story-modal-next" aria-label="استوری بعدی">‹</button>
            <a class="r6-story-modal-link" href="#" hidden>مشاهده بیشتر</a>
        </div>
    </div>
<?php endif; ?>

<!-- ═══ ۱. HERO ═══ -->
<section class="r6-hero" id="r6Hero">


    <?php if (!empty($heroBanners)): ?>

        <div class="r6-hero-slides">

            <?php foreach ($heroBanners as $index => $banner): ?>

                <article
                    class="r6-hero-slide <?= $index === 0 ? 'is-active' : '' ?>">

                    <?php if (!empty($banner['image_path'])): ?>

                        <picture class="r6-hero-picture">

                            <?php if (!empty($banner['mobile_image_path'])): ?>

                                <source
                                    media="(max-width: 760px)"
                                    srcset="<?= $h(rabeti_srcset($banner['mobile_image_path'], 760, 507)) ?>">

                            <?php endif; ?>

                            <img
                                class="r6-hero-img"
                                src="<?= $h(rabeti_thumb($banner['image_path'], 1920, 600)) ?>"
                                srcset="<?= $h(rabeti_srcset($banner['image_path'], 1920, 600)) ?>"
                                alt="<?= $h($banner['title'] ?? 'بنر رابطی') ?>"
                                width="1920" height="600"
                                decoding="async"
                                <?= $index === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?>>

                        </picture>



                    <?php endif; ?>

                    <div class="r6-hero-content">

                        <div class="r6-hero-text">
                            <h1>
                                <?= $h(
                                    $banner['title']
                                        ?? 'تولید و تو  زیع عمده انواع جوراب'
                                ) ?>
                            </h1>
                            <p>
                                <?= $h(
                                    $banner['subtitle']
                                        ?? 'خرید عمده انواع جوراب مردانه، زنانه و بچگانه با قیمت مستقیم تولیدکننده'
                                ) ?>
                            </p>
                        </div>

                        <div class="r6-hero-cta">
                            <a href="/products" class="r-btn r-btn-primary">
                                مشاهده محصولات
                                <span class="r6-arrow">←</span>
                            </a>

                        </div>

                    </div>
                </article>

            <?php endforeach; ?>

        </div>


        <?php if (count($heroBanners) > 1): ?>

            <button
                type="button"
                class="r6-hero-prev"
                aria-label="بنر قبلی">

                ‹

            </button>


            <button
                type="button"
                class="r6-hero-next"
                aria-label="بنر بعدی">

                ›

            </button>


            <div class="r6-hero-dots">

                <?php foreach ($heroBanners as $index => $banner): ?>

                    <button
                        type="button"
                        class="r6-hero-dot <?= $index === 0 ? 'is-active' : '' ?>"
                        data-slide="<?= $index ?>"
                        aria-label="بنر <?= $index + 1 ?>">
                    </button>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>


    <?php else: ?>


        <div class="r6-hero-empty">

            <h1>
                جوراب‌هایی که فروش می‌روند.
            </h1>

            <p>
                تأمین مستقیم از تولیدکننده؛
                تضمین کیفیت، موجودی واقعی و سفارش سریع
            </p>

            <a
                href="/products"
                class="r-btn r-btn-primary">

                مشاهده محصولات

            </a>

        </div>


    <?php endif; ?>

</section>

<!-- ═══ ۲. دسته‌بندی پریمیوم ═══ -->

<section class="r-cats-premium">

    <div class="rp-inner">

        <div class="rp-head">
            <span class="rp-eyebrow">کارخانه جوراب رابطی
            </span>
            <!-- <h2>دسته‌بندی جوراب عمده</h2>
            <p>تولیدکننده تخصصی جوراب — مستقیم از کارگاه رابطی</p> -->
        </div>
        <div class="rp-parents" role="tablist" aria-label="دسته‌بندی اصلی جوراب">

            <!-- کارت مشاهده همه دسته‌ها — اول و فعال پیش‌فرض -->
            <article class="rp-parent rp-parent-all is-active" id="rp-tab-all" data-parent-id="all" role="tab" aria-controls="rp-panel-all" aria-selected="true" tabindex="0">
                <div class="rp-all-inner">
                    <span class="rp-all-icon">
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                            <rect x="3" y="3" width="7" height="7" rx="1.5" />
                            <rect x="14" y="3" width="7" height="7" rx="1.5" />
                            <rect x="3" y="14" width="7" height="7" rx="1.5" />
                            <rect x="14" y="14" width="7" height="7" rx="1.5" />
                        </svg>
                    </span>
                    <h3 class="rp-parent-title2 ">مشاهده</h3>
                    <span class="rp-parent-count2">همه دسته‌بندی‌ها</span>
                </div>
            </article>

            <?php foreach ($parentCategories as $index => $parent): ?>

                <?php
                $pid = (int)$parent['id'];
                $hasImage = !empty($parent['image_path']);
                $totalCount = $parentProductCounts[$pid] ?? 0;
                ?>

                <article
                    class="rp-parent"
                    data-parent-id="<?= $pid ?>"
                    role="tab"
                    id="rp-tab-<?= $pid ?>"
                    aria-controls="rp-panel-<?= $pid ?>"
                    aria-selected="false"
                    tabindex="-1">

                    <div class="rp-parent-img">
                        <?php if ($hasImage): ?>
                            <img src="<?= $h($parent['image_path']) ?>" alt="<?= $h($parent['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <div class="rp-fallback"></div>
                        <?php endif; ?>
                    </div>

                    <div class="rp-parent-body">
                        <div>
                            <h3 class="rp-parent-title"><?= $h($parent['name']) ?></h3>
                            <span class="rp-parent-count"><?= number_format($totalCount) ?> محصول</span>

                        </div>
                        <span class="rp-parent-arrow">‹</span>
                    </div>


                </article>

            <?php endforeach; ?>

        </div>
        <div class="rp-panel-wrap">

            <?php foreach ($parentCategories as $index => $parent): ?>

                <?php
                $pid = (int)$parent['id'];
                $children = $childrenByParent[$pid] ?? [];
                ?>

                <div class="rp-panel" id="rp-panel-<?= $pid ?>" data-parent-id="<?= $pid ?>" role="tabpanel" aria-labelledby="rp-tab-<?= $pid ?>" aria-hidden="true" tabindex="0">

                    <div class="rp-panel-head">

                        <div>
                            <div class="rp-panel-title">
                                <div>
                                    <span><?= $h($parent['name']) ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="rp-panel-actions">
                            <div class="rp-view-toggle" role="group" aria-label="حالت نمایش">
                                <button type="button" class="rp-view-btn" data-view="linear" title="نمایش خطی">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                        <line x1="4" y1="7" x2="20" y2="7" />
                                        <line x1="4" y1="12" x2="20" y2="12" />
                                        <line x1="4" y1="17" x2="20" y2="17" />
                                    </svg>
                                </button>
                                <button type="button" class="rp-view-btn is-active" data-view="grid" title="نمایش شبکه‌ای">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="3" width="7" height="7" rx="1" />
                                        <rect x="14" y="3" width="7" height="7" rx="1" />
                                        <rect x="3" y="14" width="7" height="7" rx="1" />
                                        <rect x="14" y="14" width="7" height="7" rx="1" />
                                    </svg>
                                </button>
                            </div>
                            <a href="/products?cat=<?= $h($parent['slug']) ?>" class="rp-panel-all">
                                مشاهده همه <span>←</span>
                            </a>
                        </div>

                    </div>

                    <?php if ($children): ?>

                        <div class="rp-subs is-grid">

                            <?php foreach ($children as $child): ?>

                                <?php $childHasImage = !empty($child['image_path']); ?>

                                <a href="/products?cat=<?= $h($child['slug']) ?>" class="rp-sub">

                                    <div class="rp-sub-img">
                                        <?php if ($childHasImage): ?>
                                            <img src="<?= $h($child['image_path']) ?>" alt="<?= $h($child['name']) ?>" loading="lazy">
                                        <?php endif; ?>
                                    </div>

                                    <span class="rp-sub-name"><?= $h($child['name']) ?></span>
                                    <span class="rp-sub-count"><?= number_format((int)$child['product_count']) ?> محصول</span>
                                    <span class="rp-sub-arrow">‹</span>

                                </a>

                            <?php endforeach; ?>

                        </div>

                    <?php else: ?>

                        <div style="text-align:center;padding:24px;color:var(--rp-muted);font-size:.85rem;">
                            هنوز زیرمجموعه‌ای برای این دسته تعریف نشده.
                        </div>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

            <!-- پنل همه دسته‌ها — فعال پیش‌فرض -->
            <div class="rp-panel is-active" id="rp-panel-all" data-parent-id="all" role="tabpanel" aria-labelledby="rp-tab-all" aria-hidden="false" tabindex="0">

                <div class="rp-panel-head">
                    <div>
                        <div class="rp-panel-title">
                            <div>
                                <span>همه دسته‌ها</span>
                            </div>
                        </div>
                    </div>
                    <div class="rp-panel-actions">
                        <div class="rp-view-toggle" role="group" aria-label="حالت نمایش">
                            <button type="button" class="rp-view-btn" data-view="linear" title="نمایش خطی">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                    <line x1="4" y1="7" x2="20" y2="7" />
                                    <line x1="4" y1="12" x2="20" y2="12" />
                                    <line x1="4" y1="17" x2="20" y2="17" />
                                </svg>
                            </button>
                            <button type="button" class="rp-view-btn is-active" data-view="grid" title="نمایش شبکه‌ای">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="3" width="7" height="7" rx="1" />
                                    <rect x="14" y="3" width="7" height="7" rx="1" />
                                    <rect x="3" y="14" width="7" height="7" rx="1" />
                                    <rect x="14" y="14" width="7" height="7" rx="1" />
                                </svg>
                            </button>
                        </div>
                        <a href="/products" class="rp-panel-all">مشاهده همه <span>←</span></a>
                    </div>
                </div>

                <div class="rp-subs is-grid">
                    <?php foreach ($parentCategories as $parent): ?>
                        <?php foreach (($childrenByParent[(int)$parent['id']] ?? []) as $child): ?>
                            <a href="/products?cat=<?= $h($child['slug']) ?>" class="rp-sub">
                                <div class="rp-sub-img">
                                    <?php if (!empty($child['image_path'])): ?>
                                        <img src="<?= $h($child['image_path']) ?>" alt="<?= $h($child['name']) ?>" loading="lazy">
                                    <?php endif; ?>
                                </div>
                                <span class="rp-sub-name"><?= $h($child['name']) ?></span>
                                <span class="rp-sub-count"><?= number_format((int)$child['product_count']) ?> محصول</span>
                                <span class="rp-sub-arrow">‹</span>
                            </a>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </div>

            </div>
        </div>

</section>

<script src="/assets/js/categories-premium.js" defer></script>
<?php if (!empty($homepageBrands)): ?>
    <?php $brandGridMode = count($homepageBrands) <= 3; ?>

    <!-- برندهای رابطی — نمایش مینیمال و واکنش‌گرا -->
    <section
        class="r6-brand-showcase r6-brand-showcase--minimal <?= $brandGridMode ? 'is-grid' : '' ?>"
        aria-labelledby="r6BrandShowcaseTitle"
        data-r6-brand-showcase>
        <div class="r6-brand-showcase__head">
            <div class="r6-brand-showcase__heading">
                <h2 id="r6BrandShowcaseTitle">برندهای رابطی</h2>
            </div>
        </div>

        <!-- stage مستقل باعث می‌شود فلش‌ها همراه track و تصاویر حرکت نکنند -->
        <div class="r6-brand-showcase__stage">
            <div
                class="r6-brand-showcase__viewport"
                data-brand-viewport
                tabindex="0"
                aria-label="فهرست افقی برندها">
                <div class="r6-brand-showcase__track" data-brand-track>
                    <?php foreach ($homepageBrands as $brand): ?>
                        <?php
                        $brandSlug = (string)($brand['slug'] ?? '');
                        $brandName = trim((string)($brand['name_fa'] ?? ''));

                        if (
                            !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $brandSlug)
                            || $brandName === ''
                        ) {
                            continue;
                        }

                        $brandImage = trim((string)($brand['hero_image'] ?? ''));
                        ?>

                        <a class="r6-brand-showcase__card" href="/brands/<?= $h($brandSlug) ?>">
                            <span class="r6-brand-showcase__image" aria-hidden="true">
                                <?php if ($brandImage !== ''): ?>
                                    <img
                                        src="<?= $h($brandImage) ?>"
                                        alt=""
                                        width="320"
                                        height="400"
                                        loading="lazy"
                                        decoding="async">
                                <?php else: ?>
                                    <span class="r6-brand-showcase__fallback">
                                        <?= $h(mb_substr($brandName, 0, 1, 'UTF-8')) ?>
                                    </span>
                                <?php endif; ?>
                            </span>

                            <span class="r6-brand-showcase__name">
                                <?= $h($brandName) ?>
                            </span>

                            <span class="r6-brand-showcase__link">
                                مشاهده همه محصولات <span aria-hidden="true">←</span>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="r6-brand-showcase__controls" aria-label="کنترل نمایش برندها">
                <button
                    type="button"
                    class="r6-brand-showcase__arrow"
                    data-brand-prev
                    aria-label="حرکت به برندهای قبلی"
                    disabled>‹</button>

                <button
                    type="button"
                    class="r6-brand-showcase__arrow"
                    data-brand-next
                    aria-label="حرکت به برندهای بعدی"
                    disabled>›</button>
            </div>
        </div>
    </section>

    <?php if (!$brandGridMode): ?>
        <script src="/assets/js/brand-showcase.js?v=6" defer></script>
    <?php endif; ?>
<?php endif; ?>

<!-- ═══ ۲.۵ سفارش اختصاصی ═══ -->

<section class="r6-custom-section">

    <div class="r6-custom-inner">

        <div class="r6-custom-body">
            <span class="r6-custom-eyebrow">چرا خرید از رابطی؟</span>

            <h3>سفارش اختصاصی رابطی</h3>

            <p>
                تولید جوراب با طرح و نام اختصاصی برای مجموعه‌ها،
                فروشگاه‌ها و سازمان‌ها — از طراحی تا بسته‌بندی.
            </p>

            <div class="r6-custom-features">

                <span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 2a10 10 0 100 20c1.1 0 2-.9 2-2 0-.5-.2-.9-.5-1.3-.3-.3-.5-.8-.5-1.2 0-1.1.9-2 2-2h2.4c2.3 0 4.1-1.9 4.1-4.1C21.5 6.5 17.2 2 12 2z" />
                        <circle cx="6.5" cy="11.5" r="1.3" />
                        <circle cx="9.5" cy="7.5" r="1.3" />
                        <circle cx="14.5" cy="7.5" r="1.3" />
                        <circle cx="17.5" cy="11.5" r="1.3" />
                    </svg>
                    طراحی اختصاصی
                </span>

                <span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 9V3h12v6" />
                        <path d="M6 18H4a2 2 0 01-2-2v-4a2 2 0 012-2h16a2 2 0 012 2v4a2 2 0 01-2 2h-2" />
                        <rect x="6" y="14" width="12" height="8" rx="1" />
                        <path d="M10 18h4" />
                    </svg>
                    چاپ و بافت لوگو
                </span>

                <span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 16V8a2 2 0 00-1-1.7l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.7l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z" />
                        <path d="M3.3 7L12 12l8.7-5" />
                        <path d="M12 22V12" />
                    </svg>
                    بسته‌بندی اختصاصی
                </span>

                <span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M1 5h13v11H1z" />
                        <path d="M14 8h4l3 3v5h-7" />
                        <circle cx="5.5" cy="17" r="2" />
                        <circle cx="16.5" cy="17" r="2" />
                    </svg>
                    تحویل به‌موقع
                </span>

            </div>

            <a href="/custom-order" class="r6-custom-cta">
                ثبت سفارش اختصاصی <span>←</span>
            </a>

        </div>

        <div class="r6-custom-visual">
            <?php
            $customOrderImage = Setting::get('custom_order_image', '/Image/1.webp');
            ?>
            <img src="<?= $h(rabeti_thumb($customOrderImage, 680, 680)) ?>" srcset="<?= $h(rabeti_srcset($customOrderImage, 680, 680)) ?>" alt="سفارش اختصاصی رابطی" width="680" height="680" loading="lazy" decoding="async">
        </div>

    </div>

</section>

<?php
$renderHomeProducts = static function (array $homeProducts) use ($h, $numFa, $moneyFa, $userGroup, $userGroupName, $isCustomer, $groupCode): void {
?>
    <section class="prod-grid">
        <?php foreach ($homeProducts as $p): ?>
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
             * فقط مشتری واردشده با سطح برنزی/نقره‌ای/طلایی و تخفیف گروهی فعال،
             * دو ردیف «قیمت پایه» و «تخفیف سطح» را می‌بیند.
             * برای مهمان، مشتری عادی و تخفیف‌های غیرگروهی این دو ردیف ساخته نمی‌شوند.
             */
            $showGroupDiscount = (
                $isCustomer
                && in_array($groupCode, ['bronze', 'silver', 'gold'], true)
                && $hasGroupDiscount
                && $discountPercent > 0
            );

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
                        <img src="<?= $h(rabeti_thumb($p['img'], 400, 0)) ?>" srcset="<?= $h(rabeti_srcset($p['img'], 400, 0)) ?>" alt="<?= $h($cardProductName) ?>" loading="lazy" decoding="async">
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
                    <div class="prod-price<?= $showGroupDiscount ? ' has-group-discount' : ' no-discount' ?>"
                        data-price-box
                        data-show-group-discount="<?= $showGroupDiscount ? '1' : '0' ?>"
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
<?php }; ?>

<!-- ═══ ۳. پرفروش‌ها ═══ -->
<section class="r-section">
    <div class="r-sec-head">
        <div>
            <h2>پرفروش‌های این هفته</h2>
            <p>مدل‌هایی که بیشتر از همه سفارش داده می‌شوند.</p>
        </div>
        <a href="/products" class="r-sec-link">مشاهده همه ←</a>
    </div>


    <?php $renderHomeProducts($bestSellers); ?>

    <!-- ═══ ۴. تازه‌ها ═══ -->

    <section class="r6-newwrap">

        <div class="r6-new-head">

            <div>

                <span class="r6-eyebrow" id="new">
                    کالکشن تازه
                </span>


                <h2>
                    تازه‌های رابطی
                </h2>


                <p>
                    رنگ‌ها و بافت‌های تازه برای ویترین فصل جدید.
                </p>


                <a
                    href="/products?sort=new"
                    class="r-sec-link">

                    دیدن همه تازه‌ها ←

                </a>

            </div>

        </div>


        <?php $renderHomeProducts($newArrivals); ?>

    </section>

    <!-- ═══ ۶. گالری اینستاگرام ═══ -->

    <?php if (!empty($instagramPosts)): ?>

        <?php
        $igCount       = count($instagramPosts);
        $igUseCarousel = true;
        ?>
        <?php $assetVersion = '1016'; ?>

        <?php $pageCss[] = '/assets/css/instagram-gallery.css?v<?= $assetVersion ?> '; ?>

        <section class="r6-ig">
            <div class="r6-ig-inner">

                <div class="r6-ig-head">
                    <div class="r6-ig-head-l">
                        <span class="r6-ig-eyebrow">@tolidi_jorab_rabeti</span>
                        <h2>ما را در اینستاگرام دنبال کنید</h2>
                        <p>جدیدترین طرح‌ها و پشت صحنه‌ی کارگاه رابطی</p>
                    </div>
                    <a href="https://instagram.com/tolidi_jorab_rabeti" target="_blank" rel="noopener"
                        class="r6-ig-head-link">
                        مشاهده پیج <span>←</span>
                    </a>
                </div>

                <?php if ($igUseCarousel): ?>

                    <!-- ═══ Carousel ═══ -->
                    <div class="r6-ig-carousel" id="r6IgCarousel">
                        <div class="r6-ig-track" id="r6IgTrack">
                            <?php foreach ($instagramPosts as $post): ?>
                                <?php
                                $hasLink = !empty(trim((string)($post['link'] ?? '')));
                                $isVideo = (bool)preg_match('/\.(mp4|webm|mov)$/i', (string)$post['image_path']);
                                ?>
                                <a class="r6-ig-item"
                                    href="<?= $h($hasLink ? $post['link'] : $post['image_path']) ?>"
                                    <?= $hasLink ? 'target="_blank" rel="noopener"' : '' ?>
                                    data-has-link="<?= $hasLink ? '1' : '0' ?>"
                                    data-type="<?= $isVideo ? 'video' : 'image' ?>"
                                    data-src="<?= $h($post['image_path']) ?>"
                                    data-caption="<?= $h($post['caption'] ?? '') ?>">
                                    <?php if ($isVideo): ?>
                                        <video src="<?= $h($post['image_path']) ?>" muted playsinline preload="metadata"></video>
                                        <span class="r6-ig-video-icon"><svg viewBox="0 0 24 24" fill="currentColor">
                                                <polygon points="9 7 17 12 9 17 9 7" />
                                            </svg></span>
                                    <?php else: ?>
                                        <img src="<?= $h(rabeti_thumb($post['image_path'], 400, 400)) ?>" srcset="<?= $h(rabeti_srcset($post['image_path'], 400, 400)) ?>" alt="<?= $h($post['caption'] ?? 'رابطی') ?>" width="400" height="400" loading="lazy" decoding="async">
                                    <?php endif; ?>
                                    <div class="r6-ig-overlay">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                            <rect x="2" y="2" width="20" height="20" rx="5" />
                                            <circle cx="12" cy="12" r="4" />
                                            <circle cx="17.5" cy="6.5" r=".8" fill="currentColor" />
                                        </svg>
                                        <?php if (!empty($post['caption'])): ?><span><?= $h($post['caption']) ?></span><?php endif; ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <div class="r6-ig-nav-row">
                            <button type="button" class="r6-ig-nav prev" id="r6IgPrev" aria-label="قبلی">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M9 18l6-6-6-6" />
                                </svg>
                            </button>
                            <div class="r6-ig-dots" id="r6IgDots"></div>
                            <button type="button" class="r6-ig-nav next" id="r6IgNext" aria-label="بعدی">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M15 18l-6-6 6-6" />
                                </svg>
                            </button>
                        </div>
                    </div>

                <?php else: ?>

                    <!-- ═══ Grid ساده ═══ -->
                    <div class="r6-ig-grid">
                        <?php foreach ($instagramPosts as $post): ?>
                            <?php
                            $hasLink = !empty(trim((string)($post['link'] ?? '')));
                            $isVideo = (bool)preg_match('/\.(mp4|webm|mov)$/i', (string)$post['image_path']);
                            ?>
                            <a class="r6-ig-item"
                                href="<?= $h($hasLink ? $post['link'] : $post['image_path']) ?>"
                                <?= $hasLink ? 'target="_blank" rel="noopener"' : '' ?>
                                data-has-link="<?= $hasLink ? '1' : '0' ?>"
                                data-type="<?= $isVideo ? 'video' : 'image' ?>"
                                data-src="<?= $h($post['image_path']) ?>"
                                data-caption="<?= $h($post['caption'] ?? '') ?>">
                                <?php if ($isVideo): ?>
                                    <video src="<?= $h($post['image_path']) ?>" muted playsinline preload="metadata"></video>
                                    <span class="r6-ig-video-icon"><svg viewBox="0 0 24 24" fill="currentColor">
                                            <polygon points="9 7 17 12 9 17 9 7" />
                                        </svg></span>
                                <?php else: ?>
                                    <img src="<?= $h(rabeti_thumb($post['image_path'], 400, 400)) ?>" srcset="<?= $h(rabeti_srcset($post['image_path'], 400, 400)) ?>" alt="<?= $h($post['caption'] ?? 'رابطی') ?>" width="400" height="400" loading="lazy" decoding="async">
                                <?php endif; ?>
                                <div class="r6-ig-overlay">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="2" y="2" width="20" height="20" rx="5" />
                                        <circle cx="12" cy="12" r="4" />
                                        <circle cx="17.5" cy="6.5" r=".8" fill="currentColor" />
                                    </svg>
                                    <?php if (!empty($post['caption'])): ?><span><?= $h($post['caption']) ?></span><?php endif; ?>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>

                <?php endif; ?>

            </div>
        </section>

        <!-- ═══ Lightbox ═══ -->
        <div class="r6-ig-lightbox" id="r6IgLightbox" aria-hidden="true" inert role="dialog">
            <button type="button" class="r6-ig-lb-close" aria-label="بستن">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6L6 18M6 6l12 12" />
                </svg>
            </button>
            <div class="r6-ig-lb-stage">
                <img id="r6IgLbImg" src="" alt="">
                <video id="r6IgLbVid" src="" controls playsinline style="display:none;"></video>
            </div>
            <div class="r6-ig-lb-caption" id="r6IgLbCaption"></div>
        </div>

        <!-- ⭐ اسکریپت گالری به فایل خارجی منتقل شد + defer (کاهش TBT) -->

    <?php endif; ?>


    <!-- ═══ HERO SLIDER JS ═══ -->
    <!-- ⭐ به فایل خارجی منتقل شد + defer (کاهش TBT) -->
    <!-- ═══ استایل بج «در سبد» (اگر در CSS اصلی نبود) ═══ -->
    <style>
        .prod-card .in-cart-badge {
            display: none;
        }

        .prod-card.is-in-cart .in-cart-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            position: absolute;
            top: 8px;
            right: 8px;
            background: #6b4a2f;
            color: #fff;
            padding: 3px 8px;
            border-radius: 999px;
            font-size: .7rem;
            font-weight: 700;
            z-index: 2;
        }

        .prod-card.is-in-cart .in-cart-badge svg {
            width: 12px;
            height: 12px;
        }

        .prod-card .prod-img {
            position: relative;
        }
    </style>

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
            font-size: .78rem;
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

        /*
     * اگر تخفیف سطحی فعال نیست، دو ردیف قیمت پایه و نشان تخفیف
     * حتی در صورت ساخته‌شدن مجدد توسط اسکریپت قیمت/سبد، نمایش داده نمی‌شوند.
     * data-show-group-discount مستقل از تغییر کلاس‌ها توسط JavaScript است.
     */
        .prod-card .prod-price.no-discount,
        .prod-card .prod-price[data-show-group-discount="0"],
        .prod-price[data-show-group-discount="0"] {
            min-height: 0 !important;
            height: auto !important;
            gap: 0 !important;
            row-gap: 0 !important;
            grid-template-rows: auto !important;
        }

        .prod-card .prod-price[data-show-group-discount="0"] .prod-price-base,
        .prod-card .prod-price[data-show-group-discount="0"] .prod-price-badge,
        .prod-price[data-show-group-discount="0"] .prod-price-base,
        .prod-price[data-show-group-discount="0"] .prod-price-badge,
        .prod-card .prod-price .prod-price-base:empty,
        .prod-card .prod-price .prod-price-badge:empty,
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

        .prod-card .prod-price[data-show-group-discount="1"],
        .prod-price[data-show-group-discount="1"] {
            gap: 4px !important;
        }
    </style>

    <!-- ═══ HERO SLIDER JS (ایزوله و بدون تداخل) ═══ -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var hero = document.getElementById('r6Hero');
            if (!hero) return;

            var slides = Array.from(hero.querySelectorAll('.r6-hero-slide'));
            var dots = Array.from(hero.querySelectorAll('.r6-hero-dot'));
            var prevButton = hero.querySelector('.r6-hero-prev');
            var nextButton = hero.querySelector('.r6-hero-next');

            // اگر بنر بیشتر از یکی نبود، اسلایدر نیازی نیست
            if (slides.length <= 1) return;

            var current = 0;
            var timer = null;

            function showSlide(index) {
                current = (index + slides.length) % slides.length;

                slides.forEach(function(slide, i) {
                    var active = (i === current);
                    slide.classList.toggle('is-active', active);
                    slide.style.opacity = active ? '1' : '0';
                    slide.style.visibility = active ? 'visible' : 'hidden';
                    slide.style.pointerEvents = active ? 'auto' : 'none';
                    slide.style.zIndex = active ? '1' : '0';
                });

                dots.forEach(function(dot, i) {
                    dot.classList.toggle('is-active', i === current);
                });
            }

            function nextSlide() {
                showSlide(current + 1);
            }

            function prevSlide() {
                showSlide(current - 1);
            }

            function restartAutoPlay() {
                if (timer) clearInterval(timer);
                timer = setInterval(nextSlide, 5000);
            }

            // دکمه بعدی
            if (nextButton) {
                nextButton.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    nextSlide();
                    restartAutoPlay();
                });
            }

            // دکمه قبلی
            if (prevButton) {
                prevButton.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    prevSlide();
                    restartAutoPlay();
                });
            }

            // نقطه‌ها (Dots)
            dots.forEach(function(dot, index) {
                dot.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    showSlide(index);
                    restartAutoPlay();
                });
            });

            // توقف در هاور
            hero.addEventListener('mouseenter', function() {
                if (timer) clearInterval(timer);
            });
            hero.addEventListener('mouseleave', function() {
                restartAutoPlay();
            });

            // شروع
            showSlide(0);
            restartAutoPlay();
        });
    </script>
    <script src="/assets/js/product-cart.js?v=1016" defer></script>
    <script src="/assets/js/story-highlights.js?v=1016" defer></script>

    <section class="r6-home-magazine" aria-labelledby="r6HomeMagazineTitle">
        <div class="r6-home-magazine__heading">
            <div>
                <span class="magazine-kicker">RABETI KNOWLEDGE</span>
                <h2 id="r6HomeMagazineTitle">مجله رابطی</h2>
                <p>نگاهی کاربردی به دنیای جوراب، نخ و الیاف و تجربه حرفه‌ای تولید و فروش.</p>
            </div>
            <a class="r6-home-magazine__all" href="/magazine">همه مقاله‌ها <span aria-hidden="true">←</span></a>
        </div>
        <?php if (!empty($homepageMagazineArticles)): ?>
            <?php
            $magazineValid = array_values(array_filter($homepageMagazineArticles, function ($it) {
                return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string)($it['slug'] ?? ''));
            }));
            $magazineFeatured = $magazineValid[0] ?? null;
            $magazineRest = array_slice($magazineValid, 1);
            ?>
            <div class="r6-home-magazine__layout">
                <?php if ($magazineFeatured): ?>
                    <?php $fDate = !empty($magazineFeatured['published_at']) ? fa_digits(to_jalali($magazineFeatured['published_at'])) : ''; ?>
                    <article class="r6-home-magazine__featured">
                        <a class="r6-home-magazine__featured-image" href="/magazine/<?= $h($magazineFeatured['slug']) ?>">
                            <?php if (!empty($magazineFeatured['cover_image'])): ?>
                                <img src="<?= $h($magazineFeatured['cover_image']) ?>" alt="<?= $h($magazineFeatured['cover_alt'] ?: $magazineFeatured['title']) ?>" width="800" height="500" loading="lazy" decoding="async">
                            <?php else: ?>
                                <span class="r6-home-magazine__image-fallback" aria-hidden="true">مجله رابطی</span>
                            <?php endif; ?>
                        </a>
                        <div class="r6-home-magazine__featured-body">
                            <div class="r6-home-magazine__meta">
                                <?php if (!empty($magazineFeatured['category_name'])): ?><span><?= $h($magazineFeatured['category_name']) ?></span><?php endif; ?>
                                <?php if ($fDate !== ''): ?><time datetime="<?= $h(date('Y-m-d', strtotime($magazineFeatured['published_at']))) ?>"><?= $fDate ?></time><?php endif; ?>
                            </div>
                            <h3><a href="/magazine/<?= $h($magazineFeatured['slug']) ?>"><?= $h($magazineFeatured['title']) ?></a></h3>
                            <?php if (!empty($magazineFeatured['excerpt'])): ?>
                                <p><?= $h(mb_substr(trim(strip_tags((string)$magazineFeatured['excerpt'])), 0, 200, 'UTF-8')) ?></p>
                            <?php endif; ?>
                            <a class="r6-home-magazine__read" href="/magazine/<?= $h($magazineFeatured['slug']) ?>">مطالعه مقاله <span aria-hidden="true">←</span></a>
                        </div>
                    </article>
                <?php endif; ?>
                <?php if (!empty($magazineRest)): ?>
                    <div class="r6-home-magazine__side" role="list">
                        <?php foreach ($magazineRest as $magazineItem): ?>
                            <?php $mDate = !empty($magazineItem['published_at']) ? fa_digits(to_jalali($magazineItem['published_at'])) : ''; ?>
                            <article class="r6-home-magazine__mini" role="listitem">
                                <a class="r6-home-magazine__mini-image" href="/magazine/<?= $h($magazineItem['slug']) ?>" aria-hidden="true" tabindex="-1">
                                    <?php if (!empty($magazineItem['cover_image'])): ?>
                                        <img src="<?= $h($magazineItem['cover_image']) ?>" alt="" width="200" height="200" loading="lazy" decoding="async">
                                    <?php else: ?>
                                        <span class="r6-home-magazine__image-fallback" aria-hidden="true">ر</span>
                                    <?php endif; ?>
                                </a>
                                <div class="r6-home-magazine__mini-body">
                                    <div class="r6-home-magazine__meta">
                                        <?php if (!empty($magazineItem['category_name'])): ?><span><?= $h($magazineItem['category_name']) ?></span><?php endif; ?>
                                        <?php if ($mDate !== ''): ?><time datetime="<?= $h(date('Y-m-d', strtotime($magazineItem['published_at']))) ?>"><?= $mDate ?></time><?php endif; ?>
                                    </div>
                                    <h3><a href="/magazine/<?= $h($magazineItem['slug']) ?>"><?= $h($magazineItem['title']) ?></a></h3>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="r6-home-magazine__empty">
                <p>به‌زودی تازه‌ترین مقاله‌ها و آموزش‌های تخصصی رابطی در این بخش منتشر می‌شوند.</p>
                <a href="/magazine">ورود به مجله رابطی</a>
            </div>
        <?php endif; ?>
    </section>
    <?php
    $content = ob_get_clean();

    require ROOT_PATH . '/views/layouts/main.php';

    ?>