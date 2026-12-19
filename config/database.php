<?php
require_once __DIR__ . '/bootstrap.php';

/* تنظیمات دیتابیس از فایل محیط جاری خوانده می‌شوند. */
if (!defined('DB_HOST')) {
    define('DB_HOST', trim((string)env('DB_HOST', '127.0.0.1')));
}
if (!defined('DB_PORT')) {
    define('DB_PORT', (int)env('DB_PORT', '3306'));
}
if (!defined('DB_NAME')) {
    define('DB_NAME', trim((string)env('DB_NAME', 'sock_b2b')));
}
if (!defined('DB_USER')) {
    define('DB_USER', trim((string)env('DB_USER', '')));
}
if (!defined('DB_PASS')) {
    define('DB_PASS', (string)env('DB_PASS', ''));
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (DB_HOST === '' || DB_NAME === '' || DB_USER === '') {
        error_log('Database configuration is incomplete for APP_ENV=' . APP_ENV . '. Check the matching .env file.');
        throw new RuntimeException('تنظیمات اتصال به پایگاه داده کامل نیست.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT > 0 ? DB_PORT : 3306,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_PERSISTENT         => false,
        ]);
    } catch (PDOException $exception) {
        /* جزئیات فقط در لاگ سرور ثبت می‌شود؛ رمز عبور هرگز لاگ نمی‌شود. */
        error_log(sprintf(
            'Database connection failed (env=%s, host=%s, db=%s, user=%s): %s',
            APP_ENV,
            DB_HOST,
            DB_NAME,
            DB_USER,
            $exception->getMessage()
        ));
        throw new RuntimeException('اتصال به پایگاه داده برقرار نشد. تنظیمات دیتابیس این محیط را بررسی کنید.', 0, $exception);
    }

    return $pdo;
}
