<?php
/* [FILE] public/api/forgot-password.php — درخواست و تأیید فراموشی رمز */

declare(strict_types=1);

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
require_once ROOT_PATH . '/config/settings.php';
require_once ROOT_PATH . '/app/services/SmsService.php';

header('Content-Type: application/json; charset=utf-8');

$db = db();

function jsonOut(array $d, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonOut(['ok' => false, 'error' => 'متد نامعتبر'], 405);
}

verify_csrf();

$step = trim((string)($_POST['step'] ?? ''));
$ip   = client_ip();

function tooManyRequests(string $error, int $retryAfter): never
{
    header('Retry-After: ' . $retryAfter);
    jsonOut(['ok' => false, 'error' => $error], 429);
}

/* ═══ مرحله ۱: ارسال کد ═══ */
if ($step === 'request') {

    $channel = trim((string)($_POST['channel'] ?? ''));
    $target  = trim((string)($_POST['target'] ?? ''));

    if (!in_array($channel, ['sms', 'email'], true)) {
        jsonOut(['ok' => false, 'error' => 'روش بازیابی نامعتبر است.'], 422);
    }
    /* ارسال ایمیل پیاده‌سازی نشده؛ بدون این بررسی کد ساخته می‌شد ولی هیچ‌وقت به کاربر نمی‌رسید */
    if ($channel === 'email') {
        jsonOut(['ok' => false, 'error' => 'بازیابی با ایمیل فعلاً در دسترس نیست. لطفاً از پیامک استفاده کنید.'], 422);
    }

    if ($channel === 'sms') {
        $target = strtr($target, [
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
        if (!preg_match('/^09\d{9}$/', $target)) {
            jsonOut(['ok' => false, 'error' => 'شماره موبایل صحیح نیست.'], 422);
        }
        $stmt = $db->prepare("SELECT id, full_name FROM users WHERE mobile = ? AND role = 'customer' AND is_active = 1 LIMIT 1");
        $stmt->execute([$target]);
    } else {
        $target = strtolower(trim($target));
        if (!filter_var($target, FILTER_VALIDATE_EMAIL)) {
            jsonOut(['ok' => false, 'error' => 'ایمیل معتبر نیست.'], 422);
        }
        $stmt = $db->prepare("SELECT id, full_name FROM users WHERE email = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$target]);
    }

    /* Rate limit — قبل از جست‌وجوی کاربر تا وجود/عدم وجود حساب لو نرود */
    $rlKey = $channel . ':' . $target;

    if (rate_limit_exceeded('reset_req_target', $rlKey, 1, 60)) {
        tooManyRequests('برای ارسال مجدد کد، یک دقیقه صبر کنید.', 60);
    }
    if (
        rate_limit_exceeded('reset_req_target', $rlKey, 3, 900) ||
        rate_limit_exceeded('reset_req_ip', $ip, 10, 3600)
    ) {
        tooManyRequests('درخواست‌های بازیابی بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.', 900);
    }

    rate_limit_hit('reset_req_target', $rlKey);
    rate_limit_hit('reset_req_ip', $ip);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    /* امنیت: حتی اگر کاربر نبود، پیام موفق برمی‌گردد */
    if (!$user) {
        jsonOut([
            'ok'  => true,
            'msg' => 'اگر این ' . ($channel === 'sms' ? 'شماره' : 'ایمیل') . ' در سیستم ثبت باشد، کد ارسال می‌شود.',
        ]);
    }

    /* ساخت کد */
    $code = create_password_reset($db, (int)$user['id'], $channel, $target);

    /* ═══ ارسال واقعی با NotifyService (ASA پیامک) ═══ */
    try {
        if ($channel === 'sms') {
            $patternId = Setting::getInt('sms_pattern_password_reset', 0);

            if ($patternId <= 0) {
                throw new RuntimeException('Pattern بازیابی رمز تنظیم نشده است.');
            }

            SmsService::sendPattern(
                $target,
                $patternId,
                [
                    'CODE' => $code
                ],
                (int)$user['id'],
                null,
                'password_reset'
            );
        }
    } catch (Throwable $e) {
        error_log('RESET NOTIFY FAILED: ' . $e->getMessage());
    }
    jsonOut([
        'ok'  => true,
        'msg' => 'اگر این ' . ($channel === 'sms' ? 'شماره' : 'ایمیل') . ' در سیستم ثبت باشد، کد ارسال می‌شود.',
    ]);
}

/* ═══ مرحله ۲: تأیید کد و رمز جدید ═══ */
if ($step === 'reset') {

    $channel = trim((string)($_POST['channel'] ?? ''));
    $target  = trim((string)($_POST['target'] ?? ''));
    $code    = trim((string)($_POST['code'] ?? ''));

    if ($channel !== 'sms') {
        jsonOut(['ok' => false, 'error' => 'روش بازیابی نامعتبر است.'], 422);
    }

    $target = strtr($target, [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ]);
    $code = strtr($code, [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ]);

    if (!preg_match('/^09\d{9}$/', $target) || !preg_match('/^\d{6}$/', $code)) {
        jsonOut(['ok' => false, 'error' => 'کد نامعتبر یا منقضی شده است.'], 422);
    }

    $rlKey = 'sms:' . $target;
    if (
        rate_limit_exceeded('reset_verify_target', $rlKey, 5, 900) ||
        rate_limit_exceeded('reset_verify_ip', $ip, 20, 900)
    ) {
        tooManyRequests('تلاش‌های ناموفق زیاد. ۱۵ دقیقه دیگر دوباره تلاش کنید.', 900);
    }

    $newPass  = (string)($_POST['new_password'] ?? '');
    $newPass2 = (string)($_POST['new_password2'] ?? '');

    if (strlen($newPass) < 4) {
        jsonOut(['ok' => false, 'error' => 'رمز جدید باید حداقل ۴ کاراکتر باشد.'], 422);
    }
    if ($newPass !== $newPass2) {
        jsonOut(['ok' => false, 'error' => 'تکرار رمز صحیح نیست.'], 422);
    }

    $stmt = $db->prepare("SELECT id FROM users WHERE mobile = ? AND role = 'customer' AND is_active = 1 LIMIT 1");
    $stmt->execute([$target]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $matchedResetId = 0;
    $userId = (int)($user['id'] ?? 0);
    if ($userId > 0) {
        $stmt = $db->prepare("
            SELECT id, code_hash
            FROM password_resets
            WHERE user_id = ? AND channel = 'sms' AND destination = ?
              AND code_hash IS NOT NULL AND used_at IS NULL AND expires_at > NOW()
            ORDER BY id DESC LIMIT 5
        ");
        $stmt->execute([$userId, $target]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $candidate) {
            if (password_verify($code, (string)$candidate['code_hash'])) {
                $matchedResetId = (int)$candidate['id'];
                break;
            }
        }
    }

    if ($matchedResetId <= 0) {
        rate_limit_hit('reset_verify_target', $rlKey);
        rate_limit_hit('reset_verify_ip', $ip);
        jsonOut(['ok' => false, 'error' => 'کد نامعتبر یا منقضی شده است.'], 422);
    }

    try {
        $db->beginTransaction();

        $lock = $db->prepare("
            SELECT id, code_hash
            FROM password_resets
            WHERE id = ? AND user_id = ? AND channel = 'sms'
              AND destination = ? AND code_hash IS NOT NULL
              AND used_at IS NULL AND expires_at > NOW()
            FOR UPDATE
        ");
        $lock->execute([$matchedResetId, $userId, $target]);
        $lockedReset = $lock->fetch(PDO::FETCH_ASSOC);

        if (!$lockedReset || !password_verify($code, (string)$lockedReset['code_hash'])) {
            $db->rollBack();
            rate_limit_hit('reset_verify_target', $rlKey);
            rate_limit_hit('reset_verify_ip', $ip);
            jsonOut(['ok' => false, 'error' => 'کد نامعتبر یا منقضی شده است.'], 422);
        }

        $updateUser = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND role = 'customer' AND is_active = 1");
        $updateUser->execute([password_hash($newPass, PASSWORD_DEFAULT), $userId]);

        if ($updateUser->rowCount() !== 1) {
            // A valid reset must target an active customer account.
            $roleCheck = $db->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer' AND is_active = 1 LIMIT 1");
            $roleCheck->execute([$userId]);
            if (!$roleCheck->fetchColumn()) {
                throw new RuntimeException('Password reset target is not an active customer.');
            }
        }

        // Consume every outstanding reset code for this account, not just this row.
        $db->prepare("UPDATE password_resets SET used_at = NOW(), code_hash = NULL WHERE user_id = ? AND used_at IS NULL")
            ->execute([$userId]);

        $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                      VALUES (?, 'password.reset', 'user', ?, ?)")
            ->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? null]);

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[password-reset] ' . $e->getMessage());
        jsonOut(['ok' => false, 'error' => 'تغییر رمز انجام نشد. دوباره تلاش کنید.'], 500);
    }

    rate_limit_clear('reset_verify_target', $rlKey);
    jsonOut(['ok' => true, 'msg' => 'رمز عبور با موفقیت تغییر کرد.']);
}

jsonOut(['ok' => false, 'error' => 'درخواست نامعتبر'], 400);
