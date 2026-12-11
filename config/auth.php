<?php
// auth.php — نسخه نهایی v3

/* HTTPS مستقیم یا HTTPS نرمال‌شده توسط وب‌سرور برای reverse proxy مورداعتماد.
 * هدر خام X-Forwarded-Proto از درخواست کاربر قابل جعل است و هرگز مستقیماً اعتماد نمی‌شود. */
function request_is_https(): bool
{
    $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
    if ($https !== '' && $https !== 'off') {
        return true;
    }

    return (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

if (session_status() === PHP_SESSION_NONE) {
    // Harden PHP's native session handling before the session is created.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    /* یک تشخیص واحد HTTPS برای درخواست مستقیم و پروکسی/CDN */
    $isHttps = request_is_https();

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/* ═══ وضعیت ورود ═══ */

function is_admin_logged_in(): bool
{
    return !empty($_SESSION['admin_id']);
}

function is_customer_logged_in(): bool
{
    return !empty($_SESSION['customer_id']);
}

function is_logged_in(): bool
{
    return is_admin_logged_in() || is_customer_logged_in();
}

/* ═══ CSRF ═══ */

function csrf_token(): string
{
    if (
        empty($_SESSION['csrf_token'])
        || !is_string($_SESSION['csrf_token'])
        || strlen($_SESSION['csrf_token']) < 32
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8')
        . '">';
}

function verify_csrf(?string $token = null): void
{
    $token = $token
        ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

    $sessionToken = $_SESSION['csrf_token'] ?? null;

    if (
        is_string($token)
        && $token !== ''
        && is_string($sessionToken)
        && $sessionToken !== ''
        && hash_equals($sessionToken, $token)
    ) {
        return;
    }

    $message = 'درخواست نامعتبر یا منقضی شده است. صفحه را دوباره بارگذاری کنید.';

    $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

    $wantsJson = str_starts_with($path, '/api/')
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

    http_response_code(403);

    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE));
    }

    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

/* ═══ محدودیت تعداد درخواست (Rate limit) — جدول rate_limits ═══ */

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * آیا تعداد رویدادهای ثبت‌شده برای این کلید در پنجره زمانی به سقف رسیده؟
 * در صورت اختلال خواندن، fail-closed عمل می‌کند تا محدودیت امنیتی دور زده نشود.
 */
function rate_limit_exceeded(string $bucket, string $key, int $max, int $windowSeconds): bool
{
    try {
        $stmt = db()->prepare("
            SELECT COUNT(*)
            FROM rate_limits
            WHERE bucket = ?
              AND rl_key = ?
              AND created_at > NOW() - INTERVAL ? SECOND
        ");
        $stmt->execute([$bucket, hash('sha256', $key), $windowSeconds]);

        return (int)$stmt->fetchColumn() >= $max;
    } catch (Throwable $e) {
        // Fail closed: اگر storage محدودیت درخواست در دسترس نیست، درخواست حساس مجاز نشود.
        error_log('RATE_LIMIT CHECK FAILED (fail-closed): ' . $e->getMessage());

        return true;
    }
}

function rate_limit_hit(string $bucket, string $key): void
{
    try {
        $pdo = db();
        $pdo->prepare("INSERT INTO rate_limits (bucket, rl_key) VALUES (?, ?)")
            ->execute([$bucket, hash('sha256', $key)]);

        /* پاک‌سازی گاه‌به‌گاه رکوردهای قدیمی */
        if (random_int(1, 100) === 1) {
            $pdo->exec("DELETE FROM rate_limits WHERE created_at < NOW() - INTERVAL 1 DAY");
        }
    } catch (Throwable $e) {
        error_log('RATE_LIMIT HIT FAILED (fail-closed): ' . $e->getMessage());
        throw new RuntimeException('ثبت محدودیت درخواست ممکن نشد؛ عملیات متوقف شد.', 0, $e);
    }
}

function rate_limit_clear(string $bucket, string $key): void
{
    try {
        db()->prepare("DELETE FROM rate_limits WHERE bucket = ? AND rl_key = ?")
            ->execute([$bucket, hash('sha256', $key)]);
    } catch (Throwable $e) {
        error_log('RATE_LIMIT CLEAR FAILED: ' . $e->getMessage());
    }
}

/**
 * Require the current administrator password for high-impact financial actions.
 * Rate-limit failures are keyed by the authenticated admin account and fail closed.
 */
function require_admin_reauthentication(
    PDO $pdo,
    int $adminId,
    string $password,
    string $bucket = 'admin_sensitive_action'
): void {
    if (
        !is_admin_logged_in()
        || $adminId <= 0
        || (int)($_SESSION['admin_id'] ?? 0) !== $adminId
    ) {
        throw new RuntimeException('نشست مدیر معتبر نیست؛ دوباره وارد مدیریت شوید.');
    }
    if ($password === '') {
        throw new RuntimeException('برای این عملیات مالی، رمز فعلی مدیر الزامی است.');
    }
    if (rate_limit_exceeded($bucket, (string)$adminId, 5, 900)) {
        throw new RuntimeException('تعداد تلاش‌های تأیید هویت زیاد است؛ ۱۵ دقیقه دیگر دوباره تلاش کنید.');
    }

    $stmt = $pdo->prepare("
        SELECT password_hash
        FROM users
        WHERE id = ? AND role = 'admin' AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute([$adminId]);
    $hash = (string)($stmt->fetchColumn() ?: '');

    if ($hash === '' || !password_verify($password, $hash)) {
        rate_limit_hit($bucket, (string)$adminId);
        throw new RuntimeException('رمز فعلی مدیر صحیح نیست.');
    }

    rate_limit_clear($bucket, (string)$adminId);
}

/* ═══ ورود ادمین ═══ */

function attempt_admin_login(string $mobile, string $password): bool
{
    $pdo = db();
    $ip  = client_ip();

    // محدودیت مستقل و مشترک برای ورود مدیر، شامل صفحه مدیریت و API مرکزی.
    if (
        rate_limit_exceeded('admin_login_mobile', $mobile, 5, 900) ||
        rate_limit_exceeded('admin_login_ip', $ip, 15, 900)
    ) {
        return false;
    }
    // Rate limit: حداکثر ۵ تلاش ناموفق مدیر در ۱۵ دقیقه
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM login_attempts
        WHERE ip = ?
          AND success = 0
          AND created_at > NOW() - INTERVAL 15 MINUTE
    ");

    $stmt->execute([$ip]);

    if ((int)$stmt->fetchColumn() >= 5) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE mobile = ?
          AND role = 'admin'
          AND is_active = 1
        LIMIT 1
    ");

    $stmt->execute([$mobile]);
    $user = $stmt->fetch();

    /* موبایل ادمین نیست (مثلاً ورود مشتری از /api/login) → تلاش ناموفق ادمین ثبت نشود */
    if (!$user) {
        return false;
    }

    // Only actual administrator-account attempts consume the admin-specific bucket.
    rate_limit_hit('admin_login_mobile', $mobile);
    rate_limit_hit('admin_login_ip', $ip);

    $ok = !empty($user['password_hash'])
        && password_verify($password, $user['password_hash']);

    $pdo->prepare("
        INSERT INTO login_attempts (mobile, ip, success)
        VALUES (?, ?, ?)
    ")->execute([
        $mobile,
        $ip,
        $ok ? 1 : 0
    ]);

    if (!$ok) {
        return false;
    }

    rate_limit_clear('admin_login_mobile', $mobile);
    rate_limit_clear('admin_login_ip', $ip);

    session_regenerate_id(true);
    $_SESSION['session_started'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['pw_checked_at'] = time();

    $_SESSION['admin_id']   = (int)$user['id'];
    $_SESSION['pw_fp']      = session_password_fingerprint((string)$user['password_hash']);
    $_SESSION['admin_name'] = $user['full_name'] ?? 'مدیر';

    unset(
        $_SESSION['customer_id'],
        $_SESSION['customer_name'],
        // A guest order grant must never cross an authenticated identity boundary.
        $_SESSION['co_access'],
        $_SESSION['co_access_at']
    );

    // توکن CSRF قبلی بعد از تغییر هویت نباید ادامه پیدا کند.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $pdo->prepare("
        UPDATE users
        SET last_login_at = NOW()
        WHERE id = ?
    ")->execute([
        $user['id']
    ]);

    $pdo->prepare("
        INSERT INTO audit_logs
            (user_id, action, ip)
        VALUES
            (?, 'admin.login', ?)
    ")->execute([
        $user['id'],
        $ip
    ]);

    return true;
}

/* ═══ ورود مشتری — API ═══ */

function attempt_customer_login(
    string $mobile,
    string $password
): array {

    $pdo = db();
    $loginIp = client_ip();

    // Customer PINs are intentionally four digits: enforce per-mobile and per-IP throttling
    // before account lookup so unknown mobile numbers are throttled identically.
    if (
        rate_limit_exceeded('customer_login_mobile', $mobile, 5, 900) ||
        rate_limit_exceeded('customer_login_ip', $loginIp, 20, 900)
    ) {
        return [
            'ok' => false,
            'error' => 'تعداد تلاش‌های ورود بیش از حد مجاز است. ۱۵ دقیقه دیگر دوباره تلاش کنید.'
        ];
    }
    $stmt = $pdo->prepare("
        SELECT
            id,
            full_name,
            password_hash,
            is_active
        FROM users
        WHERE mobile = ?
          AND role = 'customer'
        LIMIT 1
    ");

    $stmt->execute([$mobile]);

    $user = $stmt->fetch();

    if (
        !$user
        || !password_verify(
            $password,
            $user['password_hash'] ?? ''
        )
    ) {
        rate_limit_hit('customer_login_mobile', $mobile);
        rate_limit_hit('customer_login_ip', $loginIp);
        return [
            'ok' => false,
            'error' => 'شماره موبایل یا رمز عبور نادرست است.'
        ];
    }

    if (!$user['is_active']) {
        rate_limit_hit('customer_login_mobile', $mobile);
        rate_limit_hit('customer_login_ip', $loginIp);
        return [
            'ok' => false,
            'error' => 'حساب شما غیرفعال است. با پشتیبانی تماس بگیرید.'
        ];
    }

    // A successful login resets only the account bucket; IP throttling remains shared.
    rate_limit_clear('customer_login_mobile', $mobile);

    session_regenerate_id(true);
    $_SESSION['session_started'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['pw_checked_at'] = time();

    $_SESSION['customer_id']   = (int)$user['id'];
    $_SESSION['pw_fp']         = session_password_fingerprint((string)$user['password_hash']);
    $_SESSION['customer_name'] = $user['full_name'];

    unset(
        $_SESSION['admin_id'],
        $_SESSION['admin_name'],
        // A guest order grant must never cross an authenticated identity boundary.
        $_SESSION['co_access'],
        $_SESSION['co_access_at']
    );

    // توکن CSRF جدید برای نشست جدید
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $pdo->prepare("
        UPDATE users
        SET last_login_at = NOW()
        WHERE id = ?
    ")->execute([
        $user['id']
    ]);

    return [
        'ok'   => true,
        'name' => $user['full_name']
    ];
}

/* ═══ ثبت‌نام مشتری + شرکت در انتظار تأیید ═══ */

function register_customer(
    string $fullName,
    string $companyName,
    string $mobile,
    string $password,
    string $nationalCode = '',
    string $customerType = 'individual',
    array $taxData = []
): array {
    $pdo = db();
    $fullName = trim($fullName);
    $companyName = trim($companyName);
    $mobile = trim($mobile);
    $customerType = in_array($customerType, ['company', 'legal', 'legal_entity'], true)
        ? 'legal' : 'individual';
    $userType = $customerType === 'legal' ? 'legal' : 'real';
    $accountType = $customerType === 'legal' ? 'legal_entity' : 'individual_business';

    $toEnglishDigits = static fn(string $value): string => strtr(trim($value), [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
    // Identifiers remain in the database for existing/authorized tax workflows,
    // but new customer registration does not collect or require them.
    $nationalCode = null;
    $economicCode = null;
    $entityNationalId = null;
    $legalName = trim((string)($taxData['legal_name'] ?? ''));
    $registrationNo = trim((string)($taxData['registration_no'] ?? ''));
    $postalCode = $toEnglishDigits((string)($taxData['postal_code'] ?? ''));
    $province = trim((string)($taxData['province'] ?? ''));
    $city = trim((string)($taxData['city'] ?? ''));
    $address = trim((string)($taxData['address'] ?? ''));

    if ($fullName === '') {
        return ['ok' => false, 'error' => 'نام و نام خانوادگی الزامی است.'];
    }
    // نام فروشگاه اختیاری است؛ نام شرکت داخلی برای حفظ ارتباط حساب از نام مشتری استفاده می‌کند.
    if (!preg_match('/^09\\d{9}$/', $mobile)) {
        return ['ok' => false, 'error' => 'شماره موبایل صحیح نیست.'];
    }
    if (!preg_match('/^\\d{4}$/', $password)) {
        return ['ok' => false, 'error' => 'رمز عبور باید دقیقاً ۴ رقم باشد.'];
    }
    if ($postalCode !== '' && (!ctype_digit($postalCode) || strlen($postalCode) !== 10)) {
        return ['ok' => false, 'error' => 'کد پستی باید ۱۰ رقم باشد.'];
    }
    $stmt = $pdo->prepare('SELECT id FROM users WHERE mobile = ? LIMIT 1');
    $stmt->execute([$mobile]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'این شماره موبایل قبلاً ثبت شده است.'];
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("INSERT INTO users
            (full_name, company_name, mobile, password_hash, national_code, economic_code,
             customer_type, user_type, role, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'customer', 1)");
        $stmt->execute([
            $fullName, $companyName !== '' ? $companyName : null, $mobile, $passwordHash, null,
            null, $userType, $userType,
        ]);
        $customerId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare("INSERT INTO companies (name, status, account_type)
                               VALUES (?, 'pending', ?)");
        $stmt->execute([$companyName !== '' ? $companyName : $fullName, $accountType]);
        $companyId = (int)$pdo->lastInsertId();

        $pdo->prepare("INSERT INTO company_users (company_id, user_id, role) VALUES (?, ?, 'owner')")
            ->execute([$companyId, $customerId]);

        $pdo->prepare("INSERT INTO company_tax_profiles
            (company_id, taxpayer_type, legal_name, national_code, economic_code, national_id,
             registration_no, verification_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'unverified')")
            ->execute([
                $companyId,
                $customerType === 'legal' ? 'legal' : 'individual',
                $legalName !== '' ? $legalName : null,
                null,
                null,
                null,
                $registrationNo !== '' ? $registrationNo : null,
            ]);

        if ($province !== '' || $city !== '' || $address !== '' || $postalCode !== '') {
            $pdo->prepare("INSERT INTO company_business_locations
                (company_id, label, province, city, address, postal_code, is_default)
                VALUES (?, 'نشانی اصلی', ?, ?, ?, ?, 1)")
                ->execute([
                    $companyId,
                    $province !== '' ? $province : null,
                    $city !== '' ? $city : null,
                    $address !== '' ? $address : null,
                    $postalCode !== '' ? $postalCode : null,
                ]);
        }

        $pdo->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                       VALUES (?, 'customer.register', 'user', ?, ?)")
            ->execute([$customerId, $customerId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[register_customer] ' . $e->getMessage());
        return ['ok' => false, 'error' => 'ثبت‌نام انجام نشد. اطلاعات را بررسی و دوباره تلاش کنید.'];
    }

    // ثبت‌نام موفق باید همان لحظه نشست ورود مشتری را ایجاد کند.
    // شناسه نشست قبل از ثبت هویت جدید چرخانده می‌شود تا از session fixation جلوگیری شود.
    session_regenerate_id(true);
    $_SESSION['session_started'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['pw_checked_at'] = time();
    unset($_SESSION['co_access'], $_SESSION['co_access_at']);
    $_SESSION['customer_id'] = $customerId;
    $_SESSION['customer_name'] = $fullName;
    $_SESSION['pw_fp'] = session_password_fingerprint($passwordHash);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    unset($_SESSION['admin_id'], $_SESSION['admin_name']);

    try {
        $pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")
            ->execute([$customerId]);
    } catch (Throwable $e) {
        error_log('[register_customer] last_login_at update failed: ' . $e->getMessage());
    }

    // اگر مشتری پیش از ثبت‌نام سبد مهمان داشته، اقلام آن به حساب تازه منتقل شود.
    if (!empty($_SESSION['guest_cart']) && is_array($_SESSION['guest_cart'])) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM carts WHERE user_id = ? AND status = 'active' LIMIT 1");
            $stmt->execute([$customerId]);
            $cartId = (int)($stmt->fetchColumn() ?: 0);

            if ($cartId === 0) {
                $pdo->prepare("INSERT INTO carts (user_id) VALUES (?)")->execute([$customerId]);
                $cartId = (int)$pdo->lastInsertId();
            }

            foreach ($_SESSION['guest_cart'] as $productId => $qty) {
                $productId = (int)$productId;
                $qty = (int)$qty;
                if ($productId < 1 || $qty < 1) {
                    continue;
                }

                $pdo->prepare("
                    INSERT INTO cart_items (cart_id, product_id, qty)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)
                ")->execute([$cartId, $productId, $qty]);
            }

            unset($_SESSION['guest_cart']);
        } catch (Throwable $e) {
            // خطای ادغام سبد نباید ثبت‌نام و ورود موفق را باطل کند.
            error_log('[register_customer] guest cart merge failed: ' . $e->getMessage());
        }
    }

    return ['ok' => true, 'id' => $customerId, 'company_id' => $companyId, 'name' => $fullName];
}

/* ═══ گاردها ═══ */

function require_admin(): void
{
    if (!is_admin_logged_in()) {
        header('Location: /admin/login');
        exit;
    }
}

function require_customer(): void
{
    if (!is_customer_logged_in()) {
        header('Location: /');
        exit;
    }
}

/* ═══ نام کاربر ═══ */

function admin_name(): string
{
    return $_SESSION['admin_name'] ?? 'مدیر';
}

function customer_name(): string
{
    return $_SESSION['customer_name'] ?? 'کاربر';
}


/** توکن مخصوص لینک خروج؛ از CSRF مشتق می‌شود تا خود توکن CSRF در URL نیاید. */
function logout_token(): string
{
    return hash_hmac('sha256', 'logout', csrf_token());
}

function logout_token_valid(): bool
{
    if (isset($_POST['csrf_token'])) {
        return hash_equals(csrf_token(), (string)$_POST['csrf_token']);
    }
    return hash_equals(logout_token(), (string)($_GET['t'] ?? ''));
}

/* ═══ خروج کامل ═══ */

function logout_session(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}
/* ═══ فراموشی رمز ═══ */

/**
 * ساخت کد فراموشی رمز — ارسال فقط از طریق پیامک
 *
 * امنیتی (F-02): کد فقط با password_hash ذخیره می‌شود؛ هش کند و مقاوم در برابر
 * brute-force آفلاین است. ستون legacy token تا پاک‌سازی نهایی حفظ شده است.
 */
function create_password_reset(PDO $db, int $userId, string $channel, string $destination): string
{
    /* کد ۶ رقمی برای تأیید سریع — فقط هش آن در دیتابیس می‌نشیند */
    $code     = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);

    /* درخواست‌های قبلی باطل و هش قبلی پاک می‌شود. ستون‌های legacy پس از migration باید NULL بمانند. */
    $db->prepare("UPDATE password_resets SET used_at = NOW(), code_hash = NULL WHERE user_id = ? AND used_at IS NULL")
        ->execute([$userId]);

    // During the documented rolling deployment, the legacy columns may still be NOT NULL.
    // Once migration 084 makes them nullable, stop writing even empty placeholder values.
    $legacyNullable = ['token' => false, 'code' => false];
    try {
        $columns = $db->query("
            SELECT COLUMN_NAME, IS_NULLABLE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'password_resets'
              AND COLUMN_NAME IN ('token', 'code')
        ");
        foreach ($columns->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $name = (string)($column['COLUMN_NAME'] ?? '');
            if (array_key_exists($name, $legacyNullable)) {
                $legacyNullable[$name] = strtoupper((string)($column['IS_NULLABLE'] ?? 'NO')) === 'YES';
            }
        }
    } catch (Throwable $e) {
        error_log('[password-reset] unable to inspect legacy column nullability: ' . $e->getMessage());
    }

    $legacyToken = $legacyNullable['token'] ? null : bin2hex(random_bytes(32));
    $legacyCode = $legacyNullable['code'] ? null : '';
    $db->prepare("
        INSERT INTO password_resets (user_id, token, channel, destination, code, code_hash, expires_at)
        VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))
    ")->execute([$userId, $legacyToken, $channel, $destination, $legacyCode, $codeHash]);

    return $code;
}

/**
 * ثبت‌نام حقیقی/حقوقی
 */
function register_user_full(array $d): array
{
    $pdo = db();

    $mobile = strtr(trim($d['mobile'] ?? ''), [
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
    ]);

    $userType = ($d['user_type'] ?? 'real') === 'legal' ? 'legal' : 'real';

    if (mb_strlen(trim($d['full_name'] ?? '')) < 3) {
        return ['ok' => false, 'error' => 'نام و نام خانوادگی را وارد کنید.'];
    }
    if (!preg_match('/^09\\d{9}$/', $mobile)) {
        return ['ok' => false, 'error' => 'شماره موبایل صحیح نیست.'];
    }
    if (!preg_match('/^\\d{4}$/', (string)($d['password'] ?? ''))) {
        return ['ok' => false, 'error' => 'رمز عبور باید دقیقاً ۴ رقم باشد.'];
    }
    if (($d['password'] ?? '') !== ($d['password2'] ?? '')) {
        return ['ok' => false, 'error' => 'تکرار رمز عبور صحیح نیست.'];
    }
    if (!empty($d['email']) && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'ایمیل معتبر نیست.'];
    }

    // Tax identifiers are intentionally not collected at registration.
    // Keep the database columns for existing customer records and later authorized workflows.
    $nationalCode = null;
    $economicCode = null;
    $companyName = trim((string)($d['company_name'] ?? ''));

    if ($userType === 'legal' && mb_strlen($companyName) < 2) {
        return ['ok' => false, 'error' => 'نام شرکت را وارد کنید.'];
    }

    /* تکراری نبودن موبایل و ایمیل */
    $stmt = $pdo->prepare("SELECT id FROM users WHERE mobile = ? LIMIT 1");
    $stmt->execute([$mobile]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'این شماره موبایل قبلاً ثبت شده است.'];
    }

    if (!empty($d['email'])) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([trim($d['email'])]);
        if ($stmt->fetch()) {
            return ['ok' => false, 'error' => 'این ایمیل قبلاً ثبت شده است.'];
        }
    }

    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare("
            INSERT INTO users
                (full_name, company_name, mobile, email, password_hash, role,
                 user_type, national_code, gender, economic_code, is_active)
            VALUES (?,?,?,?,?, 'customer', ?, ?, ?, ?, 1)
        ");
        $stmt->execute([
            trim($d['full_name']),
            $userType === 'legal' ? $companyName : ($d['company_name'] ?? null),
            $mobile,
            !empty($d['email']) ? trim($d['email']) : null,
            password_hash($d['password'], PASSWORD_DEFAULT),
            $userType,
            null,
            in_array(($d['gender'] ?? ''), ['male', 'female'], true) ? $d['gender'] : null,
            null,
        ]);
        $userId = (int)$pdo->lastInsertId();

        $pdo->commit();
        return ['ok' => true, 'id' => $userId, 'name' => trim($d['full_name'])];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}


/* ═══ ابطال نشست بعد از تغییر رمز یا غیرفعال‌شدن حساب ═══ */

function session_password_fingerprint(string $passwordHash): string
{
    return substr(hash('sha256', $passwordHash), 0, 32);
}

function enforce_session_validity(): void
{
    $hasAdminIdentity = array_key_exists('admin_id', $_SESSION);
    $hasCustomerIdentity = array_key_exists('customer_id', $_SESSION);

    // Anonymous sessions need no account validation. A mixed or partial authenticated
    // identity must fail closed instead of bypassing the account-state checks below.
    if (!$hasAdminIdentity && !$hasCustomerIdentity) {
        return;
    }
    if ($hasAdminIdentity && $hasCustomerIdentity) {
        logout_session();
        return;
    }

    $isAdmin = $hasAdminIdentity;
    $uid = (int)($_SESSION[$isAdmin ? 'admin_id' : 'customer_id'] ?? 0);
    $fingerprint = $_SESSION['pw_fp'] ?? null;
    if (
        $uid <= 0
        || !is_string($fingerprint)
        || $fingerprint === ''
        || !function_exists('db')
    ) {
        logout_session();
        return;
    }

    /* F-18: محدودیت نشست برای هر دو نقش؛ مدیر سخت‌گیرانه‌تر از مشتری. */
    $now = time();
    $started = (int)($_SESSION['session_started'] ?? 0);
    $last = (int)($_SESSION['last_activity'] ?? 0);

    if ($started <= 0) {
        $_SESSION['session_started'] = $started = $now;
    }
    if ($last <= 0) {
        $_SESSION['last_activity'] = $last = $now;
    }

    $idleLimit = $isAdmin ? 1800 : 86400;       // مدیر: ۳۰ دقیقه؛ مشتری: ۲۴ ساعت
    $absoluteLimit = $isAdmin ? 43200 : 2592000; // مدیر: ۱۲ ساعت؛ مشتری: ۳۰ روز

    if (($now - $last) > $idleLimit || ($now - $started) > $absoluteLimit) {
        logout_session();
        return;
    }
    $_SESSION['last_activity'] = $now;

    /* مدیران در هر درخواست از نظر فعال‌بودن و نقش دوباره بررسی می‌شوند؛
     * نشست مدیر غیرفعال‌شده یا تنزل‌رتبه‌یافته نباید تا ۶۰ ثانیه معتبر بماند. */
    if (!$isAdmin && (int)($_SESSION['pw_checked_at'] ?? 0) > $now - 60) {
        return;
    }
    try {
        $stmt = db()->prepare('SELECT password_hash, is_active, role FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$uid]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        // Do not keep a privileged/customer session alive when its account state
        // cannot be verified against the database.
        error_log('[session-validity] verification failed; session closed: ' . $e->getMessage());
        logout_session();
        return;
    }
    $expectedRole = $isAdmin ? 'admin' : 'customer';
    if (
        !$row
        || !(int)$row['is_active']
        || (string)($row['role'] ?? '') !== $expectedRole
        || !hash_equals((string)$_SESSION['pw_fp'], session_password_fingerprint((string)$row['password_hash']))
    ) {
        logout_session();
        return;
    }
    $_SESSION['pw_checked_at'] = $now;
}

enforce_session_validity();
