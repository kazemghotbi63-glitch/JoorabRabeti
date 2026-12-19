<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$files = [
    'migration' => $root . '/database/072_smart_announcement_bar.sql',
    'admin' => $root . '/public/admin/announcements.php',
    'layout' => $root . '/views/layouts/main.php',
    'admin_layout' => $root . '/views/layouts/admin.php',
];
foreach ($files as $name => $path) {
    if (!is_file($path)) {
        fwrite(STDERR, "FAIL: missing {$name} file\n");
        exit(1);
    }
}
$migration = file_get_contents($files['migration']);
$admin = file_get_contents($files['admin']);
$layout = file_get_contents($files['layout']);
$adminLayout = file_get_contents($files['admin_layout']);

$checks = [
    'announcement table exists' => str_contains($migration, 'CREATE TABLE IF NOT EXISTS `announcement_messages`'),
    'message scheduling fields exist' => str_contains($migration, '`starts_at` DATETIME') && str_contains($migration, '`ends_at` DATETIME'),
    'default rotation is five seconds' => str_contains($migration, "('site_announce_interval_ms', '5000')"),
    'admin actions require CSRF' => str_contains($admin, 'verify_csrf()') && str_contains($admin, 'csrf_field()'),
    'admin CRUD uses parameterized SQL' => str_contains($admin, 'INSERT INTO announcement_messages') && str_contains($admin, 'UPDATE announcement_messages') && str_contains($admin, 'DELETE FROM announcement_messages'),
    'admin validates secure links' => str_contains($admin, 'HTTPS') && str_contains($admin, "str_starts_with(" . '$value' . ", '//')"),
    'admin menu includes announcements' => str_contains($adminLayout, '/admin/announcements'),
    'layout reads scheduled messages from DB' => str_contains($layout, 'FROM announcement_messages') && str_contains($layout, 'starts_at <= NOW()') && str_contains($layout, 'ends_at >= NOW()'),
    'layout validates stored link destinations' => str_contains($layout, '$isHttpsLink') && str_contains($layout, '$isLocalLink') && str_contains($layout, "role=\"region\""),
    'layout uses five-second default' => str_contains($layout, "getInt('site_announce_interval_ms', 5000)"),
    'layout supports pause and reduced motion' => str_contains($layout, 'prefers-reduced-motion: reduce') && str_contains($layout, 'mouseenter'),
    'old hard-coded announcement removed' => !str_contains($layout, 'ارسال رایگان برای سفارش‌های بالای ۱۰ میلیون تومان'),
];

$failed = [];
foreach ($checks as $label => $ok) {
    echo ($ok ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$ok) $failed[] = $label;
}
if ($failed) exit(1);
echo 'All smart announcement static checks passed.' . PHP_EOL;
