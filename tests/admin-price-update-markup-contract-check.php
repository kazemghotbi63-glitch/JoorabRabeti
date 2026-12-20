<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/admin/price-update.php');
$css = file_get_contents($root . '/public/assets/css/admin-price-update.css');
$utilities = file_get_contents($root . '/public/assets/css/admin-utilities.css');

foreach (['page' => $page, 'CSS' => $css, 'utilities' => $utilities] as $label => $value) {
    if (!is_string($value)) {
        throw new RuntimeException('Unable to read price update ' . $label . '.');
    }
}

$checks = [
    'price update page contains no generated utility hash classes' =>
        preg_match('/rbt-u-[a-f0-9]+/', $page) === 0,
    'price update page contains no malformed tag/class attributes' =>
        preg_match('/<[a-zA-Z][a-zA-Z0-9:-]*class\\s*=|["\'](?:submit|button|reset)["\']class\\s*=/', $page) === 0,
    'price update page loads its semantic stylesheet' =>
        str_contains($page, 'admin-price-update.css'),
    'price update page uses semantic preview and apply components' =>
        str_contains($page, 'admin-price-update__preview-success') &&
        str_contains($page, 'admin-price-update__preview-error') &&
        str_contains($page, 'admin-price-update__apply-button'),
    'price update stylesheet contains no generated utility hash names' =>
        preg_match('/rbt-u-[a-f0-9]+/', $css) === 0,
    'price update stylesheet uses centralized success token' =>
        str_contains($css, 'var(--rbt-admin-instagram-color-success-surface)'),
    'price update stylesheet contains no hardcoded color literals' =>
        preg_match('/#[0-9a-fA-F]{3,8}\\b|rgba?\\s*\\(/', $css) === 0,
    'retired price update utility hashes are absent from the shared layer' =>
        preg_match('/rbt-u-(?:c33c314d|91557329|bb1dd619|a7bdc12c|c29ce6ba|bbce7079|dca65702|277bf5d|11f06159|a6f8cef3|423a26cb|6efe29c7|3914ce83|b3af5bef)/', $utilities) === 0,
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " price update CSS checks failed." . PHP_EOL);
    exit(1);
}

echo "Price update CSS checks passed." . PHP_EOL;
