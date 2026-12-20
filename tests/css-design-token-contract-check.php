<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$paths = [
    'public/assets/css/design-tokens.css',
    'public/assets/css/typography.css',
    'public/assets/css/core.css',
    'public/assets/css/footer-contact.css',
    'public/assets/css/header-refinements.css',
    'public/assets/css/home.css',
    'public/assets/css/product-card.css',
];

$mainLayout = file_get_contents($root . '/views/layouts/main.php');
$adminLogin = file_get_contents($root . '/public/admin/login.php');
$contents = [];
foreach ($paths as $relativePath) {
    $content = file_get_contents($root . '/' . $relativePath);
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read CSS asset: ' . $relativePath);
    }
    $contents[$relativePath] = $content;
}

$definitions = [];
foreach ($contents as $content) {
    preg_match_all('/(--[a-zA-Z0-9_-]+)\s*:/', $content, $matches);
    foreach ($matches[1] as $name) {
        $definitions[$name] = true;
    }
}

$references = [];
foreach (array_slice($contents, 1, null, true) as $content) {
    preg_match_all('/var\(\s*(--[a-zA-Z0-9_-]+)/', $content, $matches);
    foreach ($matches[1] as $name) {
        $references[$name] = true;
    }
}

$missing = array_values(array_diff(array_keys($references), array_keys($definitions)));

$checks = [
    'all component custom properties resolve to a declared token or local alias' => $missing === [],
    'storefront and admin login use the single canonical core stylesheet' =>
        is_string($mainLayout) && is_string($adminLogin) &&
        str_contains($mainLayout, '/assets/css/core.css') &&
        str_contains($adminLogin, '/assets/css/core.css') &&
        !str_contains($mainLayout, 'core.min.css') &&
        !str_contains($adminLogin, 'core.min.css'),
    'design tokens have one canonical root block' =>
        preg_match_all('/:root\\s*\\{/', $contents['public/assets/css/design-tokens.css']) === 1,
    'canonical core stylesheet consumes tokens without redefining root variables' =>
        preg_match_all('/:root\\s*\\{/', $contents['public/assets/css/core.css']) === 0,
    'design tokens are the only stylesheet with a root block' => (static function () use ($root): bool {
        $cssFiles = glob($root . '/public/assets/css/*.css') ?: [];
        foreach ($cssFiles as $cssPath) {
            $css = file_get_contents($cssPath);
            if (!is_string($css)) {
                return false;
            }
            $rootCount = preg_match_all('/:root\\s*\\{/', $css);
            $expected = basename($cssPath) === 'design-tokens.css' ? 1 : 0;
            if ($rootCount !== $expected) {
                return false;
            }
        }
        return true;
    })(),
    'canonical design tokens contain no duplicate declarations' => (static function () use ($contents): bool {
        preg_match_all('/^\\s*(--[a-zA-Z0-9_-]+)\\s*:/m', $contents['public/assets/css/design-tokens.css'], $matches);
        return count($matches[1]) === count(array_unique($matches[1]));
    })(),
];

foreach ([
    'public/assets/css/footer-contact.css',
    'public/assets/css/header-refinements.css',
    'public/assets/css/product-card.css',
] as $relativePath) {
    $checks[$relativePath . ' contains no hardcoded color literals'] =
        preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\s*\(/', $contents[$relativePath]) !== 1;
}

$checks['homepage palette aliases are centralized and no page root block remains'] =
    preg_match('/:root\\s*\\{/', $contents['public/assets/css/home.css']) === 0 &&
    preg_match('/--rb-teal:\\s*var\\(--rbt-color-brand\\);/', $contents['public/assets/css/design-tokens.css']) === 1 &&
    preg_match('/--rb-orange:\\s*var\\(--rbt-color-action\\);/', $contents['public/assets/css/design-tokens.css']) === 1 &&
    preg_match('/--rb-shadow-md:\\s*var\\(--rbt-shadow-home-md\\);/', $contents['public/assets/css/design-tokens.css']) === 1;

$adminPaletteFiles = [
    'public/assets/css/admin.css',
    'public/assets/css/admin-orders.css',
    'public/assets/css/admin-shipping.css',
    'public/assets/css/admin-utilities.css',
    'public/assets/css/admin-products.css',
    'public/assets/css/admin-product-form.css',
    'public/assets/css/admin-stories-page.css',
    'public/assets/css/admin-categories.css',
    'public/assets/css/admin-accounting-creditors.css',
    'public/assets/css/admin-accounting-journals.css',
    'public/assets/css/admin-analytics.css',
    'public/assets/css/admin-announcements.css',
    'public/assets/css/admin-banners.css',
    'public/assets/css/admin-brand-pages.css',
    'public/assets/css/admin-brand-settings.css',
    'public/assets/css/admin-custom-order-settings.css',
    'public/assets/css/admin-customers.css',
    'public/assets/css/admin-e2e-integrity-audit.css',
    'public/assets/css/admin-financial-statements.css',
    'public/assets/css/admin-magazine.css',
    'public/assets/css/admin-order-detail.css',
    'public/assets/css/admin-product-brands.css',
    'public/assets/css/admin-product-featured.css',
    'public/assets/css/admin-refund-workflow.css',
    'public/assets/css/admin-security-readiness.css',
    'public/assets/css/admin-shipments.css',
    'public/assets/css/admin-shipping-settings.css',
    'public/assets/css/admin-stock-adjust.css',
    'public/assets/css/admin-stock-in.css',
    'public/assets/css/admin-tax-reconciliation.css',
    'public/assets/css/admin-users.css',
];

foreach ($adminPaletteFiles as $relativePath) {
    $adminCss = file_get_contents($root . '/' . $relativePath);
    if (!is_string($adminCss)) {
        throw new RuntimeException('Unable to read admin CSS asset: ' . $relativePath);
    }

    $checks[$relativePath . ' consumes the shared admin neutral palette'] =
        str_contains($adminCss, 'var(--rbt-admin-neutral-') &&
        preg_match('/(?<![0-9a-f])#(?:fff|64748b|e2e8f0|0f172a|cbd5e1|f8fafc|f1f5f9|1e293b|eef2f6|dbe2ea|94a3b8|ddd|667085|999)(?![0-9a-f])/i', $adminCss) === 0;
}

$brandPaletteExceptions = [
    'design-tokens.css',
    'email-templates.css',
    'invoice-pdf.css',
    'pdf-service-invoice.css',
    'custom-invoice-print.css',
    'thumb-debug.css',
];
$sharedBrandPalettePattern = '/(?<![0-9a-f])#(?:6b4a2f|4a2c1a|f0e6d8|faf6ee|c9a961|a88a45|f5ead1|faf3e0|e58a24|c96f12|fff4e5|f5efe4|f8f2e8|3a2418|7d6446|e7e7e7|2e8b57|c98a25|c53d3d|fdeeee)(?![0-9a-f])/i';
$brandPaletteFiles = glob($root . '/public/assets/css/*.css') ?: [];
foreach ($brandPaletteFiles as $cssPath) {
    if (in_array(basename($cssPath), $brandPaletteExceptions, true)) {
        continue;
    }
    $cssContent = file_get_contents($cssPath);
    if (!is_string($cssContent)) {
        throw new RuntimeException('Unable to read CSS asset: ' . $cssPath);
    }
    $checks[basename($cssPath) . ' consumes central brand tokens'] =
        preg_match($sharedBrandPalettePattern, $cssContent) === 0;
}

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    if ($missing !== []) {
        fwrite(STDERR, 'Undefined CSS variables: ' . implode(', ', $missing) . PHP_EOL);
    }
    fwrite(STDERR, count($failed) . " CSS design-token checks failed." . PHP_EOL);
    exit(1);
}

echo "CSS design-token contract checks passed." . PHP_EOL;
