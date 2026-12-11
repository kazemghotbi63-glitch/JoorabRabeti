<?php
/* Auto-detect bootstrap (local + host) */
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

header('Content-Type: application/json; charset=utf-8');

$respond = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $respond(['ok' => false, 'error' => 'متد درخواست نامعتبر است'], 405);
}

verify_csrf();

$mobile = trim((string)($_POST['mobile'] ?? ''));
$password = (string)($_POST['password'] ?? '');

if (
    (!preg_match('/^09\\d{9}$/', $mobile) && !preg_match('/^\\d{10}$/', $mobile)) ||
    $password === ''
) {
    $respond(['ok' => false, 'error' => 'نام کاربری یا رمز عبور نامعتبر است'], 422);
}

/* Rate limit — ۵ تلاش برای هر موبایل / ۳۰ برای هر IP در ۱۵ دقیقه. */
$loginWindowSeconds = 900;
$ip = client_ip();

if (
    rate_limit_exceeded('login_mobile', $mobile, 5, $loginWindowSeconds) ||
    rate_limit_exceeded('login_ip', $ip, 30, $loginWindowSeconds)
) {
    header('Retry-After: ' . $loginWindowSeconds);
    $respond([
        'ok' => false,
        'error' => 'به دلیل تلاش‌های ناموفق زیاد، ورود موقتاً مسدود شد. ۱۵ دقیقه دیگر دوباره تلاش کنید.'
    ], 429);
}

/* ورود مدیر */
if (attempt_admin_login($mobile, $password)) {
    rate_limit_clear('login_mobile', $mobile);
    $respond(['ok' => true, 'role' => 'admin', 'redirect' => '/admin']);
}

/* F-19: ورود مشتری فقط از مسیر مرکزی attempt_customer_login انجام می‌شود. */
$login = attempt_customer_login($mobile, $password);
if (empty($login['ok'])) {
    rate_limit_hit('login_mobile', $mobile);
    rate_limit_hit('login_ip', $ip);
    $respond([
        'ok' => false,
        'error' => 'شماره موبایل یا رمز عبور نادرست است'
    ], 401);
}

rate_limit_clear('login_mobile', $mobile);

/* انتقال سبد مهمان پس از ورود؛ در صورت شکست، نشست معتبر می‌ماند و سبد مهمان حفظ می‌شود. */
if (!empty($_SESSION['guest_cart']) && is_array($_SESSION['guest_cart'])) {
    try {
        $db = db();
        $customerId = (int)($_SESSION['customer_id'] ?? 0);
        if ($customerId > 0) {
            $db->beginTransaction();
            $stmt = $db->prepare("SELECT id FROM carts WHERE user_id = ? AND status = 'active' LIMIT 1 FOR UPDATE");
            $stmt->execute([$customerId]);
            $cartId = (int)($stmt->fetchColumn() ?: 0);

            if ($cartId === 0) {
                $db->prepare("INSERT INTO carts (user_id) VALUES (?)")->execute([$customerId]);
                $cartId = (int)$db->lastInsertId();
            }

            $insert = $db->prepare("
                INSERT INTO cart_items (cart_id, product_id, qty)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)
            ");
            foreach ($_SESSION['guest_cart'] as $productId => $qty) {
                $productId = (int)$productId;
                $qty = (int)$qty;
                if ($productId > 0 && $qty > 0) {
                    $insert->execute([$cartId, $productId, $qty]);
                }
            }
            $db->commit();
            unset($_SESSION['guest_cart']);
        }
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[login:guest-cart-merge] ' . $e->getMessage());
    }
}

$pendingRef = strtoupper(trim((string)($_SESSION['pending_marketer_ref'] ?? '')));
$pendingType = (string)($_SESSION['pending_marketer_type'] ?? '');
$redirect = '/';
if (in_array($pendingType, ['marketer', 'assistant'], true)) {
    $redirect = '/marketer?type=' . rawurlencode($pendingType);
    if ($pendingRef !== '' && preg_match('/^[A-Z0-9]{6,24}$/', $pendingRef)) {
        $redirect .= '&ref=' . rawurlencode($pendingRef);
    }
}
$respond([
    'ok' => true,
    'role' => 'customer',
    'name' => (string)($_SESSION['customer_name'] ?? $login['name'] ?? 'کاربر'),
    'redirect' => $redirect
]);
