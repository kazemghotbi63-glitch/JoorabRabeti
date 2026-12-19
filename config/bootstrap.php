<?php
/* Bootstrap مشترک پروژه رابطی: مسیرها، تشخیص محیط، تنظیمات و زمان. */

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

if (!defined('PUBLIC_PATH')) {
    $hostPublic = dirname(ROOT_PATH) . '/public_html';
    define('PUBLIC_PATH', is_dir($hostPublic) ? $hostPublic : ROOT_PATH . '/public');
}

/* تشخیص محیط:
 * 1) متغیر APP_ENV تعریف‌شده در خود سرور اولویت دارد.
 * 2) در غیر این صورت hostnameهای محلی، local هستند.
 * 3) اجرای CLI روی ویندوز local و روی Linux production در نظر گرفته می‌شود.
 */
if (!defined('APP_ENV')) {
    $serverEnv = getenv('APP_ENV');
    if ($serverEnv === false || trim($serverEnv) === '') {
        $serverEnv = $_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? '';
    }

    if (is_string($serverEnv) && in_array(strtolower(trim($serverEnv)), ['local', 'production'], true)) {
        $detectedEnv = strtolower(trim($serverEnv));
    } else {
        $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
        $host = preg_replace('/:\\d+$/', '', $host);
        $isLocalHost = $host === ''
            ? (PHP_OS_FAMILY === 'Windows')
            : ($host === 'localhost'
                || $host === '127.0.0.1'
                || $host === '::1'
                || str_ends_with($host, '.localhost')
                || str_ends_with($host, '.local')
                || str_ends_with($host, '.test'));
        $detectedEnv = $isLocalHost ? 'local' : 'production';
    }

    define('APP_ENV', $detectedEnv);
}

/* تابع env: متغیرهای واقعی سیستم بر مقادیر فایل تنظیمات اولویت دارند. */
if (!function_exists('env')) {
    function env(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);
        if ($value !== false) {
            return (string)$value;
        }
        if (array_key_exists($key, $_ENV)) {
            return (string)$_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER)) {
            return (string)$_SERVER[$key];
        }
        return $default;
    }
}

/* ابتدا فایل مخصوص محیط و در نبود آن، فایل قدیمی .env خوانده می‌شود. */
if (!defined('ENV_LOADED')) {
    define('ENV_LOADED', true);

    $environmentFile = ROOT_PATH . '/.env.' . APP_ENV;
    $legacyEnvFile = ROOT_PATH . '/.env';
    $envFile = is_readable($environmentFile) ? $environmentFile : $legacyEnvFile;

    if (is_readable($envFile)) {
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }
            if (!str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ($key === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }

            if (strlen($value) >= 2) {
                $first = $value[0];
                $last = $value[strlen($value) - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                }
            }

            /* مقادیر تعریف‌شده در محیط سیستم هرگز با فایل جایگزین نمی‌شوند. */
            if (getenv($key) === false && !array_key_exists($key, $_ENV) && !array_key_exists($key, $_SERVER)) {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
                putenv($key . '=' . $value);
            }
        }
    }
}

/* منطقه زمانی واحد پروژه */
if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', env('APP_TIMEZONE', 'Asia/Tehran') ?: 'Asia/Tehran');
}
date_default_timezone_set(APP_TIMEZONE);

/* آدرس اصلی سایت */
if (!defined('SITE_URL')) {
    $siteUrlEnv = trim((string)env('SITE_URL', ''));
    define('SITE_URL', $siteUrlEnv !== '' ? rtrim($siteUrlEnv, '/') : 'https://joorabrabeti.ir');
}

/* توابع کمکی مشترک */
require_once ROOT_PATH . '/config/helpers.php';

/* توابع تاریخ شمسی */
require_once ROOT_PATH . '/app/services/jalali.php';
