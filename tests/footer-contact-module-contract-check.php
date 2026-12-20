<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$read = static function (string $relativePath) use ($root): string {
    $content = file_get_contents($root . '/' . $relativePath);
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read ' . $relativePath);
    }
    return $content;
};

$core = $read('public/assets/css/core.css');
$footerCss = $read('public/assets/css/footer-contact.css');
$layout = $read('views/layouts/main.php');

preg_match('/^\\.r6-footer-contact\\s*\\{([^}]*)\\}/m', $core, $legacyWrapper);
preg_match('/@media \\(max-width: 980px\\)[\\s\\S]*?\\.r6-footer-contact\\s*\\{([^}]*)\\}/', $core, $mobileWrapper);
preg_match('/^\\.rbt-footer-contact-grid\\s*\\{([^}]*)\\}/m', $footerCss, $canonicalGrid);

$legacyChildSelectors = [
    '.r6-footer-contact-item',
    '.r6-footer-contact-icon',
    '.r6-footer-contact-body',
    '.r6-footer-contact-num',
];

$checks = [
    'core retains only the legacy footer wrapper spacing and separator' =>
        isset($legacyWrapper[1]) &&
        str_contains($legacyWrapper[1], 'padding: 30px 0;') &&
        str_contains($legacyWrapper[1], 'border-bottom: 1px solid var(--rbt-color-border-gold);') &&
        !str_contains($legacyWrapper[1], 'display:') &&
        !str_contains($legacyWrapper[1], 'grid-template-columns:') &&
        !str_contains($legacyWrapper[1], 'gap:'),
    'mobile core wrapper retains its vertical padding without duplicate grid declarations' =>
        isset($mobileWrapper[1]) &&
        str_contains($mobileWrapper[1], 'padding: 20px 0;') &&
        !str_contains($mobileWrapper[1], 'grid-template-columns:') &&
        !str_contains($mobileWrapper[1], 'gap:'),
    'unused legacy footer contact child selectors are removed from core' =>
        array_reduce($legacyChildSelectors, static fn (bool $ok, string $selector): bool => $ok && !str_contains($core, $selector), true),
    'dedicated footer module owns the active responsive grid' =>
        isset($canonicalGrid[1]) &&
        str_contains($canonicalGrid[1], 'display: grid;') &&
        str_contains($canonicalGrid[1], 'grid-template-columns: repeat(auto-fit,') &&
        str_contains($canonicalGrid[1], 'gap: var(--rbt-space-3);') &&
        str_contains($footerCss, '@media (max-width: 575px)'),
    'footer markup keeps the wrapper and all three contact cards' =>
        str_contains($layout, 'class="r6-footer-contact rbt-footer-contact-grid"') &&
        substr_count($layout, 'class="rbt-footer-contact-card"') === 3 &&
        str_contains($layout, 'class="rbt-footer-contact-phone rbt-footer-contact-phone--sales"') &&
        str_contains($layout, 'class="rbt-footer-contact-phone rbt-footer-contact-phone--showroom"') &&
        str_contains($layout, 'class="rbt-footer-contact-phone rbt-footer-contact-phone--factory"'),
    'footer module loads after core so it owns grid behavior' =>
        strpos($layout, "'/assets/css/core.css'") !== false &&
        strpos($layout, "'/assets/css/footer-contact.css'") !== false &&
        strpos($layout, "'/assets/css/core.css'") < strpos($layout, "'/assets/css/footer-contact.css'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " footer contact module check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Footer contact module checks passed." . PHP_EOL;
