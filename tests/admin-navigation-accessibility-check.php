<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$layout = file_get_contents($root . '/views/layouts/admin.php');
$customers = file_get_contents($root . '/public/admin/customers.php');
$js = file_get_contents($root . '/public/assets/js/admin.js');
$css = file_get_contents($root . '/public/assets/css/admin.css');

$checks = [
    'admin layout has a skip link to the main content' =>
        str_contains($layout, 'href="#adminMain"') &&
        str_contains($layout, 'id="adminMain" tabindex="-1"'),
    'admin navigation includes a labelled menu search field' =>
        str_contains($layout, 'id="adminMenuSearch"') &&
        str_contains($layout, 'جستجو در منوی مدیریت'),
    'collapsed admin sections are hidden from assistive technology and tab order' =>
        str_contains($layout, 'aria-hidden="<?= $sectionHasActive ? \'false\' : \'true\' ?>"') &&
        str_contains($layout, '\'inert\''),
    'admin sidebar announces hidden state when closed on mobile' =>
        str_contains($js, 'sidebar.inert = closed') &&
        str_contains($js, 'setAttribute("aria-hidden", closed ? "true" : "false")'),
    'admin menu search filters links and displays an empty state' =>
        str_contains($js, 'function filterAdminMenu()') &&
        str_contains($js, 'menuNoResults.hidden'),
    'mobile admin menu traps focus and supports Escape close' =>
        str_contains($js, 'event.key === "Tab"') &&
        str_contains($js, 'event.key === "Escape"'),
    'accordion updates inert and aria-hidden when opening or closing' =>
        str_contains($js, 'sectionBody.inert = true') &&
        str_contains($js, 'sectionBody.inert = false'),
    'customer page records the highest customer ID already viewed' =>
        str_contains($customers, "SELECT COALESCE(MAX(id), 0) FROM companies") &&
        str_contains($customers, "\$_SESSION['admin_seen_customer_id']"),
    'customer badge counts only pending customers newer than the seen watermark' =>
        str_contains($layout, "\$_SESSION['admin_seen_customer_id']") &&
        str_contains($layout, "status = 'pending' AND id > "),
    'admin CSS cache key is refreshed' =>
        str_contains($layout, 'admin.css?v=1018'),
    'admin menu has visible focus and reduced-motion support' =>
        str_contains($css, '.admin-nav-section-head:focus-visible') &&
        str_contains($css, 'prefers-reduced-motion: reduce'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}
if ($failed) {
    fwrite(STDERR, count($failed) . " admin navigation checks failed." . PHP_EOL);
    exit(1);
}
echo "All admin navigation checks passed." . PHP_EOL;
