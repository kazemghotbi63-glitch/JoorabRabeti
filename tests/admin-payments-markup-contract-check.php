<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/admin/payments.php');
$css = file_get_contents($root . '/public/assets/css/admin-payments.css');
$utilities = file_get_contents($root . '/public/assets/css/admin-utilities.css');

foreach (['page' => $page, 'CSS' => $css, 'utilities' => $utilities] as $label => $value) {
    if (!is_string($value)) {
        throw new RuntimeException('Unable to read admin payments ' . $label . '.');
    }
}

$checks = [
    'payments page contains no generated utility hash classes' =>
        preg_match('/rbt-u-[a-f0-9]+/', $page) === 0,
    'payments page loads its semantic stylesheet' =>
        str_contains($page, 'admin-payments.css'),
    'payments page uses semantic settlement and verification components' =>
        str_contains($page, 'admin-payments__settlement-panel') &&
        str_contains($page, 'admin-payments__verification-form') &&
        str_contains($page, 'admin-payments__status-note'),
    'payments stylesheet contains no generated utility hash names' =>
        preg_match('/rbt-u-[a-f0-9]+/', $css) === 0,
    'payments stylesheet uses centralized payment color tokens' =>
        str_contains($css, 'var(--rbt-admin-payments-color-info-surface)') &&
        str_contains($css, 'var(--rbt-admin-payments-color-action)'),
    'payments stylesheet contains no hardcoded color literals' =>
        preg_match('/#[0-9a-fA-F]{3,8}\\b|rgba?\\s*\\(/', $css) === 0,
    'retired payment utility hashes are absent from the shared layer' =>
        preg_match('/rbt-u-(?:69d147ff|269732b3|9491b8d8|522cec64|22b8f87e|6dfafff8|2438bc3|d36c98a5|e5cc2184|2aa5cbda|94dbcec6|96d98b5d|754c3f93|113cac)/', $utilities) === 0,
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " admin payments CSS checks failed." . PHP_EOL);
    exit(1);
}

echo "Admin payments CSS checks passed." . PHP_EOL;
