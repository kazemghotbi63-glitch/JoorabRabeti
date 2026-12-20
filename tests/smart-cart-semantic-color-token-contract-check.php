<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/smart-cart.css');

if (!is_string($css)) {
    throw new RuntimeException('Unable to read smart cart stylesheet.');
}

$checks = [
    'smart cart root defines its reusable surface and action tokens' =>
        str_contains($css, '--sc-surface:#fff;') &&
        str_contains($css, '--sc-paper:#fffefa;') &&
        str_contains($css, '--sc-action:#806344;'),
    'smart cart root defines repeated semantic border tokens' =>
        str_contains($css, '--sc-border-warm:#f0ebe3;') &&
        str_contains($css, '--sc-border-soft:#eee6d9;'),
    'standalone white color is centralized in one token definition' =>
        preg_match_all('/#fff(?![0-9a-f])/i', $css) === 1,
    'warm paper color is centralized in one token definition' =>
        substr_count(strtolower($css), '#fffefa') === 1,
    'warm border colors are centralized in one token definition each' =>
        substr_count(strtolower($css), '#f0ebe3') === 1 &&
        substr_count(strtolower($css), '#eee6d9') === 1,
    'action brown color is centralized in one token definition' =>
        substr_count(strtolower($css), '#806344') === 1,
    'components consume the semantic tokens' =>
        substr_count($css, 'var(--sc-surface)') >= 10 &&
        substr_count($css, 'var(--sc-paper)') >= 5 &&
        substr_count($css, 'var(--sc-action)') >= 3,
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " smart cart semantic color token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Smart cart semantic color token checks passed." . PHP_EOL;
