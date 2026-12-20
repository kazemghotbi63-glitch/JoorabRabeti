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

$core = $read('public/assets/css/core.css');
$homeCss = $read('public/assets/css/home.css');
$homePage = $read('public/index.php');
$layout = $read('views/layouts/main.php');

preg_match('/^\\.r6-footer\\s*\\{([^}]*)\\}/m', $core, $footerRoot);
preg_match('/^\\.r6-footer \\.container\\s*\\{([^}]*)\\}/m', $core, $footerContainer);
preg_match('/^\\.r6-footer-box\\s*\\{([^}]*)\\}/m', $core, $footerBox);
preg_match('/@media \\(max-width: 980px\\)[\\s\\S]*?\\.r6-footer\\s*\\{([^}]*)\\}/', $core, $footerTablet);
preg_match('/@media \\(max-width: 480px\\)[\\s\\S]*?\\.r6-footer\\s*\\{([^}]*)\\}/', $core, $footerMobile);

$checks = [
    'footer root retains zero margin and padding without important' =>
        isset($footerRoot[1]) &&
        str_contains($footerRoot[1], 'margin: 0;') &&
        str_contains($footerRoot[1], 'padding: 0;') &&
        !str_contains($footerRoot[1], '!important'),
    'footer container keeps full width and zero spacing through scoped specificity' =>
        isset($footerContainer[1]) &&
        str_contains($footerContainer[1], 'max-width: 100%;') &&
        str_contains($footerContainer[1], 'margin: 0;') &&
        str_contains($footerContainer[1], 'padding: 0;') &&
        !str_contains($footerContainer[1], '!important'),
    'footer box retains explicit no-shadow and zero margin without important' =>
        isset($footerBox[1]) &&
        str_contains($footerBox[1], 'margin: 0;') &&
        str_contains($footerBox[1], 'box-shadow: none;') &&
        !str_contains($footerBox[1], '!important'),
    'responsive footer spacing values remain unchanged without important' =>
        isset($footerTablet[1], $footerMobile[1]) &&
        str_contains($footerTablet[1], 'margin-top: 40px;') &&
        str_contains($footerMobile[1], 'margin-top: 30px;') &&
        !str_contains($footerTablet[1], '!important') &&
        !str_contains($footerMobile[1], '!important'),
    'hidden footer pseudo-element rules are removed from core and home styles' =>
        !str_contains($core, '.r6-footer-box::before') &&
        !str_contains($homeCss, '.r6-footer-box::before') &&
        !str_contains($homeCss, '.r6-footer-box {'),
    'home page still loads its page stylesheet after core' =>
        str_contains($homePage, "'/assets/css/home.css?v='") &&
        strpos($layout, "'/assets/css/core.css'") < strpos($layout, '$pageCss ?? []') &&
        strpos($homePage, "'/assets/css/home.css?v='") !== false,
    'shared footer markup and dedicated contact grid remain present' =>
        str_contains($layout, 'class="r6-footer"') &&
        str_contains($layout, 'class="r6-footer-box"') &&
        str_contains($layout, 'class="r6-footer-contact rbt-footer-contact-grid"'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " footer root cascade check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Footer root cascade checks passed." . PHP_EOL;
