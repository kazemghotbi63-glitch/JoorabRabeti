<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/admin/instagram.php');
$css = file_get_contents($root . '/public/assets/css/admin-instagram.css');
$utilities = file_get_contents($root . '/public/assets/css/admin-utilities.css');

foreach (['page' => $page, 'CSS' => $css, 'utilities' => $utilities] as $label => $value) {
    if (!is_string($value)) {
        throw new RuntimeException('Unable to read Instagram admin ' . $label . '.');
    }
}

$checks = [
    'Instagram admin markup has no generated utility hash classes' =>
        preg_match('/rbt-u-[a-f0-9]+/', $page) === 0,
    'Instagram admin markup has no malformed tag/class attributes' =>
        preg_match('/<[a-zA-Z][a-zA-Z0-9:-]*class\\s*=|["\'](?:submit|button|reset)["\']class\\s*=|["\']editIgModal["\']class\\s*=/', $page) === 0,
    'Instagram admin page loads the semantic stylesheet' =>
        str_contains($page, 'admin-instagram.css'),
    'Instagram admin page uses semantic upload and table components' =>
        str_contains($page, 'instagram-admin__upload-form') &&
        str_contains($page, 'instagram-admin__thumbnail') &&
        str_contains($page, 'instagram-admin__actions'),
    'Instagram stylesheet has no generated utility hash names' =>
        preg_match('/rbt-u-[a-f0-9]+/', $css) === 0,
    'Instagram stylesheet uses centralized success token' =>
        str_contains($css, 'var(--rbt-admin-instagram-color-success-surface)'),
    'Instagram stylesheet contains no hardcoded color literals' =>
        preg_match('/#[0-9a-fA-F]{3,8}\\b|rgba?\\s*\\(/', $css) === 0,
    'retired Instagram utility hashes are absent from the shared layer' =>
        preg_match('/rbt-u-(?:3eab38ab|a09da5f3|6f21a462|334dba3b|e655f2c4|e189a073|8481e7d5|41f4ee68|feba261a|a137ad01|18f21ddf|fcccc302|ec03af6f|384f055f|b239157f|554d0f0b|5aa949bc|5e04ab52|c03ab9ec|4e08c835|da1894ca|3688ae24|872272de|3de0c329|f3cacd38|88a89720|7830d708)/', $utilities) === 0,
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " Instagram admin CSS checks failed." . PHP_EOL);
    exit(1);
}

echo "Instagram admin CSS checks passed." . PHP_EOL;
