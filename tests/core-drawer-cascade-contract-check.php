<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/core.css');

if (!is_string($css)) {
    throw new RuntimeException('Unable to read core stylesheet.');
}

$checks = [
    'legacy drawer positioning is removed from the generic component rule' =>
        preg_match('/^\\.r6-drawer\\s*\\{([^}]*)\\}/m', $css, $genericDrawerRule) === 1 &&
        !preg_match('/(?:^|;)\\s*(?:position|top|right|bottom|width|max-width|background|border-radius|overflow|display|flex-direction|box-shadow|z-index|height)\\s*:/m', $genericDrawerRule[1]),
    'obsolete mobile drawer positioning block is removed' =>
        preg_match_all('/^\\.r6-drawer\\s*\\{([^}]*)\\}/m', $css, $drawerRules) > 0 &&
        !preg_grep('/(?:top:\\s*8px|right:\\s*8px|bottom:\\s*65px|width:\\s*min\\(300px|max-width:\\s*300px)/', $drawerRules[1]),
    'redundant mobile drawer user-box padding is removed' =>
        preg_match('/\\.r6-drawer \\.drawer-user-box\\s*\\{\\s*padding:\\s*8px;/', $css) === 0,
    'mobile drawer link retains its intentional minimum height' =>
        preg_match('/@media \\(max-width: 760px\\)\\s*\\{[\\s\\S]*?\\.r6-drawer \\.r6-drawer-link\\s*\\{\\s*min-height: 39px;\\s*\\}/', $css) === 1,
    'canonical drawer base still owns viewport placement and size' =>
        preg_match('/aside\\.r6-drawer#drawer\\s*\\{([^}]*)\\}/', $css, $drawerRule) === 1 &&
        str_contains($drawerRule[1], 'top: 0 !important;') &&
        str_contains($drawerRule[1], 'right: 0 !important;') &&
        str_contains($drawerRule[1], 'width: var(--r6-drawer-w) !important;'),
    'canonical mobile drawer still fills the viewport width' =>
        preg_match('/@media \\(max-width: 767\\.98px\\)\\s*\\{[\\s\\S]*?aside\\.r6-drawer#drawer\\s*\\{([^}]*)\\}/', $css, $mobileRule) === 1 &&
        str_contains($mobileRule[1], 'width: 100% !important;') &&
        str_contains($mobileRule[1], 'border-radius: 0 !important;'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " core drawer cascade contract check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Core drawer cascade contract checks passed." . PHP_EOL;
