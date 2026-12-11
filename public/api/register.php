<?php
/* ═══════════════════════════════════════════════════════════════════
 *  RABETI — API ثبت‌نام مشتری
 *  ثبت‌نام با موبایل و رمز عبور؛ ستون‌های شناسه مالیاتی حفظ می‌شوند.
 *  CSRF fallback (اگر auth.php تابع را تعریف نکرد)
 * ═══════════════════════════════════════════════════════════════════ */
/* ═══ Auto-detect bootstrap (اصلاح‌شده برای هاست) ═══ */
$__bp = [
    __DIR__ . '/../../config/bootstrap.php',       // public/config/bootstrap.php (رایج‌ترین)
    __DIR__ . '/../config/bootstrap.php',          // api/config/bootstrap.php
    dirname(__DIR__, 2) . '/config/bootstrap.php', // ریشه پروژه/config/bootstrap.php
    dirname(__DIR__, 3) . '/config/bootstrap.php', // یک پله بالاتر
    __DIR__ . '/../../sock-b2b/config/bootstrap.php', // حالت لوکال شما
];

$__found = false;
foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        $__found = true;
        break;
    }
}
unset($__bp, $__b);

if (!$__found) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode([
        'ok' => false, 
        'error' => 'سرویس موقتاً در دسترس نیست.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';

header('Content-Type: application/json; charset=utf-8');

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ═══ CSRF fallback ═══ */
if (!function_exists('verify_csrf')) {
    function verify_csrf(?string $token = null): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $token
            ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

        $sessionToken = $_SESSION['csrf_token'] ?? null;

        if (
            !is_string($token) || $token === ''
            || !is_string($sessionToken) || $sessionToken === ''
            || !hash_equals($sessionToken, $token)
        ) {
            http_response_code(419);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'    => false,
                'error' => 'توکن امنیتی نامعتبر است. صفحه را رفرش کنید.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}

/* ═══ Helper: تبدیل ارقام فارسی/عربی به انگلیسی ═══ */
$toEnDigits = static function (string $s): string {
    return strtr($s, [
        '۰' => '0',
        '۱' => '1',
        '۲' => '2',
        '۳' => '3',
        '۴' => '4',
        '۵' => '5',
        '۶' => '6',
        '۷' => '7',
        '۸' => '8',
        '۹' => '9',
        '٠' => '0',
        '١' => '1',
        '٢' => '2',
        '٣' => '3',
        '٤' => '4',
        '٥' => '5',
        '٦' => '6',
        '٧' => '7',
        '٨' => '8',
        '٩' => '9',
    ]);
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'متد درخواست نامعتبر است.'], 405);
}

verify_csrf();

try {
    $customerType = 'individual';
    $fullName     = trim((string)($_POST['full_name']     ?? ''));
    $companyName  = trim((string)($_POST['company_name']  ?? ''));
    $mobile       = $toEnDigits(trim((string)($_POST['mobile'] ?? '')));
    $password     = (string)($_POST['password']  ?? '');
    $password2    = (string)($_POST['password2'] ?? '');
    $taxData = [
        'legal_name' => trim((string)($_POST['legal_name'] ?? '')),
        'registration_no' => trim((string)($_POST['registration_no'] ?? '')),
        'postal_code' => $toEnDigits(trim((string)($_POST['postal_code'] ?? ''))),
        'province' => trim((string)($_POST['province'] ?? '')),
        'city' => trim((string)($_POST['city'] ?? '')),
        'address' => trim((string)($_POST['address'] ?? '')),
    ];

    if ($fullName === '') {
        json_response(['ok' => false, 'error' => 'نام و نام خانوادگی را وارد کنید.'], 422);
    }
    if (!preg_match('/^09\d{9}$/', $mobile)) {
        json_response(['ok' => false, 'error' => 'شماره موبایل صحیح نیست.'], 422);
    }
    if (!preg_match('/^\\d{4,}$/', $password)) {
        json_response(['ok' => false, 'error' => 'رمز عبور باید حداقل ۴ رقم باشد.'], 422);
    }
    if ($password !== $password2) {
        json_response(['ok' => false, 'error' => 'تکرار رمز عبور صحیح نیست.'], 422);
    }

    // جلوگیری از ثبت‌نام انبوه: محدودیت مستقل برای IP و شماره موبایل.
    $registrationIp = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (
        rate_limit_exceeded('register_ip', $registrationIp, 10, 3600) ||
        rate_limit_exceeded('register_mobile', $mobile, 3, 3600)
    ) {
        header('Retry-After: 3600');
        json_response(['ok' => false, 'error' => 'تعداد درخواست‌های ثبت‌نام بیش از حد مجاز است. یک ساعت دیگر دوباره تلاش کنید.'], 429);
    }
    rate_limit_hit('register_ip', $registrationIp);
    rate_limit_hit('register_mobile', $mobile);

    $result = register_customer(
        $fullName,
        $companyName,
        $mobile,
        $password,
        '',
        $customerType,
        $taxData
    );

    if (!$result['ok']) {
        json_response($result, 409);
    }

    $pendingRef = strtoupper(trim((string)($_SESSION['pending_marketer_ref'] ?? '')));
    $pendingType = (string)($_SESSION['pending_marketer_type'] ?? '');
    $redirect = '/?registered=1';
    if (in_array($pendingType, ['marketer', 'assistant'], true)) {
        $redirect = '/marketer?type=' . rawurlencode($pendingType);
        if ($pendingRef !== '' && preg_match('/^[A-Z0-9]{6,24}$/', $pendingRef)) {
            $redirect .= '&ref=' . rawurlencode($pendingRef);
        }
    }
    json_response([
        'ok'       => true,
        'role'     => 'customer',
        'name'     => $result['name'] ?? $fullName,
        'id'       => $result['id']   ?? null,
        'redirect' => $redirect
    ], 200);
} catch (PDOException $e) {
    error_log('REGISTER PDO ERROR: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'خطای پایگاه داده هنگام ثبت‌نام.'], 500);
} catch (Throwable $e) {
    error_log('REGISTER ERROR: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'خطای سرور هنگام ثبت‌نام.'], 500);
}
