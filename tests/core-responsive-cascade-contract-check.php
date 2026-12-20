<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/core.css');

if (!is_string($css)) {
    throw new RuntimeException('Unable to read core stylesheet.');
}

$checks = [
    'base header height and container inline padding remain canonical' =>
        preg_match('/^\\.header-inner\\s*\\{[^}]*height:\\s*55px;/m', $css) === 1 &&
        preg_match('/^\\.container\\s*\\{[^}]*padding-inline:\\s*2px;/m', $css) === 1,
    'tablet breakpoint does not repeat unchanged base header and container values' =>
        preg_match('/@media \\(max-width: 980px\\)\\s*\\{[^}]*\\.header-inner|@media \\(max-width: 980px\\)\\s*\\{[^}]*\\.container/', $css) === 0,
    'footer single-column grid declaration has one owner at the wider breakpoint' =>
        substr_count($css, ".r6-footer-top {\n    grid-template-columns: 1fr;\n  }") === 1,
    'narrow footer breakpoint keeps spacing without re-declaring its two-column grid' =>
        substr_count($css, ".r6-footer-cols {\n    gap: 22px 12px;\n  }") === 1 &&
        substr_count($css, ".r6-footer-cols {\n    grid-template-columns: repeat(2, 1fr);\n    gap: 22px 12px;\n  }") === 0,
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " core responsive cascade contract check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Core responsive cascade contract checks passed." . PHP_EOL;
