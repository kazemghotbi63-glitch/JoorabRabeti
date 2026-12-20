<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/admin/profile.php');
$css = file_get_contents($root . '/public/assets/css/admin-profile.css');
$utilities = file_get_contents($root . '/public/assets/css/admin-utilities.css');

foreach (['page' => $page, 'CSS' => $css, 'utilities' => $utilities] as $label => $value) {
    if (!is_string($value)) {
        throw new RuntimeException('Unable to read admin profile ' . $label . '.');
    }
}

$checks = [
    'profile page contains no generated utility hash classes' =>
        preg_match('/rbt-u-[a-f0-9]+/', $page) === 0,
    'profile page contains no malformed divclass or attribute spacing' =>
        preg_match('/<[a-zA-Z][a-zA-Z0-9:-]*class\\s*=|["\'][^"\']*["\']class\\s*=/', $page) === 0,
    'profile page loads its semantic stylesheet' =>
        str_contains($page, 'admin-profile.css'),
    'profile page uses semantic account and mobile verification components' =>
        str_contains($page, 'admin-profile__columns') &&
        str_contains($page, 'admin-profile__mobile-form--verify') &&
        str_contains($page, 'admin-profile__alert--success'),
    'profile stylesheet contains no generated utility hash names' =>
        preg_match('/rbt-u-[a-f0-9]+/', $css) === 0,
    'profile stylesheet consumes centralized success and danger tokens' =>
        str_contains($css, 'var(--rbt-admin-shipping-color-success-surface)') &&
        str_contains($css, 'var(--rbt-admin-shipping-color-danger-surface)'),
    'profile stylesheet contains no hardcoded color literals' =>
        preg_match('/#[0-9a-fA-F]{3,8}\\b|rgba?\\s*\\(/', $css) === 0,
    'retired profile utility hashes are absent from the shared layer' =>
        preg_match('/rbt-u-(?:6bb03402|a42dc5bd|1ac218c|ea555823|150738e9|a26eda54|89581fa8|22280f99|e461830f|3fabcb66|5dc6bb38|d01e5a1b|d3168e1f|97398913|af994f4b)/', $utilities) === 0,
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " admin profile CSS checks failed." . PHP_EOL);
    exit(1);
}

echo "Admin profile CSS checks passed." . PHP_EOL;
