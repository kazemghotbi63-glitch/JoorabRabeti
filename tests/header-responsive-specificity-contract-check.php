<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$read = static function (string $relativePath) use ($root): string {
    $content = file_get_contents($root . '/' . $relativePath);
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read ' . $relativePath);
    }
    return $content;
};

$headerCss = $read('public/assets/css/header-search.css');
$coreCss = $read('public/assets/css/core.css');
$layout = $read('views/layouts/main.php');

preg_match('/@media \\(max-width: 760px\\)[\\s\\S]*?\\.header-inner\\s*\\{([^}]*)\\}/', $headerCss, $mobileHeader);
preg_match('/@media \\(max-width: 380px\\)[\\s\\S]*?\\.header-inner\\s*\\{([^}]*)\\}/', $headerCss, $narrowHeader);
preg_match('/body\\.is-products-page \\.r6-header-search\\s*\\{([^}]*)\\}/', $headerCss, $productsSearch);
preg_match('/body\\.is-products-page \\.header-inner\\s*\\{([^}]*)\\}/', $headerCss, $productsHeader);
preg_match('/^\\.header \\.hamburger\\s*\\{([^}]*)\\}/m', $headerCss, $desktopHamburger);
preg_match('/@media \\(prefers-reduced-motion: reduce\\)[\\s\\S]*?\\.r6-header-search-field,[\\s\\S]*?\\{([^}]*)\\}/', $headerCss, $reducedMotion);

$pageStyles = [
    'public/assets/css/storefront-elite.css',
    'public/assets/css/footer-contact.css',
    'public/assets/css/home.css',
    'public/assets/css/contact-about.css',
    'public/assets/css/magazine.css',
    'public/assets/css/categories-premium.css',
    'public/assets/css/brand-showcase.css',
    'public/assets/css/story-highlights.css',
    'public/assets/css/quick-order.css',
    'public/assets/css/register.css',
    'public/assets/css/catalog-filters.css',
    'public/assets/css/search-premium.css',
    'public/assets/css/product-listing.css',
    'public/assets/css/desktop-cart-float.css',
    'public/assets/css/header-refinements.css',
];
$lateHeaderConflicts = [];
foreach ($pageStyles as $path) {
    $content = $read($path);
    if (str_contains($content, '.header-inner')) {
        $lateHeaderConflicts[] = $path;
    }
}

$checks = [
    'header search stylesheet has no important declarations' =>
        !str_contains($headerCss, '!important'),
    'mobile header uses grid layout with explicit dimensions and padding' =>
        isset($mobileHeader[1]) &&
        str_contains($mobileHeader[1], 'display: grid;') &&
        str_contains($mobileHeader[1], 'height: auto;') &&
        str_contains($mobileHeader[1], 'padding: 9px 12px 10px;'),
    'narrow mobile header keeps its smaller inline padding without important' =>
        isset($narrowHeader[1]) && str_contains($narrowHeader[1], 'padding-inline: 9px;'),
    'products page hides header search through a more specific scoped selector' =>
        isset($productsSearch[1]) && str_contains($productsSearch[1], 'display: none;'),
    'products page keeps only brand and actions in the header grid' =>
        isset($productsHeader[1]) &&
        str_contains($productsHeader[1], 'grid-template-areas: "brand actions";'),
    'desktop hamburger is hidden by the scoped header selector without important' =>
        isset($desktopHamburger[1]) && str_contains($desktopHamburger[1], 'display:none'),
    'reduced motion still disables header search transitions' =>
        isset($reducedMotion[1]) && str_contains($reducedMotion[1], 'transition: none;'),
    'core loads before header search and later shared/page styles do not redeclare header-inner' =>
        strpos($layout, "'/assets/css/core.css'") < strpos($layout, "'/assets/css/header-search.css'") &&
        $lateHeaderConflicts === [],
    'core base and mobile header rules remain available for the header search layer to override' =>
        str_contains($coreCss, '.header-inner {') &&
        str_contains($coreCss, '.hamburger {') &&
        str_contains($coreCss, 'height: 50px;'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " header responsive specificity check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Header responsive specificity checks passed." . PHP_EOL;
