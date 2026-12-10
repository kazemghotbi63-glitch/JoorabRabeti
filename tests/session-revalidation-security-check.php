<?php
declare(strict_types=1);

$authPath = dirname(__DIR__) . '/config/auth.php';
$auth = file_get_contents($authPath);
if (!is_string($auth)) {
    fwrite(STDERR, "Unable to read auth.php" . PHP_EOL);
    exit(1);
}

$checks = [
    'administrator sessions bypass the 60-second cache' =>
        str_contains($auth, '(!$isAdminSession') &&
        str_contains($auth, '$expectedRole = $isAdminSession ? \'admin\' : \'customer\';'),
    'database validation failures destroy the session' =>
        str_contains($auth, "error_log('[session-validity]") &&
        preg_match("/error_log\\('\\[session-validity\\].*?logout_session\\(\\);/s", $auth) === 1,
    'password fingerprint is still compared securely' =>
        str_contains($auth, 'hash_equals((string)$_SESSION[\'pw_fp\']'),
    'four-character customer password minimum remains unchanged' =>
        str_contains($auth, 'strlen($password) < 4') &&
        str_contains($auth, "strlen($d['password'] ?? '') < 4"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    if (!$passed) {
        $failed[] = $label;
    }
}
if ($failed) {
    fwrite(STDERR, "Session security checks failed: " . implode('; ', $failed) . PHP_EOL);
    exit(1);
}
echo "Session revalidation security checks passed." . PHP_EOL;
