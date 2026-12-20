<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/admin/integrity-audit.php');
$css = file_get_contents($root . '/public/assets/css/admin-integrity-audit.css');
$utilities = file_get_contents($root . '/public/assets/css/admin-utilities.css');

foreach (['page' => $page, 'CSS' => $css, 'utilities' => $utilities] as $label => $value) {
    if (!is_string($value)) {
        throw new RuntimeException('Unable to read integrity audit ' . $label . '.');
    }
}

$checks = [
    'integrity audit page contains no generated utility hash classes' =>
        preg_match('/rbt-u-[a-f0-9]+/', $page) === 0,
    'integrity audit page loads its semantic stylesheet' =>
        str_contains($page, 'admin-integrity-audit.css'),
    'integrity audit page uses semantic page and check components' =>
        str_contains($page, 'integrity-audit__page') &&
        str_contains($page, 'integrity-audit__check-card') &&
        str_contains($page, 'integrity-audit__samples-table'),
    'semantic stylesheet contains no generated utility hash names' =>
        preg_match('/rbt-u-[a-f0-9]+/', $css) === 0,
    'semantic stylesheet uses centralized report tokens' =>
        str_contains($css, 'var(--rbt-admin-report-color-info-surface)') &&
        str_contains($css, 'var(--rbt-admin-integrity-color-ink)'),
    'semantic stylesheet contains no hardcoded color literals' =>
        preg_match('/#[0-9a-fA-F]{3,8}\\b|rgba?\\s*\\(/', $css) === 0,
    'retired integrity utility hashes are absent from the shared layer' =>
        preg_match('/rbt-u-(?:cdb07922|ec129079|582d5818|7711ae5a|35b75def|43e86f61|e72bd173|ba1fd05e|4b9f6148|df260880|4276b228|608c2c8f|67563604|ba022d00|c2d33573|dd179e5c|f397c0b5|1a3a7443|2b5c5bde)/', $utilities) === 0,
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " integrity audit CSS checks failed." . PHP_EOL);
    exit(1);
}

echo "Integrity audit CSS checks passed." . PHP_EOL;
