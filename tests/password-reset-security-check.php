<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$checks = [
    'config/auth.php' => [
        'password_hash($code, PASSWORD_DEFAULT)',
        'code_hash',
        'information_schema.COLUMNS',
        "COLUMN_NAME IN ('token', 'code')",
        '$legacyNullable[\'token\'] ? null',
        '$legacyNullable[\'code\'] ? null',
        'VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))',
    ],
    'public/assets/js/app.js' => [
        '!/^\\d{4,}$/.test(p1)',
    ],
    'views/layouts/main.php' => [
        'id="loginPassword" dir="ltr"',
        'pattern="[0-9]{4,}" minlength="4"',
    ],
    'public/api/forgot-password.php' => [
        'password_verify($code, (string)$candidate[\'code_hash\'])',
        'FOR UPDATE',
        'code_hash = NULL',
        'password.reset',
        "channel !== 'sms'",
        "role = 'customer'",
        "is_active = 1",
        'code_hash IS NOT NULL',
    ],
    'database/084_password_resets_hash.sql' => [
        'ADD COLUMN `code_hash` VARCHAR(255)',
        'SET `used_at` = NOW()',
        'MODIFY `code` VARCHAR(6) NULL',
    ],
    '.gitignore' => [
        '.env',
        '!.env.example',
        '/vendor/',
        '*.log',
    ],
];

$failures = [];
foreach ($checks as $relative => $needles) {
    $path = $root . '/' . $relative;
    if (!is_file($path)) {
        $failures[] = "Missing file: {$relative}";
        continue;
    }
    $content = file_get_contents($path);
    foreach ($needles as $needle) {
        if (!str_contains($content, $needle)) {
            $failures[] = "Missing expected marker in {$relative}: {$needle}";
        }
    }
}

$forgot = file_get_contents($root . '/public/api/forgot-password.php');
if (str_contains($forgot, 'AND code = ?')) {
    $failures[] = 'Legacy plaintext password-reset code comparison remains.';
}

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "Password reset security checks passed." . PHP_EOL;
