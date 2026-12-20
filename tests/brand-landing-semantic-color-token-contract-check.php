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

$tokens = $read('public/assets/css/design-tokens.css');
$brandCss = $read('public/assets/css/brand-landing.css');
$page = $read('public/products.php');
$layout = $read('views/layouts/main.php');

$checks = [
    'brand landing border token is centrally defined with its exact original value' =>
        substr_count($tokens, '--rbt-brand-landing-color-border: rgba(168, 138, 69, .22);') === 1,
    'both brand landing border surfaces consume the semantic token' =>
        substr_count($brandCss, 'var(--rbt-brand-landing-color-border)') === 2 &&
        !str_contains($brandCss, 'rgba(168, 138, 69, .22)'),
    'brand landing white surface uses the canonical surface token' =>
        substr_count($brandCss, 'var(--rbt-color-surface)') === 1 &&
        !str_contains($brandCss, 'background: #fff;'),
    'single-use brand landing colors remain unchanged' =>
        str_contains($brandCss, '#fffdf9') &&
        str_contains($brandCss, '#9a6a43') &&
        str_contains($brandCss, '#f2f0eb') &&
        str_contains($brandCss, '#e6e5df') &&
        str_contains($brandCss, '#e4d4bd'),
    'brand landing CSS remains conditional and design tokens load first' =>
        str_contains($page, 'if (!empty($brandProfile))') &&
        str_contains($page, "'/assets/css/brand-landing.css'") &&
        strpos($layout, "'/assets/css/design-tokens.css'") !== false &&
        strpos($layout, '$pageCss ?? []') !== false &&
        strpos($layout, "'/assets/css/design-tokens.css'") < strpos($layout, '$pageCss ?? []'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " brand landing color token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Brand landing semantic color token checks passed." . PHP_EOL;
