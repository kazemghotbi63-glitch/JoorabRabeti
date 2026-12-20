<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$pages = [
    'public/admin/delivery.php',
    'public/admin/fulfillment.php',
];
$workflowCssPath = $root . '/public/assets/css/admin-shipping-workflow.css';
$workflowCss = file_get_contents($workflowCssPath);
if (!is_string($workflowCss)) {
    throw new RuntimeException('Unable to read semantic shipping workflow stylesheet.');
}

$checks = [];
foreach ($pages as $relativePath) {
    $source = file_get_contents($root . '/' . $relativePath);
    if (!is_string($source)) {
        throw new RuntimeException('Unable to read admin page: ' . $relativePath);
    }

    $checks[$relativePath . ' contains no malformed divclass tags'] =
        preg_match('/<divclass\\s*=/i', $source) === 0;
    $checks[$relativePath . ' contains no generated utility hash classes'] =
        preg_match('/rbt-u-[a-f0-9]+/', $source) === 0;
    $checks[$relativePath . ' loads semantic shipping workflow stylesheet'] =
        str_contains($source, 'admin-shipping-workflow.css');
    $checks[$relativePath . ' retains semantic success alert markup'] =
        str_contains($source, 'shipping-workflow__alert--success');
    $checks[$relativePath . ' retains semantic error alert markup'] =
        str_contains($source, 'shipping-workflow__alert--error');
}

$checks['semantic stylesheet defines shared alert components'] =
    str_contains($workflowCss, '.admin-body .shipping-workflow__alert--success') &&
    str_contains($workflowCss, '.admin-body .shipping-workflow__alert--error');
$checks['semantic stylesheet defines delivery and fulfillment components'] =
    str_contains($workflowCss, '.admin-body .delivery-workflow__stats-grid') &&
    str_contains($workflowCss, '.admin-body .fulfillment-workflow__stats-grid');
$checks['semantic stylesheet defines delivery dialog components'] =
    str_contains($workflowCss, '.admin-body .delivery-workflow__dialog') &&
    str_contains($workflowCss, '.admin-body .delivery-workflow__dialog-submit');
$checks['shipping workflow stylesheet consumes centralized status tokens'] =
    str_contains($workflowCss, 'var(--rbt-admin-shipping-color-success-surface)') &&
    str_contains($workflowCss, 'var(--rbt-admin-shipping-color-danger-surface)') &&
    preg_match('/#[0-9a-fA-F]{3,8}\\b|rgba?\\s*\\(/', $workflowCss) === 0;
$checks['semantic stylesheet contains no generated utility hash names'] =
    preg_match('/rbt-u-[a-f0-9]+/', $workflowCss) === 0;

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
