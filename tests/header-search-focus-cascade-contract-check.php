<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$headerCss = file_get_contents($root . '/public/assets/css/header-search.css');
$eliteCss = file_get_contents($root . '/public/assets/css/storefront-elite.css');
$coreCss = file_get_contents($root . '/public/assets/css/core.css');
$layout = file_get_contents($root . '/views/layouts/main.php');

if (!is_string($headerCss) || !is_string($eliteCss) || !is_string($coreCss) || !is_string($layout)) {
    throw new RuntimeException('Unable to read header search cascade contract files.');
}

preg_match('/^\\.r6-header-search-sr\\s*\\{([^}]*)\\}/m', $headerCss, $srRule);
preg_match('/^\\.r6-header-search input\\[type="search"\\]\\s*\\{([^}]*)\\}/m', $headerCss, $inputRule);
preg_match('/\\.r6-header-search-submit:focus-visible,\\s*\\.r6-header-search input\\[type="search"\\]:focus-visible\\s*\\{([^}]*)\\}/', $headerCss, $focusRule);

$checks = [
    'visually hidden search label keeps its clipping contract without important declarations' =>
        isset($srRule[1]) &&
        str_contains($srRule[1], 'position: absolute;') &&
        str_contains($srRule[1], 'width: 1px;') &&
        str_contains($srRule[1], 'height: 1px;') &&
        str_contains($srRule[1], 'clip: rect(0, 0, 0, 0);') &&
        !str_contains($srRule[1], '!important'),
    'search input reset is enforced by its scoped selector without important' =>
        isset($inputRule[1]) &&
        str_contains($inputRule[1], 'border: 0;') &&
        str_contains($inputRule[1], 'outline: 0;') &&
        str_contains($inputRule[1], 'background: transparent;') &&
        str_contains($inputRule[1], 'box-shadow: none;') &&
        !str_contains($inputRule[1], '!important'),
    'keyboard focus ring remains visible and uses the intended gold outline' =>
        isset($focusRule[1]) &&
        str_contains($focusRule[1], 'outline: 2px solid var(--rbt-color-gold);') &&
        str_contains($focusRule[1], 'outline-offset: 3px;') &&
        !str_contains($focusRule[1], '!important'),
    'later storefront layer no longer cancels the header search focus ring' =>
        preg_match('/\\.r6-header-search input\\[type="search"\\]:focus-visible\\s*\\{/', $eliteCss) === 0,
    'shared layout preserves core then header search then storefront layer order' =>
        strpos($layout, "'/assets/css/core.css'") !== false &&
        strpos($layout, "'/assets/css/header-search.css'") !== false &&
        strpos($layout, "'/assets/css/storefront-elite.css'") !== false &&
        strpos($layout, "'/assets/css/core.css'") < strpos($layout, "'/assets/css/header-search.css'") &&
        strpos($layout, "'/assets/css/header-search.css'") < strpos($layout, "'/assets/css/storefront-elite.css'"),
    'header search reset remains more specific than generic shared form styles' =>
        str_contains($coreCss, '.form-field label') &&
        str_contains($headerCss, '.r6-header-search input[type="search"]'),
    'remaining important declarations are limited to the separately scoped responsive and desktop rules' =>
        substr_count($headerCss, '!important') === 8,
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " header search cascade check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Header search cascade checks passed." . PHP_EOL;
