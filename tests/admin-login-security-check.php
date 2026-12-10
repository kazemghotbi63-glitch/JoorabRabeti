<?php
declare(strict_types=1);

$auth = file_get_contents(dirname(__DIR__) . '/config/auth.php');
$needles = [
    "WHERE mobile = ?",
    "WHERE ip = ?",
    "success = 0",
    "NOW() - INTERVAL 15 MINUTE",
    'accountAttempts->execute(',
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
