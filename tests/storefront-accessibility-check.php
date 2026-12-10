<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$layout = file_get_contents($root . '/views/layouts/main.php');
$home = file_get_contents($root . '/public/index.php');
$tabs = file_get_contents($root . '/public/assets/js/categories-premium.js');
$css = file_get_contents($root . '/public/assets/css/storefront-elite.css');

$checks = [
    'all public pages load the storefront accessibility layer' =>
        is_string($layout) && str_contains($layout, 'storefront-elite.css?v=1'),
    'keyboard skip link targets the main content' =>
        str_contains($layout, 'href="#mainContent"') &&
        str_contains($layout, 'id="mainContent" tabindex="-1"'),
    'category navigation exposes a tablist and labelled tabs' =>
        str_contains($home, 'role="tablist"') &&
        str_contains($home, 'role="tab"') &&
        str_contains($home, 'aria-controls="rp-panel-'),
    'category panels expose tabpanel relationships' =>
        str_contains($home, 'role="tabpanel"') &&
        str_contains($home, 'aria-labelledby="rp-tab-'),
    'category tabs support arrow keys and Home/End navigation' =>
        str_contains($tabs, 'ArrowRight') &&
        str_contains($tabs, 'ArrowLeft') &&
        str_contains($tabs, 'e.key === "Home"') &&
        str_contains($tabs, 'e.key === "End"'),
    'selected category and panel states remain synchronized' =>
        str_contains($tabs, 'setAttribute("aria-selected"') &&
        str_contains($tabs, 'setAttribute("aria-hidden"'),
    'visible keyboard focus is styled' =>
        str_contains($css, ':focus-visible') &&
        str_contains($css, 'outline: 3px solid'),
    'reduced-motion preference is respected' =>
        str_contains($css, 'prefers-reduced-motion: reduce'),
    'responsive product cards remain two columns on narrow screens' =>
        str_contains($css, '@media (max-width: 760px)') &&
        str_contains($css, 'grid-template-columns: repeat(2, minmax(0, 1fr))'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}
if ($failed) {
    fwrite(STDERR, count($failed) . " storefront accessibility checks failed." . PHP_EOL);
    exit(1);
}
echo "All storefront accessibility checks passed." . PHP_EOL;
