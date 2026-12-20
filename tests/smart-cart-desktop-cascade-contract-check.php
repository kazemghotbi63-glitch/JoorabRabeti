<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/smart-cart.css');
$page = file_get_contents($root . '/public/smart-cart.php');
$layout = file_get_contents($root . '/views/layouts/main.php');

if (!is_string($css) || !is_string($page) || !is_string($layout)) {
    throw new RuntimeException('Unable to read smart cart CSS integration files.');
}

$start = strpos($css, '/* Desktop: stronger, readable type scale. Deliberately excluded from mobile/tablet. */');
$end = strpos($css, '@media (prefers-reduced-motion:reduce)', $start === false ? 0 : $start);
$desktopBlock = ($start !== false && $end !== false) ? substr($css, $start, $end - $start) : '';

$checks = [
    'desktop typography block remains restricted to desktop viewport' =>
        str_contains($desktopBlock, '@media (min-width:901px)'),
    'desktop typography selectors remain scoped under smart cart root' =>
        preg_match_all('/(^|\\n)\\s*([^{}]+)\\{/', $desktopBlock, $selectors) > 0 &&
        !array_filter($selectors[2], static function (string $selector): bool {
            $selector = trim((string)preg_replace('/\\/\\*[\\s\\S]*?\\*\\//', '', $selector));
            return $selector !== '' &&
                !str_starts_with($selector, '@') &&
                !str_contains($selector, '.smart-cart-page');
        }),
    'desktop typography declarations no longer depend on important priority' =>
        $desktopBlock !== '' && !str_contains($desktopBlock, '!important'),
    'desktop heading type scale is preserved' =>
        preg_match('/\\.smart-cart-page \\.sc-section-heading h2,\\s*\\.smart-cart-page \\.sc-results-heading h2\\s*\\{font-size:1\\.28rem;line-height:1\\.65;\\}/', $desktopBlock) === 1,
    'desktop product action minimum target sizes are preserved' =>
        str_contains($desktopBlock, '.smart-cart-page .sc-product-remove{font-size:.8rem;min-width:62px;min-height:36px;}'),
    'smart cart page still loads its dedicated stylesheet' =>
        str_contains($page, "'/assets/css/smart-cart.css") &&
        str_contains($layout, '$cssAssetUrl((string)$pc)'),
    'smart cart root wrapper still scopes page-specific styles' =>
        str_contains($page, '<section class="smart-cart-page"'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " smart cart cascade contract check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Smart cart desktop cascade contract checks passed." . PHP_EOL;
