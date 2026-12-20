<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$read = static function (string $relativePath) use ($root): string {
    $content = file_get_contents($root . '/' . ltrim($relativePath, '/'));
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read font asset contract input: ' . $relativePath);
    }
    return $content;
};

$typography = $read('public/assets/css/typography.css');
$tokens = $read('public/assets/css/design-tokens.css');
$accountOrders = $read('public/assets/css/account-orders.css');
$contactAbout = $read('public/assets/css/contact-about.css');
$productPage = $read('public/assets/css/product-page.css');
$invoiceCss = $read('public/assets/css/invoice-print.css');
$invoicePage = $read('public/invoice-print.php');

$fontFiles = [
    'public/assets/fonts/Vazirmatn-Regular.woff2',
    'public/assets/fonts/Vazirmatn-Medium.woff2',
    'public/assets/fonts/Vazirmatn-Bold.woff2',
    'public/assets/fonts/IRANSansWeb.woff2',
    'public/assets/fonts/IRANSansWeb_Medium.woff2',
    'public/assets/fonts/IRANSansWeb_Bold.woff2',
];

$fontsExist = true;
foreach ($fontFiles as $fontFile) {
    $fontsExist = $fontsExist && is_file($root . '/' . $fontFile);
}

$typographyLinks = strpos($invoicePage, 'typography.css');
$tokenLinks = strpos($invoicePage, 'design-tokens.css');
$invoiceLinks = strpos($invoicePage, 'invoice-print.css');

$checks = [
    'typography.css owns all six local font faces' =>
        substr_count($typography, '@font-face') === 6,
    'account and contact stylesheets no longer declare duplicate font faces' =>
        !str_contains($accountOrders, '@font-face') &&
        !str_contains($contactAbout, '@font-face'),
    'product page selects the centralized IRANSansWeb family' =>
        str_contains($productPage, 'var(--rbt-font-family-product)') &&
        !str_contains($productPage, '@font-face') &&
        !str_contains($productPage, 'var(--pd-'),
    'font-family tokens are centrally defined' =>
        str_contains($tokens, '--rbt-font-family:') &&
        str_contains($tokens, '--rbt-font-family-product:'),
    'all referenced local font files exist' => $fontsExist,
    'invoice print loads typography and tokens before its stylesheet' =>
        $typographyLinks !== false &&
        $tokenLinks !== false &&
        $invoiceLinks !== false &&
        $typographyLinks < $tokenLinks &&
        $tokenLinks < $invoiceLinks,
    'invoice print CSS consumes centralized color tokens' =>
        !str_contains($invoiceCss, ':root') &&
        str_contains($invoiceCss, 'var(--rbt-color-invoice-print-ink)') &&
        str_contains($invoiceCss, 'var(--rbt-color-invoice-print-accent)'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " centralized font checks failed." . PHP_EOL);
    exit(1);
}

echo "Centralized font contract checks passed." . PHP_EOL;
