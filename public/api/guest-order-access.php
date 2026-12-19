<?php
declare(strict_types=1);

/* ورود امن مهمان به سوابق سفارش‌ها؛ بدون رمز ثابت و بدون ثبت‌نام دستی. */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        break;
    }
}
unset($__bp, $__b);

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/settings.php';
require_once ROOT_PATH . '/app/services/SmsService.php';

header('Content-Type: application/json; charset=utf-8');

function guestOrderAccessResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function guestOrderAccessMobile(string $mobile): string
{
    $mobile = strtr(trim($mobile), [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4',
        '۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
        '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
    ]);
    $mobile = preg_replace('/[\s\-\(\)]/', '', $mobile) ?? $mobile;
    if (str_starts_with($mobile, '+98')) $mobile = '0' . substr($mobile, 3);
    if (str_starts_with($mobile, '98') && strlen($mobile) === 12) $mobile = '0' . substr($mobile, 2);
    return $mobile;
}

function guestOrderAccessDigits(string $value): string
{
    return strtr(trim($value), [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4',
        '۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
        '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    guestOrderAccessResponse(['ok' => false, 'error' => 'متد درخواست نامعتبر است.'], 405);
}

verify_csrf();

if (is_admin_logged_in() && !is_customer_logged_in()) {
    guestOrderAccessResponse(['ok' => false, 'error' => 'برای ورود به سفارش‌های مشتری، ابتدا از حساب مدیر خارج شوید.'], 403);
}
if (is_customer_logged_in()) {
    guestOrderAccessResponse(['ok' => true, 'redirect' => '/account-orders']);
}

$action = trim((string)($_POST['action'] ?? ''));
if (!in_array($action, ['send', 'verify'], true)) {
    guestOrderAccessResponse(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 400);
}

$mobile = guestOrderAccessMobile((string)($_POST['mobile'] ?? ''));
if (!preg_match('/^09\d{9}$/', $mobile)) {
    guestOrderAccessResponse(['ok' => false, 'error' => 'شماره موبایل معتبر نیست.'], 422);
}

$ip = client_ip();
$rateKey = 'guest-order-access:' . $mobile;

if ($action === 'send') {
    if (
        rate_limit_exceeded('guest_order_access_mobile', $rateKey, 1, 60) ||
        rate_limit_exceeded('guest_order_access_mobile', $rateKey, 5, 900) ||
        rate_limit_exceeded('guest_order_access_ip', $ip, 20, 3600)
    ) {
        guestOrderAccessResponse(['ok' => false, 'error' => 'برای دریافت کد جدید کمی صبر کنید و دوباره تلاش کنید.'], 429);
    }
    rate_limit_hit('guest_order_access_mobile', $rateKey);
    rate_limit_hit('guest_order_access_ip', $ip);

    $stmt = db()->prepare("
        SELECT u.id
        FROM users u
        WHERE u.mobile = ?
          AND u.role = 'customer'
          AND u.is_active = 1
          AND u.is_guest = 1
          AND EXISTS (SELECT 1 FROM orders o WHERE o.user_id = u.id)
        LIMIT 1
    ");
    $stmt->execute([$mobile]);
    $guest = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    // پاسخ یکسان برای شماره‌های ناشناخته؛ وجود حساب مهمان افشا نمی‌شود.
    if ($guest) {
        $code = (string)random_int(100000, 999999);
        $db = db();
        $db->prepare("DELETE FROM sms_verification_codes WHERE mobile=? AND purpose='guest_order_access'")
            ->execute([$mobile]);
        $db->prepare("
            INSERT INTO sms_verification_codes (mobile, code_hash, purpose, attempts, expires_at)
            VALUES (?, ?, 'guest_order_access', 0, DATE_ADD(NOW(), INTERVAL 5 MINUTE))
        ")->execute([$mobile, password_hash($code, PASSWORD_DEFAULT)]);

        try {
            SmsService::sendPattern(
                $mobile,
                3039,
                ['login' => $code],
                (int)$guest['id'],
                null,
                'guest_order_access'
            );
        } catch (Throwable $e) {
            $db->prepare("DELETE FROM sms_verification_codes WHERE mobile=? AND purpose='guest_order_access'")
                ->execute([$mobile]);
            error_log('GUEST ORDER ACCESS SMS FAILED: ' . $e->getMessage());
            guestOrderAccessResponse(['ok' => false, 'error' => 'ارسال پیامک انجام نشد. لطفاً کمی بعد دوباره تلاش کنید.'], 503);
        }
    }

    guestOrderAccessResponse([
        'ok' => true,
        'message' => 'اگر با این شماره خرید مهمان ثبت شده باشد، کد ورود برایتان پیامک می‌شود.',
    ]);
}

$code = guestOrderAccessDigits((string)($_POST['code'] ?? ''));
if (!preg_match('/^\d{6}$/', $code)) {
    guestOrderAccessResponse(['ok' => false, 'error' => 'کد ورود باید ۶ رقم باشد.'], 422);
}

if (
    rate_limit_exceeded('guest_order_access_verify_mobile', $rateKey, 5, 900) ||
    rate_limit_exceeded('guest_order_access_verify_ip', $ip, 20, 900)
) {
    guestOrderAccessResponse(['ok' => false, 'error' => 'تعداد تلاش‌های ناموفق زیاد است. ۱۵ دقیقه دیگر دوباره تلاش کنید.'], 429);
}

$db = db();
try {
    $db->beginTransaction();

    $stmt = $db->prepare("
        SELECT id, code_hash, attempts
        FROM sms_verification_codes
        WHERE mobile=? AND purpose='guest_order_access' AND expires_at > NOW()
        ORDER BY id DESC
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$mobile]);
    $verification = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$verification || (int)$verification['attempts'] >= 5) {
        $db->rollBack();
        rate_limit_hit('guest_order_access_verify_mobile', $rateKey);
        rate_limit_hit('guest_order_access_verify_ip', $ip);
        guestOrderAccessResponse(['ok' => false, 'error' => 'کد ورود نامعتبر یا منقضی شده است. دوباره کد بگیرید.'], 422);
    }

    if (!password_verify($code, (string)$verification['code_hash'])) {
        $db->prepare("UPDATE sms_verification_codes SET attempts=attempts+1 WHERE id=?")
            ->execute([(int)$verification['id']]);
        $db->commit();
        rate_limit_hit('guest_order_access_verify_mobile', $rateKey);
        rate_limit_hit('guest_order_access_verify_ip', $ip);
        guestOrderAccessResponse(['ok' => false, 'error' => 'کد واردشده صحیح نیست. دوباره بررسی کنید.'], 422);
    }

    $stmt = $db->prepare("
        SELECT u.id, u.full_name, u.password_hash
        FROM users u
        WHERE u.mobile = ?
          AND u.role = 'customer'
          AND u.is_active = 1
          AND u.is_guest = 1
          AND EXISTS (SELECT 1 FROM orders o WHERE o.user_id = u.id)
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$mobile]);
    $guest = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$guest) {
        $db->rollBack();
        guestOrderAccessResponse(['ok' => false, 'error' => 'کد ورود معتبر نیست یا سفارش مهمانی برای این شماره پیدا نشد.'], 422);
    }

    $db->prepare("DELETE FROM sms_verification_codes WHERE id=?")
        ->execute([(int)$verification['id']]);
    $db->prepare("UPDATE users SET last_login_at=NOW() WHERE id=?")
        ->execute([(int)$guest['id']]);
    $db->prepare("INSERT INTO audit_logs (user_id, action, ip) VALUES (?, 'customer.guest_order_access', ?)")
        ->execute([(int)$guest['id'], $ip]);

    $db->commit();

    session_regenerate_id(true);
    $_SESSION['session_started'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['pw_checked_at'] = time();
    $_SESSION['customer_id'] = (int)$guest['id'];
    $_SESSION['customer_name'] = (string)$guest['full_name'];
    $_SESSION['pw_fp'] = session_password_fingerprint((string)$guest['password_hash']);
    unset(
        $_SESSION['admin_id'],
        $_SESSION['admin_name'],
        $_SESSION['co_access'],
        $_SESSION['co_access_at'],
        $_SESSION['checkout_verified_mobile'],
        $_SESSION['checkout_verified_at']
    );
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    rate_limit_clear('guest_order_access_verify_mobile', $rateKey);
    guestOrderAccessResponse(['ok' => true, 'redirect' => '/account-orders']);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('GUEST ORDER ACCESS VERIFY FAILED: ' . $e->getMessage());
    guestOrderAccessResponse(['ok' => false, 'error' => 'ورود به سوابق سفارش‌ها انجام نشد. لطفاً دوباره تلاش کنید.'], 500);
}
