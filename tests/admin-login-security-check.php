<?php
declare(strict_types=1);

$auth = file_get_contents(dirname(__DIR__) . '/config/auth.php');
$needles = [
    "WHERE mobile = ?",
    "WHERE ip = ?",
    "success = 0",
    "NOW() - INTERVAL 15 MINUTE",
    "rate_limit_exceeded('admin_login_mobile', \$mobile, 5, 900)",
    "rate_limit_exceeded('admin_login_ip', \$ip, 15, 900)",
    "rate_limit_hit('admin_login_mobile', \$mobile)",
    '[$mobile]',
];
$missing = [];
foreach ($needles as $needle) {
    if (!str_contains($auth, $needle)) {
        $missing[] = $needle;
    }
}
if ($missing) {
    fwrite(STDERR, "Missing admin login protection: " . implode(', ', $missing) . PHP_EOL);
    exit(1);
}
echo "Admin login rate-limit checks passed." . PHP_EOL;
