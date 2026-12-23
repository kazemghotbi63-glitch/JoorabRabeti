<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$core = file_get_contents($root . '/public/assets/css/core.css');
$tokens = file_get_contents($root . '/public/assets/css/design-tokens.css');
$layout = file_get_contents($root . '/views/layouts/main.php');

if (!is_string($core) || !is_string($tokens) || !is_string($layout)) {
    throw new RuntimeException('Unable to read footer canonical color token contract files.');
}

$start = strpos($core, '.r6-footer {');
$end = strpos($core, '.footer-line {', $start === false ? 0 : $start);
$close = $end === false ? false : strpos($core, '}', $end);

if ($start === false || $end === false || $close === false) {
    throw new RuntimeException('Unable to locate the footer CSS section.');
}

$footer = substr($core, $start, $close - $start + 1);

$tokenUses = [
    '--rbt-color-page-alt' => 2,
    '--rbt-color-text' => 1,
    '--rbt-color-border-gold' => 2,
    '--rbt-color-brand' => 4,
    '--rbt-color-gold' => 6,
    '--rbt-color-gold-soft' => 1,
    '--rbt-color-footer-muted' => 3,
];

$checks = [];
foreach ($tokenUses as $name => $count) {
    $checks[$name . ' has the expected footer consumers'] =
        substr_count($footer, 'var(' . $name . ')') === $count;
}

$checks += [
    'legacy color aliases are no longer used inside the footer section' =>
        !preg_match('/var\\(--(?:bg-alt|text|line-gold|brand|gold|gold-light)\\)/', $footer),
    'footer muted text token is centrally defined with its exact original value' =>
        substr_count($tokens, '--rbt-color-footer-muted: #7a6244;') === 1 &&
        !str_contains($footer, '#7a6244'),
    'single-use footer colors and shadow remain unchanged through canonical tokens' =>
        str_contains($footer, 'color: var(--rbt-core-text-logo-en);') &&
        str_contains($footer, 'box-shadow: 0 2px 8px var(--rbt-core-shadow-gold-line);') &&
        substr_count($tokens, '--rbt-core-text-logo-en: #8a6d2f;') === 1 &&
        substr_count($tokens, '--rbt-core-shadow-gold-line: rgba(201, 169, 97, 0.6);') === 1,
    'design tokens load before core footer styles' =>
        strpos($layout, "'/assets/css/design-tokens.css'") !== false &&
        strpos($layout, "'/assets/css/core.css'") !== false &&
        strpos($layout, "'/assets/css/design-tokens.css'") < strpos($layout, "'/assets/css/core.css'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " footer canonical color token check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Footer canonical color token checks passed." . PHP_EOL;
