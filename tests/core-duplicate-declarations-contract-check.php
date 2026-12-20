<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/core.css');

if (!is_string($css)) {
    throw new RuntimeException('Unable to read core stylesheet.');
}

preg_match_all('/^[ \\t]*\\.container\\s*\\{([^}]*)\\}/m', $css, $containerRules);
preg_match_all('/^[ \\t]*\\.prod-name\\s*\\{([^}]*)\\}/m', $css, $productNameRules);

$containerBasePaddingOwners = count(array_filter(
    $containerRules[1],
    static fn (string $rule): bool => str_contains($rule, 'padding-top: 1px;')
));
$productNameMobileFontOwners = count(array_filter(
    $productNameRules[1],
    static fn (string $rule): bool => str_contains($rule, 'font-size: 12px;')
));

$checks = [
    'container keeps its base top padding in one canonical rule' =>
        $containerBasePaddingOwners === 1,
    'container mobile rule only owns its changed inline padding' =>
        count($containerRules[1]) >= 2 &&
        str_contains($containerRules[1][count($containerRules[1]) - 1], 'padding-inline: 1px;') &&
        !str_contains($containerRules[1][count($containerRules[1]) - 1], 'padding-top: 1px;'),
    'product name mobile font size is declared once at the wider breakpoint' =>
        $productNameMobileFontOwners === 1,
    'narrow product name rule preserves compact height without duplicate font size' =>
        preg_match('/^[ \\t]*\\.prod-name\\s*\\{([^}]*)\\}/m', $css, $allProductNameRules) === 1 &&
        str_contains($css, ".prod-name {\\n    min-height: 32px;\\n    height: 32px;\\n  }") &&
        !str_contains($css, ".prod-name {\\n    min-height: 32px;\\n    height: 32px;\\n    font-size: 12px;"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " core duplicate declaration check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Core duplicate declaration checks passed." . PHP_EOL;
