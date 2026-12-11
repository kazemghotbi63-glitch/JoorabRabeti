<?php
declare(strict_types=1);

$authPath = dirname(__DIR__) . '/config/auth.php';
$auth = file_get_contents($authPath);
$registerPage = file_get_contents(dirname(__DIR__) . '/public/register.php');
$registerApi = file_get_contents(dirname(__DIR__) . '/public/api/register.php');
if (!is_string($auth) || !is_string($registerPage) || !is_string($registerApi)) {
    fwrite(STDERR, "Unable to read auth.php" . PHP_EOL);
    exit(1);
}

$checks = [
    'administrator sessions bypass the 60-second cache' =>
        preg_match('~if\s*\(\s*!\$isAdminSession\s*&&\s*\(int\)\(\$_SESSION\[.pw_checked_at.~s', $auth) === 1,
    'database validation failures destroy the session' =>
        str_contains($auth, "error_log('[session-validity]") &&
        preg_match('~error_log\(.*?logout_session\(\);~s', $auth) === 1,
    'password fingerprint is still compared securely' =>
        str_contains($auth, 'hash_equals((string)$_SESSION[\'pw_fp\']'),
    'customer PIN is exactly four digits in both registration entry points' =>
        str_contains($registerPage, "preg_match('/^\\\\d{4}$/', \$password)") &&
        str_contains($registerApi, "preg_match('/^\\\\d{4}$/', \$password)") &&
        str_contains($registerPage, 'رمز عبور باید دقیقاً ۴ رقم باشد.') &&
        str_contains($registerApi, 'رمز عبور باید دقیقاً ۴ رقم باشد.'),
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
