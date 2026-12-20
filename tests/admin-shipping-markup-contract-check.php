<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$pages = [
    'public/admin/delivery.php',
    'public/admin/fulfillment.php',
];
$utilityCssPath = $root . '/public/assets/css/admin-utilities.css';
$utilityCss = file_get_contents($utilityCssPath);
if (!is_string($utilityCss)) {
    throw new RuntimeException('Unable to read admin utility stylesheet.');
}

$checks = [];
foreach ($pages as $relativePath) {
    $source = file_get_contents($root . '/' . $relativePath);
    if (!is_string($source)) {
        throw new RuntimeException('Unable to read admin page: ' . $relativePath);
    }

    $checks[$relativePath . ' contains no malformed divclass tags'] =
        preg_match('/<divclass\\s*=/i', $source) === 0;
    $checks[$relativePath . ' retains success alert markup'] =
        str_contains($source, '<div class="alert alert-success rbt-u-9def31d">');
    $checks[$relativePath . ' retains error alert markup'] =
        str_contains($source, '<div class="alert alert-error rbt-u-cf63362f">');
}

$checks['shared success alert utility rule exists'] =
    str_contains($utilityCss, '.admin-body .rbt-u-9def31d');
$checks['shared error alert utility rule exists'] =
    str_contains($utilityCss, '.admin-body .rbt-u-cf63362f');

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " admin shipping markup checks failed." . PHP_EOL);
    exit(1);
}

echo "Admin shipping markup checks passed." . PHP_EOL;
