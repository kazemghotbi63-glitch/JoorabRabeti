<?php
/* ════ RABETI-LAYOUT | v5 ════ */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
require_once ROOT_PATH . '/config/settings.php';
require_once ROOT_PATH . '/app/services/PricingService.php';

$isAdmin    = is_admin_logged_in();
$isCustomer = is_customer_logged_in();
$isLoggedIn = $isAdmin || $isCustomer;
$isProductDetailPage = !empty($pageProductCompactLayout);

$siteUrl = 'https://joorabrabeti.ir';
$siteUrl = rtrim($siteUrl, '/');

$siteLogo       = Setting::get('site_logo', '/Image/logo3.jpg');
$siteFavicon    = Setting::get('site_favicon', '/Image/logo3.jpg');
$ogDefaultImage = Setting::get('og_default_image', '/Image/logo3.jpg');

/* ─── پیام‌های نوار اعلان از دیتابیس ─── */
$announcementMessages = [];
$announcementEnabled = Setting::getBool('site_announce_enabled', true);
$announcementInterval = Setting::getInt('site_announce_interval_ms', 5000);
$announcementInterval = in_array($announcementInterval, [3000, 5000, 7000, 10000], true) ? $announcementInterval : 5000;
if (!$isProductDetailPage && $announcementEnabled) {
    try {
        $announcementMessages = db()->query(
            "SELECT id, message, icon, link_url
             FROM announcement_messages
             WHERE is_active = 1
               AND (starts_at IS NULL OR starts_at <= NOW())
               AND (ends_at IS NULL OR ends_at >= NOW())
             ORDER BY sort_order ASC, id ASC
             LIMIT 12"
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Until Migration 072 is installed, fail closed: do not show stale hard-coded promotions.
        error_log('Rabeti announcement bar: ' . $e->getMessage());
        $announcementMessages = [];
    }
}
$announcementIconMap = [
    'sparkles' => '✦',
    'truck' => '🚚',
    'tag' => '٪',
    'gift' => '🎁',
    'info' => 'i',
];

/* ─── ابزارهای امن متادیتا ─── */
$escapeHtml = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$toAbsoluteUrl = static function ($url) use ($siteUrl): string {
    $url = trim((string)$url);
    if ($url === '') {
        return $siteUrl . '/Image/logo3.jpg';
    }
    if (preg_match('~^https?://~i', $url)) {
        return $url;
    }
    return $siteUrl . '/' . ltrim($url, '/');
};

/* ─── عنوان و توضیحات اختصاصی هر صفحه ───
 * در فایل هر صفحه، پیش از include کردن این layout می‌توان این متغیرها را تعیین کرد:
 * $pageTitle، $pageDescription، $pageCanonical، $pageOgImage
 */
$pageTitle = trim((string)($pageTitle ?? ''));
if ($pageTitle === '') {
    $pageTitle = 'جوراب رابطی | تولیدکننده و فروش عمده جوراب';
}

$pageDescription = trim((string)($pageDescription ?? ''));
if ($pageDescription === '') {
    $pageDescription = 'جوراب رابطی، تولیدکننده و عرضه‌کننده انواع جوراب مردانه، زنانه و بچگانه. خرید عمده جوراب با قیمت تولیدی، تضمین کیفیت و سفارش مستقیم از کارخانه.';
}

/*
 * به‌صورت پیش‌فرض پارامترهای رهگیری و فیلتر از canonical حذف می‌شوند.
 * اگر صفحه‌بندی یا صفحه‌ای با محتوای مستقل دارید، مقدار $pageCanonical را
 * در کنترلر همان صفحه، قبل از بارگذاری layout، صریحاً تعیین کنید.
 */
$requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
$requestPath = parse_url($requestUri, PHP_URL_PATH);
$requestPath = is_string($requestPath) && $requestPath !== '' ? $requestPath : '/';
if ($requestPath[0] !== '/') {
    $requestPath = '/' . $requestPath;
}
/* آمار بازدید عمومی؛ بدون ثبت IP، موبایل یا اطلاعات شخصی */
if (!$isAdmin && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    try {
        require_once ROOT_PATH . '/app/services/SiteAnalyticsService.php';
        SiteAnalyticsService::recordPageView(db(), $requestPath, $_GET, $_SERVER);
    } catch (Throwable $analyticsError) {
        error_log('Rabeti site analytics: ' . $analyticsError->getMessage());
    }
}

$canonicalUrl = trim((string)($pageCanonical ?? ''));
if ($canonicalUrl === '') {
    // پارامترهای رهگیری/مرتب‌سازی/فیلتر به‌صورت پیش‌فرض وارد canonical نمی‌شوند.
    // شماره صفحه حفظ می‌شود تا صفحات صفحه‌بندی‌شده ناخواسته همگی canonical یکسان نگیرند.
    $canonicalQuery = '';
    $pageNumber = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
    if ($pageNumber === null || $pageNumber === false) {
        $pageNumber = isset($_GET['page']) && is_scalar($_GET['page'])
            ? filter_var((string)$_GET['page'], FILTER_VALIDATE_INT)
            : false;
    }
    if (is_int($pageNumber) && $pageNumber > 1) {
        $canonicalQuery = '?page=' . $pageNumber;
    }
    $canonicalUrl = $siteUrl . $requestPath . $canonicalQuery;
} elseif (!preg_match('~^https?://~i', $canonicalUrl)) {
    $canonicalUrl = $siteUrl . '/' . ltrim($canonicalUrl, '/');
}

$ogImageUrl = $toAbsoluteUrl($pageOgImage ?? $ogDefaultImage);

$userName = $isAdmin
    ? ($_SESSION['admin_name'] ?? 'مدیر')
    : ($_SESSION['customer_name'] ?? 'کاربر');

/* ─── گروه مشتری — فقط یک بار محاسبه می‌شود ─── */
$groupName  = null;
$groupClass = null;

if ($isCustomer && class_exists('PricingService')) {
    $groupData = PricingService::getGroup(db(), current_user_group());
    if ($groupData) {
        $groupName  = $groupData['name'];
        $groupClass = 'is-' . strtolower((string)current_user_group()); // is-gold / is-silver / is-bronze  
    }
}

/* ─── شمارنده سبک سبد خرید؛ جزئیات مبلغ از API همگام می‌شود ─── */
$cartCount = 0;
$cartProductCount = 0;
$cartSubtotal = 0; // Initial placeholder; desktop cart is hydrated from /api/cart.
$customerId = $isCustomer ? (int)($_SESSION['customer_id'] ?? 0) : 0;
if ($customerId > 0) {
    try {
        $stmt = db()->prepare("
            SELECT COALESCE(SUM(ci.qty), 0) AS item_count, COUNT(*) AS product_count
            FROM cart_items AS ci
            INNER JOIN carts AS c ON c.id = ci.cart_id
            WHERE c.user_id = ? AND c.status = 'active'
        ");
        $stmt->execute([$customerId]);
        $cartMeta = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $cartCount = max(0, (int)($cartMeta['item_count'] ?? 0));
        $cartProductCount = max(0, (int)($cartMeta['product_count'] ?? 0));
    } catch (Throwable $e) {
        error_log('Rabeti layout cart count: ' . $e->getMessage());
    }
} elseif (!$isAdmin && !empty($_SESSION['guest_cart']) && is_array($_SESSION['guest_cart'])) {
    $guestCart = $_SESSION['guest_cart'];
    foreach ($guestCart as $guestProductId => $guestQty) {
        if ((int)$guestProductId > 0 && (int)$guestQty > 0) {
            $cartCount += (int)$guestQty;
            $cartProductCount++;
        }
    }
}

$layoutPageName = basename($_SERVER['PHP_SELF'] ?? '');
$showDesktopCart = !$isProductDetailPage && !$isAdmin && !in_array($layoutPageName, [
    'cart.php',
    'checkout.php',
    'payment.php',
    'callback.php'
], true);

$formatCartFa = static function ($value): string {
    return strtr(number_format((float)$value), [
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
        ',' => '٬'
    ]);
};

$headerSearchValue = (isset($_GET['q']) && is_scalar($_GET['q']))
    ? trim((string)$_GET['q'])
    : '';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

    <!-- ═══ SEO: متادیتای اختصاصی صفحه ═══ -->
    <title><?= $escapeHtml($pageTitle) ?></title>
    <meta name="description" content="<?= $escapeHtml($pageDescription) ?>">
    <meta name="author" content="RABETI">
    <meta name="theme-color" content="#004f53">
    <meta name="robots" content="<?= $escapeHtml($pageRobots ?? 'index,follow,max-image-preview:large') ?>">
    <link rel="canonical" href="<?= $escapeHtml($canonicalUrl) ?>">

    <!-- ═══ Open Graph ═══ -->
    <meta property="og:type" content="<?= $escapeHtml($ogType ?? 'website') ?>">
    <meta property="og:site_name" content="رابطی">
    <meta property="og:title" content="<?= $escapeHtml($pageTitle) ?>">
    <meta property="og:description" content="<?= $escapeHtml($pageDescription) ?>">
    <meta property="og:locale" content="fa_IR">
    <meta property="og:url" content="<?= $escapeHtml($canonicalUrl) ?>">
    <meta property="og:image" content="<?= $escapeHtml($ogImageUrl) ?>">
    <meta property="og:image:alt" content="<?= $escapeHtml($pageTitle) ?>">

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $escapeHtml($pageTitle) ?>">
    <meta name="twitter:description" content="<?= $escapeHtml($pageDescription) ?>">
    <meta name="twitter:image" content="<?= $escapeHtml($ogImageUrl) ?>">
    <meta name="twitter:image:alt" content="<?= $escapeHtml($pageTitle) ?>">

    <!-- ═══ Favicon & Icons ═══ -->
    <link rel="icon" href="<?= htmlspecialchars($siteFavicon, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="shortcut icon" href="<?= htmlspecialchars($siteFavicon, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars($siteFavicon, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="mask-icon" href="<?= htmlspecialchars($siteFavicon, ENT_QUOTES, 'UTF-8') ?>" color="#004f53">

    <?php
    // CSS cache-busting is derived from the deployed file, not manually maintained counters.
    $cssAssetUrl = static function (string $href): string {
        $parts = parse_url($href);
        if (!is_array($parts)) {
            return $href;
        }

        $path = (string)($parts['path'] ?? '');
        if (!str_starts_with($path, '/assets/css/')) {
            return $href;
        }

        $publicRoot = defined('PUBLIC_PATH') ? PUBLIC_PATH : ROOT_PATH . '/public';
        $filePath = rtrim($publicRoot, '/\\') . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
        clearstatcache(true, $filePath);
        if (!is_file($filePath)) {
            return $href;
        }

        $query = [];
        if (!empty($parts['query'])) {
            parse_str((string)$parts['query'], $query);
        }

        $query['v'] = (string)filemtime($filePath) . '-' . (string)filesize($filePath);
        return $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    };

    // نسخه JavaScript شناور سبد خرید؛ CSS با filemtime نسخه‌بندی می‌شود.
    $assetVersion = '1021';
    ?>

    <?php if ($isProductDetailPage): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($cssAssetUrl('/assets/css/product-page.css'), ENT_QUOTES, 'UTF-8') ?>">
    <?php else: ?>

        <link rel="stylesheet" href="<?= htmlspecialchars($cssAssetUrl('/assets/css/core.min.css'), ENT_QUOTES, 'UTF-8') ?>">
        <link rel="stylesheet" href="<?= htmlspecialchars($cssAssetUrl('/assets/css/header-search.css'), ENT_QUOTES, 'UTF-8') ?>">
        <link rel="stylesheet" href="<?= htmlspecialchars($cssAssetUrl('/assets/css/search-autocomplete.css'), ENT_QUOTES, 'UTF-8') ?>">
        <link rel="stylesheet" href="<?= htmlspecialchars($cssAssetUrl('/assets/css/storefront-elite.css'), ENT_QUOTES, 'UTF-8') ?>">
        <?php if ($showDesktopCart): ?>
            <link rel="stylesheet" href="<?= htmlspecialchars($cssAssetUrl('/assets/css/desktop-cart-float.css'), ENT_QUOTES, 'UTF-8') ?>">
            <script src="/assets/js/desktop-cart-float.js?v=<?= $assetVersion ?>" defer></script>
        <?php endif; ?>
        <?php
        // لود CSS اختصاصی صفحه تماس و درباره ما (فقط در همین دو صفحه)
        $__currentPage = basename($_SERVER['PHP_SELF'] ?? '');
        if (in_array($__currentPage, ['contact.php', 'about.php'], true)): ?>
            <link rel="stylesheet" href="<?= htmlspecialchars($cssAssetUrl('/assets/css/contact-about.css'), ENT_QUOTES, 'UTF-8') ?>">
        <?php endif; ?>
    <?php endif; ?>

    <?php foreach (($pageCss ?? []) as $pc): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($cssAssetUrl((string)$pc), ENT_QUOTES, 'UTF-8') ?>">
    <?php endforeach; ?>

    <?php if (!$isProductDetailPage): ?>
        <style
            id="r6-header-account-refinement">
            .r6-header-account {
                display: inline-flex !important;
                align-items: center;
                gap: 9px;
                white-space: nowrap;
            }

            .r6-header-account .header-account-name {
                display: inline-flex;
                align-items: center;
                color: inherit;
                text-decoration: none;
                font-weight: 700;
                cursor: pointer;
                transition: color .18s ease;
            }

            .r6-header-account .header-account-name:hover {
                color: #9a6a43;
            }

            .r6-header-logout {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 4px;
                min-width: 46px;
                height: 29px;
                padding: 0 8px;
                box-sizing: border-box;
                border: 1px solid rgba(154, 106, 67, .22);
                border-radius: 8px;
                background: #f8f3ec;
                color: #80583e;
                font-size: 11px;
                font-weight: 600;
                line-height: 1;
                text-decoration: none;
                transition: background .18s ease, border-color .18s ease, color .18s ease;
            }

            .r6-header-logout:hover {
                background: #efe4d7;
                border-color: rgba(154, 106, 67, .42);
                color: #5f3d2c;
            }

            .r6-header-logout svg {
                display: block;
                width: 13px;
                height: 13px;
                fill: none;
                stroke: currentColor;
                stroke-width: 1.8;
                stroke-linecap: round;
                stroke-linejoin: round;
            }

            @media (max-width: 760px) {
                .r6-header-account {
                    gap: 6px;
                }

                .r6-header-logout {
                    min-width: 42px;
                    height: 27px;
                    padding: 0 6px;
                    font-size: 10px;
                }
            }
        </style>
    <?php endif; ?>

    <?php

    if (!empty($heroPreloadUrl) && is_string($heroPreloadUrl)) {
        $safeHeroPreloadUrl = trim($heroPreloadUrl);
        if (
            $safeHeroPreloadUrl !== ''
            && (str_starts_with($safeHeroPreloadUrl, '/') || preg_match('~^https://~i', $safeHeroPreloadUrl))
        ) {
            printf(
                '<link rel="preload" as="image" fetchpriority="high" href="%s">' . "\n",
                $escapeHtml($safeHeroPreloadUrl)
            );
        }
    }
    ?>

    <?php if (!$isProductDetailPage): ?>
        <style>
            .r6-announce {
                position: relative;
                z-index: 30;
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 43px;
                padding: 7px 48px;
                overflow: hidden;
                color: #fff;
                background: #4a2c1a;
                border-bottom: 1px solid rgba(80, 66, 36, 0.72);
                box-shadow: 0 3px 14px rgba(104, 50, 37, 0.12);
                box-sizing: border-box;
            }

            .r6-announce::before {
                content: "";
                position: absolute;
                inset: 0 auto 0 0;
                width: 3px;
                background: linear-gradient(180deg, #f3e4bd, #b99553, #f3e4bd);
            }

            .r6-announce-track {
                position: relative;
                width: min(100%, 1100px);
                min-height: 26px;
                display: flex;
                align-items: center;
                justify-content: center;
            }

            .r6-announce-item {
                position: absolute;
                inset: 0;
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 10px;
                width: 100%;
                color: #fff;
                font-size: 12px;
                font-weight: 700;
                line-height: 1.8;
                text-align: center;
                text-decoration: none;
                opacity: 0;
                visibility: hidden;
                transform: translateY(7px);
                transition: opacity .32s ease, transform .32s ease, visibility .32s;
                pointer-events: none;
            }

            .r6-announce-item.is-active {
                position: relative;
                opacity: 1;
                visibility: visible;
                transform: translateY(0);
                pointer-events: auto;
            }

            .r6-announce-icon {
                flex: 0 0 auto;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 23px;
                height: 23px;
                border: 1px solid rgba(235, 213, 165, .5);
                border-radius: 50%;
                color: #f0d9a3;
                font-size: 13px;
            }

            .r6-announce-text {
                color: #fff;
            }

            .r6-announce-item:hover .r6-announce-text {
                color: #f2dfb5;
            }

            .r6-announce-control {
                position: absolute;
                top: 50%;
                z-index: 2;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 26px;
                height: 26px;
                padding: 0;
                border: 1px solid rgba(235, 213, 165, .25);
                border-radius: 50%;
                color: #f2dfb5;
                background: rgba(255, 255, 255, .06);
                font: inherit;
                font-size: 17px;
                cursor: pointer;
                transform: translateY(-50%);
            }

            .r6-announce-control:hover {
                background: rgba(255, 255, 255, .14);
            }

            .r6-announce-prev {
                right: 12px;
            }

            .r6-announce-next {
                left: 12px;
            }

            .r6-announce-count {
                position: absolute;
                left: 48px;
                top: 50%;
                color: rgba(245, 229, 194, .72);
                font-size: 9px;
                direction: ltr;
                transform: translateY(-50%);
            }

            @media (max-width: 600px) {
                .r6-announce {
                    min-height: 42px;
                    padding: 6px 38px;
                }

                .r6-announce-item {
                    gap: 7px;
                    font-size: 10px;
                    line-height: 1.65;
                }

                .r6-announce-icon {
                    width: 20px;
                    height: 20px;
                    font-size: 11px;
                }

                .r6-announce-control {
                    width: 23px;
                    height: 23px;
                    font-size: 15px;
                }

                .r6-announce-prev {
                    right: 7px;
                }

                .r6-announce-next {
                    left: 7px;
                }

                .r6-announce-count {
                    display: none;
                }
            }

            @media (prefers-reduced-motion: reduce) {
                .r6-announce-item {
                    transition: none;
                    transform: none;
                }
            }
        </style>
    <?php endif; ?>
</head>

<body class="<?= $isProductDetailPage ? 'pd-page-body' : 'app-body ' . (basename($_SERVER['PHP_SELF'] ?? '') === 'products.php' ? 'is-products-page' : '') . (($showDesktopCart && $cartProductCount > 0) ? ' has-mobile-cart-total' : '') ?>">
    <?php if ($isProductDetailPage): ?>
        <a class="pd-skip-link" href="#mainContent">رفتن به محتوای اصلی</a>
        <div class="pd-topline"><span class="pd-topline-mark" aria-hidden="true">✦</span>تضمین کیفیت و اصالت کالا</div>
        <header class="pd-header">
            <div class="pd-header-inner">
                <a href="/" class="pd-brand" aria-label="رابطی، صفحه اصلی"><span>رابطی</span><small>RABETI</small></a>
                <nav class="pd-nav" aria-label="منوی اصلی">
                    <a href="/products">محصولات</a>
                    <a href="/smart-cart">سفارش هوشمند</a>
                    <a href="/account-orders">سفارشات من</a>
                    <a href="/magazine">مجله رابطی</a>
                </nav>
                <div class="pd-header-actions">
                    <a href="/cart" class="pd-cart-link" aria-label="سبد خرید">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M3 3h2l2.4 12.4A2 2 0 009.4 17H18a2 2 0 002-1.6L21.5 8H7"></path>
                            <circle cx="9" cy="20" r="1.4"></circle>
                            <circle cx="18" cy="20" r="1.4"></circle>
                        </svg>
                        <span class="pd-cart-count" id="cartBadge" <?= $cartCount ? '' : 'style="display:none;"' ?>><?= $cartCount ?></span>
                    </a>
                    <?php if ($isAdmin): ?>
                        <a href="/admin" class="pd-account-link">پنل مدیریت</a>
                        <a href="/admin/logout?t=<?= urlencode(logout_token()) ?>" class="pd-logout-link">خروج</a>
                    <?php elseif ($isCustomer): ?>
                        <a href="/account/profile" class="pd-account-link"><?= $escapeHtml($userName) ?></a>
                        <a href="/api/logout?t=<?= urlencode(logout_token()) ?>" class="pd-logout-link">خروج</a>
                    <?php else: ?>
                        <button type="button" class="pd-login-button" data-pd-auth-open="login">ورود / ثبت‌نام</button>
                    <?php endif; ?>
                </div>
            </div>
        </header>
        <main class="pd-page-shell" id="mainContent" tabindex="-1"><?= $content ?? '' ?></main>
        <div id="toast" class="pd-toast" role="status" aria-live="polite"></div>
        <?php if (!$isLoggedIn): ?>
            <div class="pd-auth-overlay" id="pdAuthModal" hidden>
                <section class="pd-auth-modal" role="dialog" aria-modal="true" aria-labelledby="pdAuthTitle">
                    <button type="button" class="pd-auth-close" data-pd-auth-close aria-label="بستن">×</button>
                    <h2 class="pd-auth-title" id="pdAuthTitle">ورود به رابطی</h2>
                    <div class="pd-auth-tabs">
                        <button type="button" class="is-active" data-pd-auth-tab="login">ورود</button>
                        <button type="button" data-pd-auth-tab="register">ثبت‌نام</button>
                    </div>
                    <form id="pdLoginForm" class="pd-auth-form" method="post" action="/api/login" novalidate>
                        <label>شماره موبایل<input type="tel" name="mobile" inputmode="numeric" autocomplete="tel" maxlength="11" placeholder="09121234567" required></label>
                        <label>رمز عبور<input type="password" name="password" inputmode="numeric" autocomplete="current-password" minlength="4" required></label>
                        <p class="pd-auth-error" data-pd-auth-error></p>
                        <button type="submit" class="pd-auth-submit">ورود</button>
                    </form>
                    <form id="pdRegisterForm" class="pd-auth-form" method="post" action="/api/register" novalidate hidden>
                        <label>نام و نام خانوادگی<input type="text" name="full_name" autocomplete="name" required></label>
                        <label>نام فروشگاه (اختیاری)<input type="text" name="company_name" autocomplete="organization"></label>
                        <label>شماره موبایل<input type="tel" name="mobile" inputmode="numeric" autocomplete="tel" maxlength="11" placeholder="09121234567" required></label>
                        <label>رمز عبور<input type="password" name="password" inputmode="numeric" minlength="4" required></label>
                        <label>تکرار رمز عبور<input type="password" name="password2" inputmode="numeric" minlength="4" required></label>
                        <p class="pd-auth-error" data-pd-auth-error></p>
                        <button type="submit" class="pd-auth-submit">ایجاد حساب</button>
                    </form>
                </section>
            </div>
        <?php endif; ?>
        <script src="/assets/js/product-page.js?v=3" defer></script>
    <?php else: ?>
        <a class="rabeti-skip-link" href="#mainContent">رفتن به محتوای اصلی</a>
        <!-- ══════════ نوار اعلان هوشمند؛ محتوای آن از دیتابیس خوانده می‌شود ══════════ -->
        <?php if (!empty($announcementMessages)): ?>
            <div class="r6-announce" data-r6-announcement data-interval="<?= (int)$announcementInterval ?>"
                role="region" aria-label="اعلان‌های فروشگاه" aria-live="polite" aria-atomic="true">
                <div class="r6-announce-track">
                    <?php foreach ($announcementMessages as $announcementIndex => $announcement): ?>
                        <?php
                        $announcementIcon = $announcementIconMap[(string)($announcement['icon'] ?? '')] ?? '✦';
                        $announcementLink = trim((string)($announcement['link_url'] ?? ''));
                        if ($announcementLink !== '') {
                            $linkParts = parse_url($announcementLink);
                            $isLocalLink = str_starts_with($announcementLink, '/') &&
                                !str_starts_with($announcementLink, '//') &&
                                !str_contains($announcementLink, chr(92));
                            $isHttpsLink = is_array($linkParts) &&
                                strtolower((string)($linkParts['scheme'] ?? '')) === 'https' &&
                                !empty($linkParts['host']) &&
                                empty($linkParts['user']) &&
                                empty($linkParts['pass']);
                            if (!$isLocalLink && !$isHttpsLink) $announcementLink = '';
                        }
                        $announcementTag = $announcementLink !== '' ? 'a' : 'span';
                        ?>
                        <<?= $announcementTag ?>
                            class="r6-announce-item<?= $announcementIndex === 0 ? ' is-active' : '' ?>"
                            <?= $announcementLink !== '' ? 'href="' . $escapeHtml($announcementLink) . '"' : '' ?>
                            <?= $announcementIndex === 0 ? '' : 'aria-hidden="true" inert' ?>>
                            <span class="r6-announce-icon" aria-hidden="true"><?= $escapeHtml($announcementIcon) ?></span>
                            <span class="r6-announce-text"><?= $escapeHtml($announcement['message']) ?></span>
                        </<?= $announcementTag ?>>
                    <?php endforeach; ?>
                </div>
                <?php if (count($announcementMessages) > 1): ?>
                    <button type="button" class="r6-announce-control r6-announce-prev" data-announce-prev aria-label="اعلان قبلی">‹</button>
                    <button type="button" class="r6-announce-control r6-announce-next" data-announce-next aria-label="اعلان بعدی">›</button>
                    <span class="r6-announce-count" data-announce-count>1 / <?= count($announcementMessages) ?></span>
                <?php endif; ?>
            </div>
            <?php if (count($announcementMessages) > 1): ?>
                <script>
                    (function() {
                        const bar = document.querySelector('[data-r6-announcement]');
                        if (!bar) return;
                        const items = Array.from(bar.querySelectorAll('.r6-announce-item'));
                        if (items.length < 2) return;

                        const counter = bar.querySelector('[data-announce-count]');
                        const delay = Math.max(3000, Math.min(10000, Number(bar.dataset.interval) || 5000));
                        const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                        let active = 0;
                        let timer = null;
                        let paused = false;

                        function show(next) {
                            items[active].classList.remove('is-active');
                            items[active].setAttribute('aria-hidden', 'true');
                            items[active].setAttribute('inert', '');
                            active = (next + items.length) % items.length;
                            items[active].removeAttribute('inert');
                            items[active].setAttribute('aria-hidden', 'false');
                            window.requestAnimationFrame(() => items[active].classList.add('is-active'));
                            if (counter) counter.textContent = (active + 1) + ' / ' + items.length;
                        }

                        function stop() {
                            if (timer !== null) window.clearInterval(timer);
                            timer = null;
                        }

                        function start() {
                            stop();
                            if (!paused && !reducedMotion && !document.hidden) {
                                timer = window.setInterval(() => show(active + 1), delay);
                            }
                        }

                        bar.addEventListener('mouseenter', () => {
                            paused = true;
                            stop();
                        });
                        bar.addEventListener('mouseleave', () => {
                            paused = false;
                            start();
                        });
                        bar.addEventListener('focusin', () => {
                            paused = true;
                            stop();
                        });
                        bar.addEventListener('focusout', event => {
                            if (!bar.contains(event.relatedTarget)) {
                                paused = false;
                                start();
                            }
                        });
                        document.addEventListener('visibilitychange', start);
                        bar.querySelector('[data-announce-prev]')?.addEventListener('click', () => {
                            show(active - 1);
                            start();
                        });
                        bar.querySelector('[data-announce-next]')?.addEventListener('click', () => {
                            show(active + 1);
                            start();
                        });
                        start();
                    })();
                </script>
            <?php endif; ?>
        <?php endif; ?>

        <!-- ══════════ هدر ══════════ -->

        <header
            class="header"
            id="siteHeader">

            <div class="header-inner">

                <div class="header-right">

                    <button
                        type="button"
                        class="hamburger"
                        id="menuBtn"
                        aria-label="باز کردن منو">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>

                    <a
                        href="/"
                        class="brand r6-brand">
                        <span class="r6-logo">رابطی</span>
                        <span class="r6-logo-en">RABETI</span>
                    </a>

                </div>
                <?php if (!$isAdmin): ?>
                    <nav class="r6-desktop-nav" aria-label="منوی اصلی">
                        <a href="/products">محصولات</a>
                        <a href="/smart-cart">سفارش هوشمند</a>
                        <a href="/account-orders">سفارشات من</a>
                        <a href="/magazine">مجله رابطی</a>
                    </nav>
                <?php endif; ?>

                <form class="r6-header-search" action="/products" method="get" role="search" aria-label="جستجوی محصولات رابطی">
                    <label class="r6-header-search-sr" for="r6HeaderSearchInput">جستجوی محصول، برند، کد کالا یا دسته‌بندی</label>
                    <div class="r6-header-search-field">
                        <svg class="r6-header-search-icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                            <circle cx="10.8" cy="10.8" r="6.8"></circle>
                            <path d="m16 16 4.2 4.2"></path>
                        </svg>
                        <input
                            id="r6HeaderSearchInput"
                            type="search"
                            name="q"
                            value="<?= $escapeHtml($headerSearchValue) ?>"
                            placeholder="جستجوی محصول، برند یا دسته‌بندی..."
                            autocomplete="off"
                            enterkeyhint="search"
                            maxlength="80"
                            spellcheck="false"
                            aria-label="جستجوی محصول، برند یا دسته‌بندی"
                            required>
                        <button class="r6-header-search-submit" type="submit" aria-label="جستجو در محصولات">
                            <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                <circle cx="10.8" cy="10.8" r="6.8"></circle>
                                <path d="m16 16 4.2 4.2"></path>
                            </svg>
                            <span>جستجو</span>
                        </button>
                    </div>
                </form>



                <div class="header-left">
                    <a href="/cart" class="header-action-btn" title="سبد خرید" aria-label="سبد خرید">
                        <svg
                            width="19"
                            height="19"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M6 7V6a6 6 0 1112 0v1h2.2l1.4 12.6A2 2 0 0119.6 22H4.4a2 2 0 01-2-2.4L3.8 7H6zm2 0h8V6a4 4 0 10-8 0v1z" />
                        </svg>

                        <span class="badge" id="cartBadge" <?= $cartCount ? '' : 'style="display:none;"' ?>><?= $cartCount ?></span>

                    </a>
                    <div class="header-account">
                        <?php if ($isAdmin): ?>
                            <a href="/admin" class="header-account-btn">پنل مدیریت</a>
                        <?php elseif ($isCustomer): ?>
                            <div class="header-user-vip r6-header-account">
                                <a href="/account/profile" class="header-account-name" aria-label="مشاهده پروفایل <?= $escapeHtml($userName) ?>">
                                    <?= $escapeHtml($userName) ?>
                                </a>
                                <a href="/api/logout?t=<?= urlencode(logout_token()) ?>" class="r6-header-logout" title="خروج از حساب" aria-label="خروج از حساب">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                        <path d="M10 17l5-5-5-5M15 12H3M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7" />
                                    </svg>
                                    <span>خروج</span>
                                </a>
                            </div>
                        <?php else: ?>
                            <button type="button" class="r-btn r-btn-outline auth-trigger" data-auth-open="login">
                                ورود / ثبت‌نام
                            </button>
                        <?php endif; ?>
                    </div>

                </div>

            </div>

        </header>


        <!-- ══════════ کشوی موبایل رابطی — Cream & Gold ══════════ -->

        <div class="overlay" id="overlay"></div>

        <aside class="drawer r6-drawer" id="drawer"
            aria-label="منوی اصلی"
            aria-hidden="true">

            <div class="drawer-user-box">

                <?php if ($isLoggedIn): ?>

                    <!-- هدر مدیر یا مشتری -->
                    <div class="r6-user-info">

                        <strong class="r6-user-name">

                            <span><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></span>

                            <?php if ($isAdmin): ?>
                                <span class="r6-role-badge r6-admin-badge">
                                    مدیر
                                </span>
                            <?php else: ?>
                                <?php if ($isCustomer && !empty($groupName)): ?>
                                    <?php
                                    $safeGroupClass = preg_replace(
                                        '/[^a-zA-Z0-9_-]/',
                                        '',
                                        (string)($groupClass ?? '')
                                    );
                                    ?>
                                    <span class="r6-group-badge  <?= htmlspecialchars($safeGroupClass, ENT_QUOTES, 'UTF-8') ?>"> مشتری سطح
                                        <?= htmlspecialchars($groupName, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>
                            <?php endif; ?>

                        </strong>

                    </div>

                <?php else: ?>

                    <!-- هدر اختصاصی مهمان -->
                    <a href="/" class="r6-drawer-brand" aria-label="صفحه اصلی رابطی">

                        <span class="r6-brand-name">رابطی</span>
                        <span class="r6-brand-en">RABETI</span>

                    </a>

                <?php endif; ?>

                <!-- دکمه بستن: کوچک و سمت چپ — برای همه کاربران (مهمان و لاگین) -->
                <button type="button"
                    class="drawer-close"
                    id="closeBtn"
                    aria-label="بستن منو">

                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M6 6l12 12M18 6L6 18" />
                    </svg>

                </button>

            </div>


            <!-- ناوبری منو -->
            <nav class="drawer-nav" aria-label="دسترسی‌های اصلی">

                <?php if ($isAdmin): ?>

                    <a href="/admin" class="r6-drawer-link">
                        <span class="r6-link-icon">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <rect x="3" y="3" width="7" height="7" rx="1" />
                                <rect x="14" y="3" width="7" height="7" rx="1" />
                                <rect x="3" y="14" width="7" height="7" rx="1" />
                                <rect x="14" y="14" width="7" height="7" rx="1" />
                            </svg>
                        </span>
                        <span class="r6-link-text">پنل مدیریت</span>
                    </a>

                <?php elseif ($isCustomer): ?>

                    <a href="/account/profile" class="r6-drawer-link">
                        <span class="r6-link-icon">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="12" cy="8" r="4" />
                                <path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8" />
                            </svg>
                        </span>
                        <span class="r6-link-text">پروفایل من</span>
                    </a>

                    <a href="/account-orders" class="r6-drawer-link">
                        <span class="r6-link-icon">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M6 7V6a6 6 0 0112 0v1h2.2l1.4 12.6A2 2 0 0119.6 22H4.4a2 2 0 01-2-2.4L3.8 7H6z" />
                            </svg>
                        </span>
                        <span class="r6-link-text">سفارش‌های من</span>
                    </a>

                <?php endif; ?>


                <!-- مجله رابطی -->
                <a href="/magazine" class="r6-drawer-link">
                    <span class="r6-link-icon" aria-hidden="true">✦</span>
                    <span class="r6-link-text">مجله رابطی</span>
                </a>

                <!-- محصولات -->
                <a href="/products" class="r6-drawer-link">
                    <span class="r6-link-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 2 3 7v10l9 5 9-5V7l-9-5Z" />
                            <path d="M12 22V12M3 7l9 5 9-5" />
                        </svg>
                    </span>
                    <span class="r6-link-text">محصولات</span>
                </a>

                <!-- سفارش سریع عمده -->
                <a href="/smart-cart" class="r6-drawer-link">
                    <span class="r6-link-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M4 5h16M4 12h16M4 19h10" />
                            <path d="m17 16 3 3 3-3" />
                        </svg>
                    </span>
                    <span class="r6-link-text">سفارش هوشمند</span>
                </a>


                <!-- پرفروش‌ها -->
                <a href="/products?sort=best" class="r6-drawer-link">
                    <span class="r6-link-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="m12 3 2.7 5.6 6.1.8-4.5 4.3 1.1 6.1-5.4-2.9-5.4 2.9 1.1-6.1-4.5-4.3 6.1-.8L12 3z" />
                        </svg>
                    </span>
                    <span class="r6-link-text">پرفروش‌ها</span>
                </a>


                <!-- جدیدها -->
                <a href="/#new" class="r6-drawer-link">
                    <span class="r6-link-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 3v18M3 12h18" />
                        </svg>
                    </span>
                    <span class="r6-link-text">جدیدها</span>
                </a>


                <!-- سفارش اختصاصی -->
                <a href="/custom-order" class="r6-drawer-link">
                    <span class="r6-link-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z" />
                        </svg>
                    </span>
                    <span class="r6-link-text">سفارش اختصاصی</span>
                </a>


                <!-- تماس با ما -->
                <a href="/contact" class="r6-drawer-link">
                    <span class="r6-link-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5z" />
                        </svg>
                    </span>
                    <span class="r6-link-text">تماس با ما</span>
                </a>


                <!-- درباره رابطی -->
                <a href="/about" class="r6-drawer-link">
                    <span class="r6-link-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" />
                            <path d="M12 8h.01M11 12h1v5h1" />
                        </svg>
                    </span>
                    <span class="r6-link-text">درباره رابطی</span>
                </a>

            </nav>


            <!-- فوتر ثابت منو -->
            <div class="drawer-foot">

                <?php if ($isLoggedIn): ?>

                    <a href="<?= $isAdmin
                                    ? '/admin/logout?t=' . urlencode(logout_token())
                                    : '/api/logout?t=' . urlencode(logout_token()) ?>"
                        class="r6-logout-link">

                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" />
                        </svg>

                        خروج از حساب

                    </a>

                <?php else: ?>

                    <button type="button"
                        class="r6-logout-link r6-login-link auth-trigger"
                        data-auth-open="login">

                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3" />
                        </svg>

                        ورود / ثبت‌نام

                    </button>

                <?php endif; ?>

            </div>

        </aside>



        <!-- ══════════ محتوا ══════════ -->

        <main class="container page-shell" id="mainContent" tabindex="-1">
            <?= $content ?? '' ?>
        </main>


        <?php if (empty($hideFooter)): ?><div class="footer-line"></div><?php endif; ?>

        <!-- ══════════ فوتر ══════════ -->
        <?php if (empty($hideFooter)): ?>
            <footer class="r6-footer">
                <div class="container">

                    <div class="r6-footer-box">

                        <div class="r6-footer-top">

                            <!-- برند -->
                            <div class="r6-footer-brand">
                                <div class="r6-footer-logo">
                                    <span class="r6-logo">رابطی</span>
                                    <span class="r6-logo-en">RABETI</span>
                                </div>
                                <p>
                                    تولید و پخش عمده جوراب با تضمین کیفیت
                                    موجودی واقعی و ارسال سریع به سراسر ایران.
                                </p>
                                <div class="r6-footer-trust">
                                    <span>✓ تولید مستقیم</span>
                                    <span>✓ تضمین کیفیت</span>
                                    <span>✓ ارسال سریع</span>
                                </div>
                            </div>

                            <!-- ستون‌های لینک -->
                            <div class="r6-footer-cols">

                                <div class="r6-footer-col">
                                    <b>خرید</b>
                                    <a href="/products">محصولات</a>
                                    <a href="/custom-order">سفارش اختصاصی</a>
                                    <a href="/smart-cart">سفارش هوشمند</a>
                                </div>

                                <div class="r6-footer-col">
                                    <b>راهنما</b>
                                    <a href="/contact">شرایط سفارش</a>
                                    <a href="/contact">ارسال و پرداخت</a>
                                    <a href="/terms">قوانین و شرایط استفاده</a>
                                    <a href="/privacy">سیاست حریم خصوصی</a>
                                </div>

                                <div class="r6-footer-col">
                                    <b>رابطی</b>
                                    <a href="/about">درباره ما</a>
                                    <a href="/contact">ارتباط با ما</a>

                                </div>

                            </div>

                        </div>
                        <!-- ═══ نسخه فشرده و لاکچری فوتر ═══ -->
                        <div class="r6-footer-contact" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; margin-top: 20px;">


                            <!-- دفتر فروش -->
                            <div style="background: #fff; border-radius: 14px; padding: 16px 5px; border: 1px solid #eee; box-shadow: 0 2px 12px rgba(0,0,0,0.04);">
                                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                                    <span style="width: 36px; height: 36px; border-radius: 10px; background: linear-gradient(135deg, #e3f2fd, #bbdefb); color: #1565c0; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01" />
                                        </svg>
                                    </span>
                                    <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #1a1a1a;">دفتر فروش (خرید حضوری)</h3>
                                </div>
                                <p style="margin: 0 0 6px; font-size: 13px; line-height: 1.6; color: #555;">
                                    بازار حاج قاسم، کوچه چراغ برق، کوچه حلم‌زاده، پلاک ۱۶، واحد ۱
                                </p>
                                <a href="tel:09120380974" style="font-size: 13.5px; color: #1565c0; text-decoration: none; font-weight: 600; direction: ltr; display: inline-block;">
                                    ۰۹۱۲-۰۳۸-۰۹۷۴
                                </a>
                            </div>

                            <!-- فروشگاه -->
                            <div style="background: #fff; border-radius: 14px; padding: 16px 5px; border: 1px solid #eee; box-shadow: 0 2px 12px rgba(0,0,0,0.04);">
                                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                                    <span style="width: 36px; height: 36px; border-radius: 10px; background: linear-gradient(135deg, #fff3e0, #ffe0b2); color: #b83a00; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 22V12h6v10" />
                                        </svg>
                                    </span>
                                    <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #1a1a1a;">نمایشگاه(Showroom)</h3>
                                </div>
                                <p style="margin: 0 0 6px; font-size: 13px; line-height: 1.6; color: #555;">
                                    بازار بزرگ تهران — بازار عباس‌آباد، سرای لطفی‌پور، پلاک ۲۲
                                </p>
                                <a href="tel:09197693149" style="font-size: 13.5px; color: #9e3300; text-decoration: none; font-weight: 600; direction: ltr; display: inline-block;">
                                    ۰۹۱۹-۷۶۹-۳۱۴۹
                                </a>
                            </div>
                            <!-- کارخانه -->
                            <div style="background: #fff; border-radius: 14px; padding: 16px 5px; border: 1px solid #eee; box-shadow: 0 2px 12px rgba(0,0,0,0.04);">
                                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                                    <span style="width: 36px; height: 36px; border-radius: 10px; background: linear-gradient(135deg, #e8f5e9, #c8e6c9); color: #2e7d32; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2 20h20M4 20V8l6 4V8l6 4V4h4v16" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 20v-4h2v4M15 20v-4h2v4" />
                                        </svg>
                                    </span>
                                    <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #1a1a1a;">کارخانه</h3>
                                </div>
                                <p style="margin: 0 0 6px; font-size: 13px; line-height: 1.6; color: #555;">
                                    بازار حاج قاسم، کوچه علیرضا زمان، پلاک ۱۸
                                </p>
                                <a href="tel:02155890915" style="font-size: 13.5px; color: #2e7d32; text-decoration: none; font-weight: 600; direction: ltr; display: inline-block;">
                                    ۰۲۱-۵۵۸۹۰۹۱۵
                                </a>
                            </div>
                        </div>
                        <div class="footer-trust-center">

                            <a
                                href="https://trustseal.enamad.ir/?id=8866586&amp;Code=SQLq5Tag4Al70M9vme5WCNhDew9l0QB3"
                                target="_blank"
                                rel="noopener"
                                referrerpolicy="origin"
                                aria-label="مشاهده نماد اعتماد الکترونیکی">

                                <img
                                    src="/Image/enamad.png"
                                    alt="نماد اعتماد الکترونیکی"
                                    referrerpolicy="origin"
                                    loading="lazy"
                                    code="SQLq5Tag4Al70M9vme5WCNhDew9l0QB3">

                            </a>

                            <!-- کپی‌رایت -->
                            <div class="r6-footer-bottom">
                                <span>&copy; طراحی و سئو <b><i>Thurnder_Web ⚡</i></b></span>
                            </div>

                        </div>
                    </div>
            </footer>
        <?php endif; ?>

        <!-- ═══ Modal ورود / ثبت‌نام / فراموشی رمز ═══ -->
        <div class="auth-modal-overlay" id="authModalOverlay">
            <div class="auth-modal" role="dialog" aria-modal="true">
                <button class="auth-modal-close" id="authModalClose" aria-label="بستن">×</button>

                <!-- ═══ تب‌های اصلی — بیرون نماها، همیشه بالای مودال ═══ -->
                <div class="auth-tabs" id="authTabsBox">
                    <button type="button" class="auth-tab active" data-tab="login">ورود</button>
                    <button type="button" class="auth-tab" data-tab="register">ثبت‌نام</button>
                    <span class="auth-tab-slider" id="authTabSlider"></span>
                </div>

                <!-- ═══ نما: ورود ═══ -->
                <div class="auth-view active" id="view-login">
                    <form class="auth-pane active" id="pane-login" method="post">
                        <h3 class="auth-pane-title">ورود به حساب</h3>

                        <div class="form-error" id="loginError" style="display:none;"></div>
                        <div class="form-field">
                            <label for="loginMobile">شماره موبایل یا نام کاربری</label>
                            <input
                                type="text"
                                name="mobile"
                                id="loginMobile"
                                dir="ltr"
                                inputmode="text"
                                autocomplete="username"
                                placeholder="شماره موبایل یا نام کاربری"
                                required>
                        </div>

                        <div class="form-field">
                            <label for="loginPassword">رمز عبور</label>
                            <input
                                type="password"
                                name="password"
                                id="loginPassword"
                                dir="ltr"
                                autocomplete="current-password"
                                minlength="4"
                                placeholder="حداقل ۴ کاراکتر"
                                required>
                        </div>
                        <button type="button" class="auth-forgot-link" id="forgotLink">
                            فراموشی رمز عبور؟
                        </button>

                        <button type="submit" class="btn btn-primary co-submit" id="loginBtn">ورود</button>
                    </form>
                </div>

                <!-- ═══ نما: ثبت‌نام ═══ -->
                <div class="auth-view" id="view-register">

                    <form class="auth-pane active" id="pane-register" method="post" novalidate>

                        <div class="form-error" id="registerError" style="display:none;"></div>

                        <div class="form-field">
                            <label>نام و نام خانوادگی <i>*</i></label>
                            <input type="text" name="full_name" autocomplete="name" required>
                        </div>

                        <div class="form-field">
                            <label>نام فروشگاه / واحد تجاری (اختیاری)</label>
                            <input type="text" name="company_name" autocomplete="organization">
                        </div>



                        <div class="form-field">
                            <label>شماره موبایل <i>*</i></label>
                            <input type="tel" name="mobile" dir="ltr" inputmode="numeric"
                                autocomplete="tel" placeholder="09121234567" required>
                        </div>



                        <div class="form-field">
                            <label>رمز عبور <i>*</i></label>
                            <input
                                type="password"
                                name="password"
                                dir="ltr"
                                autocomplete="new-password"
                                minlength="4"
                                placeholder="حداقل ۴ کاراکتر"
                                required>
                        </div>

                        <div class="form-field">
                            <label>تکرار رمز عبور <i>*</i></label>
                            <input
                                type="password"
                                name="password2"
                                dir="ltr"
                                autocomplete="new-password"
                                minlength="4"
                                placeholder="تکرار رمز عبور"
                                required>
                        </div>

                    </form>

                    <!-- دکمه ثبت — جدا از فرم اصلی، همیشه پایینِ دید -->
                    <form method="post" id="registerSubmitForm" novalidate>
                        <button type="submit" class="btn btn-primary co-submit" id="registerBtn">
                            ایجاد حساب
                        </button>
                    </form>

                </div>

                <!-- ═══ نما: فراموشی رمز ═══ -->
                <div class="auth-view" id="view-forgot">

                    <!-- مرحله ۱: انتخاب روش -->
                    <div id="forgot-step-1">
                        <h3 class="auth-pane-title">بازیابی رمز عبور</h3>
                        <p class="auth-pane-note">روش دریافت کد بازیابی را انتخاب کنید.</p>

                        <div class="form-error" id="forgotError" style="display:none;"></div>

                        <div class="forgot-channel-grid">
                            <button type="button" class="forgot-channel" data-channel="sms">
                                <span class="fc-icon">📱</span>
                                <b>ارسال به موبایل</b>
                                <small>کد پیامکی</small>
                            </button>

                        </div>
                    </div>

                    <!-- مرحله ۲: ورود شماره/ایمیل -->
                    <div id="forgot-step-2" style="display:none;">
                        <button type="button" class="auth-back" id="forgotBack1">→</button>
                        <h3 class="auth-pane-title" id="forgotTargetTitle">ارسال کد بازیابی</h3>

                        <div class="form-field">
                            <label id="forgotInputLabel">شماره موبایل</label>
                            <input type="text" id="forgotTarget" dir="ltr" required>
                        </div>

                        <button type="button" class="btn btn-primary co-submit" id="forgotSendBtn">
                            ارسال کد بازیابی
                        </button>
                    </div>

                    <!-- مرحله ۳: کد + رمز جدید -->
                    <div id="forgot-step-3" style="display:none;">
                        <button type="button" class="auth-back" id="forgotBack2">→</button>
                        <h3 class="auth-pane-title">ثبت کد و رمز جدید</h3>

                        <div class="form-error" id="forgotError2" style="display:none;"></div>

                        <div class="form-field">
                            <label>کد ۶ رقمی ارسال‌شده</label>
                            <input type="text" id="forgotCode" dir="ltr" inputmode="numeric"
                                maxlength="6" placeholder="------" required>
                        </div>
                        <div class="form-field">
                            <label>رمز عبور جدید</label>
                            <input type="password" id="forgotNewPass" dir="ltr"
                                inputmode="numeric" pattern="[0-9]{4,}" minlength="4" placeholder="حداقل ۴ رقم" required>
                        </div>
                        <div class="form-field">
                            <label>تکرار رمز عبور جدید</label>
                            <input type="password" id="forgotNewPass2" dir="ltr" inputmode="numeric" pattern="[0-9]{4,}" minlength="4" required>
                        </div>

                        <button type="button" class="btn btn-primary co-submit" id="forgotResetBtn">
                            تغییر رمز عبور
                        </button>
                    </div>

                    <!-- مرحله ۴: موفقیت -->
                    <div id="forgot-step-4" style="display:none;">
                        <div class="payment-result payment-result-success">
                            <div class="payment-result-icon">✓</div>
                            <div>
                                <h2>رمز عبور تغییر کرد</h2>
                                <p>حالا با رمز جدید وارد شوید.</p>
                            </div>
                        </div>
                        <button type="button" class="btn btn-primary co-submit" id="forgotDoneBtn">
                            رفتن به ورود
                        </button>
                    </div>

                </div>
            </div>
        </div>


        <nav class="mobile-bottom-nav" aria-label="دسترسی سریع">

            <a href="/" class="mbn-item <?= (basename($_SERVER['PHP_SELF']) === 'index.php' ? 'is-active' : '') ?>">
                <span class="mbn-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5z" />
                    </svg>
                </span>
                <span class="mbn-label">خانه</span>
            </a>


            <a href="/cart" class="mbn-item <?= (basename($_SERVER['PHP_SELF']) === 'cart.php' ? 'is-active' : '') ?>">
                <span class="mbn-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="9" cy="20" r="1.5" />
                        <circle cx="18" cy="20" r="1.5" />
                        <path d="M3 3h2l2.7 12.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6L21 8H6" />
                    </svg>
                    <span class="badge" id="cartBadgeBottom" <?= $cartCount ? '' : 'style="display:none;"' ?>><?= $cartCount ?></span>
                </span>
                <span class="mbn-label">سبد خرید</span>
            </a>


            <a href="/products" class="mbn-item <?= (basename($_SERVER['PHP_SELF']) === 'products.php' ? 'is-active' : '') ?>">
                <span class="mbn-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="3" width="7" height="7" rx="1" />
                        <rect x="14" y="3" width="7" height="7" rx="1" />
                        <rect x="3" y="14" width="7" height="7" rx="1" />
                        <rect x="14" y="14" width="7" height="7" rx="1" />
                    </svg>
                </span>
                <span class="mbn-label">دسته‌بندی</span>
            </a>


            <a href="/account-orders" class="mbn-item <?= (basename($_SERVER['PHP_SELF']) === 'account-orders.php' ? 'is-active' : '') ?>">
                <span class="mbn-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="8" r="4" />
                        <path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8" />
                    </svg>
                </span>
                <span class="mbn-label"> سفارشات من</span>
            </a>

            <!-- دکمه کانال‌های ارتباطی -->
            <a href="javascript:void(0)"
                class="mbn-item mbn-item-contact"
                id="socialToggle"
                role="button"
                aria-expanded="false"
                aria-label="کانال‌های ارتباطی">
                <span class="mbn-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5z" />
                    </svg>
                </span>
                <span class="mbn-label">کانال‌های ارتباطی</span>
            </a>

        </nav>

        <?php if ($showDesktopCart): ?>
            <aside class="mobile-cart-total is-loading" id="mobileCartTotal" aria-label="جمع سبد خرید">
                <a href="/cart" class="mobile-cart-total__link">
                    <span class="mobile-cart-total__label">مبلغ سبد خرید</span>
                    <strong id="mobileCartTotalAmount"><?= $formatCartFa($cartSubtotal) ?> تومان</strong>
                    <span class="mobile-cart-total__action">مشاهده سبد <span aria-hidden="true">←</span></span>
                </a>
            </aside>
        <?php endif; ?>

        <?php if ($showDesktopCart): ?>
            <aside class="desktop-cart-float is-loading" id="desktopCartFloat" aria-label="سبد خرید شناور">
                <a class="desktop-cart-float__main" href="/cart" aria-label="مشاهده سبد خرید">
                    <span class="desktop-cart-float__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="9" cy="20" r="1.4"></circle>
                            <circle cx="18" cy="20" r="1.4"></circle>
                            <path d="M2.5 3h2l2.7 12.2a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 2-1.6L21 8H6"></path>
                        </svg>
                    </span>
                    <span class="desktop-cart-float__copy">
                        <strong>سبد خرید شما</strong>
                        <small id="desktopCartFloatCount"><?= $formatCartFa($cartProductCount) ?> محصول · <?= $formatCartFa($cartCount) ?> عدد</small>
                    </span>
                    <span class="desktop-cart-float__total">
                        <small>جمع محصولات</small>
                        <strong id="desktopCartFloatTotal"><?= $formatCartFa($cartSubtotal) ?> تومان</strong>
                    </span>
                    <span class="desktop-cart-float__action">مشاهده سبد <span aria-hidden="true">←</span></span>
                </a>
            </aside>
        <?php endif; ?>

        <!-- منوی شبکه‌های اجتماعی (بالای نوار) -->
        <div class="social-popup" id="socialPopup" aria-hidden="true" inert>
            <a href="https://wa.me/989197693149" target="_blank" rel="noopener" class="social-popup-btn whatsapp" aria-label="واتساپ">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor">
                    <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z" />
                </svg>
            </a>

            <a href="https://t.me/+989197693149" target="_blank" rel="noopener" class="social-popup-btn telegram" aria-label="تلگرام">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor">
                    <path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z" />
                </svg>
            </a>

            <a href="https://ble.ir/09197693149" target="_blank" rel="noopener" class="social-popup-btn bale" aria-label="بله">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor">
                    <path d="M12 2C6.477 2 2 6.145 2 11.259c0 2.898 1.478 5.479 3.786 7.16V22l3.464-1.898c.87.24 1.79.37 2.75.37 5.523 0 10-4.146 10-9.259C22 6.145 17.523 2 12 2Zm4.794 7.137-3.878 6.156c-.229.363-.712.45-1.053.187l-2.847-2.204-2.027 1.558c-.302.232-.71.013-.71-.354V9.813c0-.41.474-.637.79-.376l4.086 3.372 2.213-3.513c.244-.387.83-.35 1.023.06l.003.008c.087.185.086.397-.007.573Z" />
                </svg>
            </a>
        </div>

        <script>
            /* ⭐ FIX: باز شدن کانال‌های ارتباطی در همه صفحات (از جمله صفحه اصلی) */
            (function() {
                const toggle = document.getElementById('socialToggle');
                const popup = document.getElementById('socialPopup');

                if (!toggle || !popup) return;

                function openPopup() {
                    popup.classList.add('is-open');
                    popup.setAttribute('aria-hidden', 'false');
                    popup.removeAttribute('inert');
                    toggle.setAttribute('aria-expanded', 'true');
                }

                function closePopup() {
                    popup.classList.remove('is-open');
                    popup.setAttribute('aria-hidden', 'true');
                    popup.setAttribute('inert', '');
                    toggle.setAttribute('aria-expanded', 'false');
                }

                toggle.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    if (popup.classList.contains('is-open')) {
                        closePopup();
                    } else {
                        openPopup();
                    }
                });

                popup.addEventListener('click', function(e) {
                    e.stopPropagation();
                });

                document.addEventListener('click', function(e) {
                    if (
                        !toggle.contains(e.target) &&
                        !popup.contains(e.target)
                    ) {
                        closePopup();
                    }
                });

                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape') {
                        closePopup();
                    }
                });
            })();
        </script>

        <script src="/assets/js/jalali.js?v=1015" defer></script>

        <script>
            window.RABETI_AUTH = <?= $isLoggedIn ? 'true' : 'false' ?>;
        </script>

        <script src="/assets/js/app.js?v=1020" defer></script>
        <script src="/assets/js/search-autocomplete.js?v=2" defer></script>

        <!-- ═══ Toast ═══ -->
        <div id="toast" class="toast"></div>
    <?php endif; ?>
</body>

</html>