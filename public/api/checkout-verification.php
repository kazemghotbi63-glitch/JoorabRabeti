<?php
declare(strict_types=1);

/* تأیید موبایل در checkout مهمان؛ بدون نمایش یا الزام ثبت‌نام */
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

function checkoutOtpResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function checkoutOtpMobile(string $mobile): string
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

function checkoutOtpMergeGuestCart(PDO $db, int $userId): void
{
    $guestCart = $_SESSION['guest_cart'] ?? [];
    if (!is_array($guestCart) || !$guestCart) return;

    $stmt = $db->prepare("SELECT id FROM carts WHERE user_id=? AND status='active' LIMIT 1");
    $stmt->execute([$userId]);
    $cartId = (int)($stmt->fetchColumn() ?: 0);

    if ($cartId < 1) {
        $db->prepare("INSERT INTO carts (user_id) VALUES (?)")->execute([$userId]);
        $cartId = (int)$db->lastInsertId();
    }

    $upsert = $db->prepare("
        INSERT INTO cart_items (cart_id, product_id, qty)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)
    ");
    foreach ($guestCart as $productId => $qty) {
        $productId = (int)$productId;
        $qty = (int)$qty;
        if ($productId > 0 && $qty > 0) {
            $upsert->execute([$cartId, $productId, $qty]);
        }
    }
    unset($_SESSION['guest_cart']);
}

function checkoutOtpMergeMarketerCart(PDO $db, int $marketerId, int $buyerId): void
{
    if ($marketerId < 1 || $buyerId < 1 || $marketerId === $buyerId) {
        throw new RuntimeException('سبد سفارش نمایندگی معتبر نیست.');
    }
    $buyerItems = $db->prepare("SELECT COUNT(*) FROM carts c JOIN cart_items ci ON ci.cart_id=c.id WHERE c.user_id=? AND c.status='active'");
    $buyerItems->execute([$buyerId]);
    if ((int)$buyerItems->fetchColumn() > 0) {
        throw new RuntimeException('سبد خرید قبلی مشتری خالی نیست؛ ابتدا آن را بررسی و خالی کنید.');
    }
    $marketerCartStmt = $db->prepare("SELECT id FROM carts WHERE user_id=? AND status='active' ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $marketerCartStmt->execute([$marketerId]);
    $marketerCartId = (int)($marketerCartStmt->fetchColumn() ?: 0);
    if ($marketerCartId < 1) throw new RuntimeException('سبد سفارش بازاریاب خالی است.');
    $buyerCartStmt = $db->prepare("SELECT id FROM carts WHERE user_id=? AND status='active' ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $buyerCartStmt->execute([$buyerId]);
    $buyerCartId = (int)($buyerCartStmt->fetchColumn() ?: 0);
    if ($buyerCartId > 0) {
        $db->prepare("UPDATE cart_items SET cart_id=? WHERE cart_id=?")->execute([$buyerCartId,$marketerCartId]);
        $db->prepare("UPDATE carts SET status='converted' WHERE id=?")->execute([$marketerCartId]);
    } else {
        $db->prepare("UPDATE carts SET user_id=? WHERE id=?")->execute([$buyerId,$marketerCartId]);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    checkoutOtpResponse(['ok' => false, 'error' => 'متد درخواست نامعتبر است.'], 405);
}

verify_csrf();

$db = db();
$action = trim((string)($_POST['action'] ?? ''));
if (!in_array($action, ['send', 'verify'], true)) {
    checkoutOtpResponse(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 400);
}
$mobile = checkoutOtpMobile((string)($_POST['mobile'] ?? ''));
$ip = client_ip();

if (!preg_match('/^09\d{9}$/', $mobile)) {
    checkoutOtpResponse(['ok' => false, 'error' => 'شماره موبایل معتبر نیست.'], 422);
}

$currentUserId = (int)($_SESSION['customer_id'] ?? 0);
$currentUser = null;
if ($currentUserId > 0) {
    $stmt = $db->prepare("SELECT id, full_name, mobile, password_hash FROM users WHERE id=? AND role='customer' AND is_active=1 LIMIT 1");
    $stmt->execute([$currentUserId]);
    $currentUser = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$currentUser) {
        checkoutOtpResponse(['ok' => false, 'error' => 'نشست کاربری معتبر نیست. صفحه را دوباره بارگذاری کنید.'], 401);
    }
}

/* Assisted order: the active marketer stays signed in; buyer ownership is granted only after OTP. */
$assistedContext = $_SESSION['marketer_order_context'] ?? null;
$assistedOrder = false;
if (is_array($assistedContext)) {
    $contextMobile = checkoutOtpMobile((string)($assistedContext['buyer_mobile'] ?? ''));
    $contextMarketerId = (int)($assistedContext['marketer_id'] ?? 0);
    if (
        $currentUserId < 1 || $contextMarketerId !== $currentUserId
        || (int)($assistedContext['started_at'] ?? 0) < time() - 3600
        || !hash_equals($contextMobile, $mobile)
    ) {
        checkoutOtpResponse(['ok' => false, 'error' => 'نشست سفارش نمایندگی منقضی یا نامعتبر است. دوباره از پنل بازاریاب شروع کنید.'], 409);
    }
    $activeMarketer = $db->prepare("SELECT 1 FROM marketer_profiles WHERE user_id=? AND status='active' LIMIT 1");
    $activeMarketer->execute([$currentUserId]);
    if (!$activeMarketer->fetchColumn()) {
        checkoutOtpResponse(['ok' => false, 'error' => 'دسترسی بازاریابی شما فعال نیست.'], 403);
    }
    if ($currentUser && hash_equals((string)$currentUser['mobile'], $mobile)) {
        checkoutOtpResponse(['ok' => false, 'error' => 'برای سفارش نمایندگی باید شماره موبایل مشتری دیگری را وارد کنید.'], 422);
    }
    $assistedOrder = true;
}

$targetUser = null;
$stmt = $db->prepare("SELECT id, full_name, mobile, password_hash, role, is_active FROM users WHERE mobile=? LIMIT 1");
$stmt->execute([$mobile]);
$targetUser = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

/* برای مشتری واردشده، موبایل گیرنده می‌تواند با موبایل حساب متفاوت باشد؛
 * تأیید OTP فقط مالکیت شماره گیرنده را ثابت می‌کند و حساب سفارش را عوض نمی‌کند. */
if ((!$currentUser || $assistedOrder) && $targetUser && ($targetUser['role'] !== 'customer' || (int)$targetUser['is_active'] !== 1)) {
    checkoutOtpResponse(['ok' => false, 'error' => 'امکان تأیید این شماره وجود ندارد.'], 409);
}

if ($action === 'send') {
    $rateKey = 'checkout:' . $mobile;
    if (
        rate_limit_exceeded('checkout_otp_mobile', $rateKey, 1, 60) ||
        rate_limit_exceeded('checkout_otp_mobile', $rateKey, 5, 900) ||
        rate_limit_exceeded('checkout_otp_ip', $ip, 20, 3600)
    ) {
        checkoutOtpResponse(['ok' => false, 'error' => 'برای ارسال مجدد کد کمی صبر کنید و دوباره تلاش کنید.'], 429);
    }

    rate_limit_hit('checkout_otp_mobile', $rateKey);
    rate_limit_hit('checkout_otp_ip', $ip);

    $code = (string)random_int(100000, 999999);
    $db->prepare("DELETE FROM sms_verification_codes WHERE mobile=? AND purpose='checkout'")
        ->execute([$mobile]);
    $db->prepare("
        INSERT INTO sms_verification_codes (mobile, code_hash, purpose, attempts, expires_at)
        VALUES (?, ?, 'checkout', 0, DATE_ADD(NOW(), INTERVAL 5 MINUTE))
    ")->execute([$mobile, password_hash($code, PASSWORD_DEFAULT)]);

    try {
        /* پترن موجود ۳۰۳۹؛ نام متغیر در پنل دقیقاً login است. */
        SmsService::sendPattern(
            $mobile,
            3039,
            ['login' => $code],
            $currentUserId > 0 ? $currentUserId : ($targetUser ? (int)$targetUser['id'] : null),
            null,
            'checkout_mobile_verification'
        );
    } catch (Throwable $e) {
        $db->prepare("DELETE FROM sms_verification_codes WHERE mobile=? AND purpose='checkout'")
            ->execute([$mobile]);
        error_log('CHECKOUT OTP SMS FAILED: ' . $e->getMessage());
        checkoutOtpResponse(['ok' => false, 'error' => 'ارسال پیامک تأیید انجام نشد. لطفاً شماره را بررسی و دوباره تلاش کنید.'], 503);
    }

    checkoutOtpResponse([
        'ok' => true,
        'message' => 'کد تأیید به شماره موبایل اعلام‌شده پیامک شد.',
        'mobile' => $mobile,
    ]);
}

if ($action === 'verify') {
    $code = strtr(trim((string)($_POST['code'] ?? '')), [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4',
        '۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
        '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
    ]);
    if (!preg_match('/^\d{6}$/', $code)) {
        checkoutOtpResponse(['ok' => false, 'error' => 'کد تأیید باید ۶ رقم باشد.'], 422);
    }

    $rateKey = 'checkout:' . $mobile;
    if (
        rate_limit_exceeded('checkout_verify_mobile', $rateKey, 5, 900) ||
        rate_limit_exceeded('checkout_verify_ip', $ip, 20, 900)
    ) {
        checkoutOtpResponse(['ok' => false, 'error' => 'تعداد تلاش‌های ناموفق زیاد است. ۱۵ دقیقه دیگر دوباره تلاش کنید.'], 429);
    }

    $fullName = trim((string)($_POST['full_name'] ?? ''));
    if ($fullName === '') {
        $guestAddress = $_SESSION['guest_checkout_address'] ?? [];
        $fullName = trim((string)($guestAddress['receiver_name'] ?? $guestAddress['label'] ?? ''));
    }
    if ($fullName === '') $fullName = 'مشتری رابطی';

    try {
        $db->beginTransaction();

        $stmt = $db->prepare("
            SELECT id, code_hash, attempts
            FROM sms_verification_codes
            WHERE mobile=? AND purpose='checkout' AND expires_at > NOW()
            ORDER BY id DESC LIMIT 1 FOR UPDATE
        ");
        $stmt->execute([$mobile]);
        $verification = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$verification || (int)$verification['attempts'] >= 5) {
            if ($db->inTransaction()) $db->rollBack();
            rate_limit_hit('checkout_verify_mobile', $rateKey);
            rate_limit_hit('checkout_verify_ip', $ip);
            checkoutOtpResponse(['ok' => false, 'error' => 'کد تأیید نامعتبر یا منقضی شده است. دوباره کد بگیرید.'], 422);
        }

        if (!password_verify($code, (string)$verification['code_hash'])) {
            $db->prepare("UPDATE sms_verification_codes SET attempts=attempts+1 WHERE id=?")
                ->execute([(int)$verification['id']]);
            $db->commit();
            rate_limit_hit('checkout_verify_mobile', $rateKey);
            rate_limit_hit('checkout_verify_ip', $ip);
            checkoutOtpResponse(['ok' => false, 'error' => 'کد واردشده صحیح نیست. دوباره بررسی کنید.'], 422);
        }

        if ($assistedOrder) {
            if ($targetUser) {
                $buyerId = (int)$targetUser['id'];
                $buyerName = (string)$targetUser['full_name'];
                $passwordHash = (string)$targetUser['password_hash'];
                $db->prepare("UPDATE users SET mobile_verified_at=COALESCE(mobile_verified_at,NOW()) WHERE id=?")->execute([$buyerId]);
            } else {
                $randomPassword = bin2hex(random_bytes(32));
                $passwordHash = password_hash($randomPassword, PASSWORD_DEFAULT);
                $db->prepare("
                    INSERT INTO users
                        (full_name, company_name, mobile, password_hash, mobile_verified_at, is_guest, role, is_active)
                    VALUES (?, NULL, ?, ?, NOW(), 1, 'customer', 1)
                ")->execute([$fullName, $mobile, $passwordHash]);
                $buyerId = (int)$db->lastInsertId();
                $buyerName = $fullName;
                $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip) VALUES (?, 'customer.guest_checkout', 'user', ?, ?)")
                    ->execute([$buyerId, $buyerId, $_SERVER['REMOTE_ADDR'] ?? null]);
            }

            checkoutOtpMergeMarketerCart($db, $currentUserId, $buyerId);
            $db->prepare("DELETE FROM sms_verification_codes WHERE id=?")->execute([(int)$verification['id']]);
            $db->commit();

            // The buyer is now authenticated on this device to review/pay their own order.
            session_regenerate_id(true);
            unset($_SESSION['admin_id'], $_SESSION['admin_name']);
            $_SESSION['customer_id'] = $buyerId;
            $_SESSION['customer_name'] = $buyerName;
            $_SESSION['customer_mobile'] = $mobile;
            $_SESSION['pw_fp'] = session_password_fingerprint($passwordHash);
            $_SESSION['marketer_order_customer_id'] = $buyerId;
            $_SESSION['marketer_order_mobile'] = $mobile;
            $_SESSION['marketer_order_entered_by'] = $currentUserId;
            $_SESSION['checkout_verified_mobile'] = $mobile;
            $_SESSION['checkout_verified_at'] = time();
            rate_limit_clear('checkout_verify_mobile', $rateKey);
            checkoutOtpResponse(['ok' => true, 'verified' => true, 'message' => 'شماره مشتری تأیید شد؛ سفارش به نام مشتری ثبت می‌شود و اکنون می‌توانید آن را بررسی و پرداخت کنید.']);
        }

        $userId = $currentUserId;
        $userName = $currentUser ? (string)$currentUser['full_name'] : $fullName;
        $passwordHash = $currentUser ? (string)$currentUser['password_hash'] : '';

        if ($currentUser) {
            if ($mobile === (string)$currentUser['mobile']) {
                $db->prepare("UPDATE users SET mobile_verified_at=COALESCE(mobile_verified_at,NOW()) WHERE id=?")
                    ->execute([$currentUserId]);
            }
        } elseif ($targetUser) {
            $userId = (int)$targetUser['id'];
            $userName = (string)$targetUser['full_name'];
            $passwordHash = (string)$targetUser['password_hash'];
            $db->prepare("UPDATE users SET mobile_verified_at=COALESCE(mobile_verified_at,NOW()) WHERE id=?")
                ->execute([$userId]);
        } else {
            /* حساب سیستمی مهمان؛ رمز تصادفی است و در این فرایند از مشتری درخواست نمی‌شود. */
            $randomPassword = bin2hex(random_bytes(32));
            $passwordHash = password_hash($randomPassword, PASSWORD_DEFAULT);
            $db->prepare("
                INSERT INTO users
                    (full_name, company_name, mobile, password_hash, mobile_verified_at, is_guest, role, is_active)
                VALUES (?, NULL, ?, ?, NOW(), 1, 'customer', 1)
            ")->execute([$fullName, $mobile, $passwordHash]);
            $userId = (int)$db->lastInsertId();
            $userName = $fullName;
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'customer.guest_checkout', 'user', ?, ?)
            ")->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? null]);
        }

        $db->prepare("DELETE FROM sms_verification_codes WHERE id=?")
            ->execute([(int)$verification['id']]);
        $db->commit();

        if (!$currentUser) {
            session_regenerate_id(true);
            unset($_SESSION['admin_id'], $_SESSION['admin_name']);
            $_SESSION['customer_id'] = $userId;
            $_SESSION['customer_name'] = $userName;
            $_SESSION['pw_fp'] = session_password_fingerprint($passwordHash);
            checkoutOtpMergeGuestCart($db, $userId);
        }

        $_SESSION['checkout_verified_mobile'] = $mobile;
        $_SESSION['checkout_verified_at'] = time();
        rate_limit_clear('checkout_verify_mobile', $rateKey);

        checkoutOtpResponse([
            'ok' => true,
            'verified' => true,
            'message' => 'شماره موبایل تأیید شد.',
        ]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('CHECKOUT OTP VERIFY FAILED: ' . $e->getMessage());
        checkoutOtpResponse(['ok' => false, 'error' => 'تأیید شماره انجام نشد. لطفاً دوباره تلاش کنید.'], 500);
    }
}

checkoutOtpResponse(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 400);
