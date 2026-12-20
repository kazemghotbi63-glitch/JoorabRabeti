<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/header-search.css');
$layout = file_get_contents($root . '/views/layouts/main.php');
$js = file_get_contents($root . '/public/assets/js/search-autocomplete.js');
$accountCss = file_get_contents($root . '/public/assets/css/header-refinements.css');

if (!is_string($css) || !is_string($layout) || !is_string($js) || !is_string($accountCss)) {
    throw new RuntimeException('Unable to read header navigation selector contract files.');
}

$checks = [
    'obsolete desktop logout selector has no remaining CSS, markup or JavaScript consumer' =>
        !str_contains($css, 'r6-desktop-logout') &&
        !str_contains($layout, 'r6-desktop-logout') &&
        !str_contains($js, 'r6-desktop-logout'),
    'desktop navigation and its generic link styling remain active' =>
        str_contains($css, '.r6-desktop-nav{display:none}') &&
        str_contains($css, '.r6-desktop-nav{display:flex;') &&
        str_contains($css, '.r6-desktop-nav a{display:inline-flex;') &&
        str_contains($layout, 'class="r6-desktop-nav"'),
    'actual account logout action remains styled by the account component' =>
        str_contains($layout, 'class="r6-header-logout"') &&
        str_contains($accountCss, '.r6-header-logout {'),
    'header search stylesheet remains loaded by the shared storefront layout' =>
        str_contains($layout, "'/assets/css/header-search.css'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " header nav selector check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Header navigation selector checks passed." . PHP_EOL;
