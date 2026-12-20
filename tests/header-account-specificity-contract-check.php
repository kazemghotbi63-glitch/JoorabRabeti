<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/header-refinements.css');
$layout = file_get_contents($root . '/views/layouts/main.php');
$core = file_get_contents($root . '/public/assets/css/core.css');

if (!is_string($css) || !is_string($layout) || !is_string($core)) {
    throw new RuntimeException('Unable to read header account specificity contract files.');
}

preg_match('/^\\.r6-header-account\\s*\\{([^}]*)\\}/m', $css, $accountRule);
preg_match('/^\\.r6-header-account \\.header-account-name\\s*\\{([^}]*)\\}/m', $css, $nameRule);

$checks = [
    'header account uses inline-flex without important' =>
        isset($accountRule[1]) &&
        str_contains($accountRule[1], 'display: inline-flex;') &&
        !str_contains($accountRule[1], '!important'),
    'account name keeps its scoped display rule with higher specificity' =>
        isset($nameRule[1]) &&
        str_contains($nameRule[1], 'display: inline-flex;') &&
        str_contains($layout, 'class="header-user-vip r6-header-account"') &&
        str_contains($layout, 'class="header-account-name"'),
    'mobile core hide rule is intentionally overridden by the later scoped account rule' =>
        preg_match('/\\.header-account-name,\\s*\\.header-account-logout,\\s*\\.header-account-btn\\s*\\{[^}]*display:\\s*none;/', $core) === 1 &&
        strpos($layout, "'/assets/css/header-refinements.css'") !== false &&
        strpos($layout, '$pageCss ?? []') !== false &&
        strpos($layout, '$pageCss ?? []') < strpos($layout, "'/assets/css/header-refinements.css'"),
    'logout control remains styled and retains its mobile dimensions' =>
        str_contains($css, '.r6-header-logout {') &&
        str_contains($css, 'min-width: 46px;') &&
        str_contains($css, 'min-width: 42px;') &&
        str_contains($css, 'height: 27px;'),
    'header refinements stylesheet has no remaining important declarations' =>
        !str_contains($css, '!important'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " header account specificity check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Header account specificity checks passed." . PHP_EOL;
