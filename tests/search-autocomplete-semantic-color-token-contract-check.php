<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$tokens = file_get_contents($root . '/public/assets/css/design-tokens.css');
$autocomplete = file_get_contents($root . '/public/assets/css/search-autocomplete.css');
$layout = file_get_contents($root . '/views/layouts/main.php');
$js = file_get_contents($root . '/public/assets/js/search-autocomplete.js');

if (!is_string($tokens) || !is_string($autocomplete) || !is_string($layout) || !is_string($js)) {
    throw new RuntimeException('Unable to read autocomplete color token contract files.');
}

$checks = [
    'autocomplete accent token is centrally defined with its exact original value' =>
        substr_count($tokens, '--rbt-search-autocomplete-color-accent: #9a8052;') === 1,
    'autocomplete text token is centrally defined with its exact original value' =>
        substr_count($tokens, '--rbt-search-autocomplete-color-text: #3b2b20;') === 1,
    'autocomplete heading and type badge consume the accent token' =>
        substr_count($autocomplete, 'var(--rbt-search-autocomplete-color-accent)') === 2 &&
        !str_contains($autocomplete, '#9a8052'),
    'suggestion name and highlighted text consume the text token' =>
        substr_count($autocomplete, 'var(--rbt-search-autocomplete-color-text)') === 2 &&
        !str_contains($autocomplete, '#3b2b20'),
    'single-use autocomplete palette values remain unchanged' =>
        str_contains($autocomplete, '#f0ece4') &&
        str_contains($autocomplete, '#34271e') &&
        str_contains($autocomplete, '#eee6d8') &&
        str_contains($autocomplete, '#fbf7ef') &&
        str_contains($autocomplete, '#f1e8d8') &&
        str_contains($autocomplete, '#9a7941') &&
        str_contains($autocomplete, '#948879') &&
        str_contains($autocomplete, '#eee5d5') &&
        str_contains($autocomplete, '#fffdf9') &&
        str_contains($autocomplete, '#f5e6bc') &&
        str_contains($autocomplete, '#897c6c') &&
        str_contains($autocomplete, '#f1ece4') &&
        str_contains($autocomplete, '#a39889'),
    'design tokens load before the shared autocomplete stylesheet' =>
        strpos($layout, "'/assets/css/design-tokens.css'") !== false &&
        strpos($layout, "'/assets/css/search-autocomplete.css'") !== false &&
        strpos($layout, "'/assets/css/design-tokens.css'") < strpos($layout, "'/assets/css/search-autocomplete.css'"),
    'autocomplete remains JavaScript-driven with no important overrides' =>
        str_contains($js, 'state.panel.hidden = true;') &&
        str_contains($js, 'state.panel.hidden = false;') &&
        !str_contains($autocomplete, '!important'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " autocomplete color token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Search autocomplete semantic color token checks passed." . PHP_EOL;
