<?php
/* Auto-detect bootstrap (local + host) */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/settings.php';
require_once ROOT_PATH . '/app/services/SmsService.php';

require_admin();

$db       = db();
$adminId  = (int)$_SESSION['admin_id'];
$flash    = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $do = $_POST['do'] ?? '';

    /* ۱) تغییر نام — شماره موبایل فقط از مسیر تأیید پیامکی قابل تغییر است. */
    if ($do === 'update_info') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        if (mb_strlen($fullName) < 3 || mb_strlen($fullName) > 100) {
            $flashErr = 'نام و نام خانوادگی را به‌درستی وارد کنید.';
        } else {
            $db->prepare("UPDATE users SET full_name = ? WHERE id = ? AND role = 'admin'")
                ->execute([$fullName, $adminId]);
            $_SESSION['admin_name'] = $fullName;
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'profile.update', 'user', ?, ?)
            ")->execute([$adminId, $adminId, client_ip()]);
            $flash = 'اطلاعات پروفایل به‌روزرسانی شد.';
        }
    } elseif ($do === 'request_mobile_code') {
        $digits = static fn(string $v): string => strtr(trim($v), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $newMobile = $digits((string)($_POST['new_mobile'] ?? ''));
        if (!preg_match('/^09\d{9}$/', $newMobile)) {
            $flashErr = 'شماره موبایل جدید معتبر نیست.';
        } else {
            $currentStmt = $db->prepare("SELECT mobile FROM users WHERE id = ? AND role = 'admin' AND is_active = 1 LIMIT 1");
            $currentStmt->execute([$adminId]);
            $currentAccount = $currentStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            if (hash_equals((string)($currentAccount['mobile'] ?? ''), $newMobile)) {
                $flashErr = 'این شماره در حال حاضر روی حساب شما ثبت شده است.';
            } else {
                $exists = $db->prepare('SELECT id FROM users WHERE mobile = ? LIMIT 1');
                $exists->execute([$newMobile]);
                if ($exists->fetchColumn()) {
                    $flashErr = 'این شماره قبلاً برای حساب دیگری ثبت شده است.';
                } else {
                    $requestKey = (string)$adminId . ':' . $newMobile;
                    $requestIp = client_ip();
                    if (
                        rate_limit_exceeded('admin_mobile_request', $requestKey, 1, 60) ||
                        rate_limit_exceeded('admin_mobile_request', $requestKey, 3, 900) ||
                        rate_limit_exceeded('admin_mobile_request_ip', $requestIp, 10, 3600)
                    ) {
                        $flashErr = 'درخواست ارسال کد بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.';
                    } else {
                        $patternId = Setting::getInt('sms_pattern_password_reset', 0);
                        if ($patternId <= 0) {
                            $flashErr = 'الگوی پیامک فراموشی رمز در تنظیمات تعریف نشده است.';
                        } else {
                            $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
                            $codeHash = password_hash($code, PASSWORD_DEFAULT);
                            rate_limit_hit('admin_mobile_request', $requestKey);
                            rate_limit_hit('admin_mobile_request_ip', $requestIp);
                            $db->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
                                ->execute([$adminId]);
                            $db->prepare("
                                INSERT INTO password_resets (user_id, token, channel, destination, code_hash, expires_at)
                                VALUES (?, ?, 'sms', ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))
                            ")->execute([$adminId, bin2hex(random_bytes(32)), $newMobile, $codeHash]);
                            $resetId = (int)$db->lastInsertId();
                            try {
                                SmsService::sendPattern(
                                    $newMobile,
                                    $patternId,
                                    ['CODE' => $code],
                                    $adminId,
                                    null,
                                    'admin_mobile_verification'
                                );
                                $flash = 'کد تأیید به شماره جدید مدیر ارسال شد و ۱۰ دقیقه اعتبار دارد.';
                            } catch (Throwable $smsError) {
                                $db->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ? AND used_at IS NULL')
                                    ->execute([$resetId]);
                                error_log('[admin-profile:mobile-sms] ' . $smsError->getMessage());
                                $flashErr = 'ارسال پیامک انجام نشد. کمی بعد دوباره تلاش کنید.';
                            }
                        }
                    }
                }
            }
        }
    } elseif ($do === 'verify_mobile_code') {
        $digits = static fn(string $v): string => strtr(trim($v), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $newMobile = $digits((string)($_POST['new_mobile'] ?? ''));
        $code = $digits((string)($_POST['verification_code'] ?? ''));
        $verifyKey = (string)$adminId . ':' . $newMobile;
        $verifyIp = client_ip();
        if (!preg_match('/^09\\d{9}$/', $newMobile) || !preg_match('/^\\d{6}$/', $code)) {
            $flashErr = 'شماره موبایل یا کد تأیید معتبر نیست.';
        } elseif (
            rate_limit_exceeded('admin_mobile_verify', $verifyKey, 5, 900) ||
            rate_limit_exceeded('admin_mobile_verify_ip', $verifyIp, 20, 900)
        ) {
            $flashErr = 'تعداد تلاش‌های ناموفق زیاد است. ۱۵ دقیقه دیگر دوباره تلاش کنید.';
        } else {
            try {
                $db->beginTransaction();
                $verify = $db->prepare("
                    SELECT id, code_hash
                    FROM password_resets
                    WHERE user_id = ? AND channel = 'sms' AND destination = ?
                      AND code_hash IS NOT NULL AND used_at IS NULL AND expires_at > NOW()
                    ORDER BY id DESC LIMIT 1 FOR UPDATE
                ");
                $verify->execute([$adminId, $newMobile]);
                $candidate = $verify->fetch(PDO::FETCH_ASSOC);
                $resetId = (int)($candidate['id'] ?? 0);
                $valid = $resetId > 0 && password_verify($code, (string)($candidate['code_hash'] ?? ''));
                if (!$valid) {
                    $db->rollBack();
                    rate_limit_hit('admin_mobile_verify', $verifyKey);
                    rate_limit_hit('admin_mobile_verify_ip', $verifyIp);
                    $flashErr = 'کد تأیید اشتباه است یا اعتبار آن پایان یافته است.';
                } else {
                    $exists = $db->prepare('SELECT id FROM users WHERE mobile = ? AND id <> ? LIMIT 1');
                    $exists->execute([$newMobile, $adminId]);
                    if ($exists->fetchColumn()) {
                        $db->rollBack();
                        $flashErr = 'این شماره در این فاصله برای حساب دیگری ثبت شده است.';
                    } else {
                        $updateMobile = $db->prepare("UPDATE users SET mobile = ?, mobile_verified_at = NOW() WHERE id = ? AND role = 'admin' AND is_active = 1");
                        $updateMobile->execute([$newMobile, $adminId]);
                        if ($updateMobile->rowCount() !== 1) {
                            $db->rollBack();
                            $flashErr = 'حساب مدیر فعال نیست یا تغییر شماره انجام نشد.';
                        } else {
                            $db->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
                                ->execute([$adminId]);
                            $db->prepare("
                                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                                VALUES (?, 'admin.mobile.change', 'user', ?, ?)
                            ")->execute([$adminId, $adminId, $verifyIp]);
                            $db->commit();
                            rate_limit_clear('admin_mobile_verify', $verifyKey);
                            rate_limit_clear('admin_mobile_verify_ip', $verifyIp);
                            $flash = 'شماره موبایل مدیر با موفقیت تأیید و تغییر کرد.';
                        }
                    }
                }
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                error_log('[admin-profile:mobile-verify] ' . $e->getMessage());
                $flashErr = 'تأیید شماره موبایل انجام نشد. دوباره تلاش کنید.';
            }
        }
    } elseif ($do === 'change_password') {
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $limitKey = (string)$adminId;
        $limitIp = client_ip();
        $stmt = $db->prepare("SELECT password_hash FROM users WHERE id = ? AND role = 'admin' AND is_active = 1 LIMIT 1");
        $stmt->execute([$adminId]);
        $hash = (string)($stmt->fetchColumn() ?: '');

        if (rate_limit_exceeded('admin_profile_password_change', $limitKey, 5, 900)
            || rate_limit_exceeded('admin_profile_password_change_ip', $limitIp, 20, 900)) {
            $flashErr = 'تعداد دفعات تغییر رمز بیش از حد مجاز است. ۱۵ دقیقه دیگر دوباره تلاش کنید.';
        } elseif (strlen($new) < 12) {
            $flashErr = 'رمز مدیر باید حداقل ۱۲ کاراکتر باشد.';
        } elseif ($new !== $confirm) {
            $flashErr = 'تکرار رمز با رمز جدید مطابقت ندارد.';
        } elseif ($hash !== '' && password_verify($new, $hash)) {
            $flashErr = 'رمز جدید باید با رمز فعلی متفاوت باشد.';
        } else {
            try {
                $newHash = password_hash($new, PASSWORD_DEFAULT);
                $db->beginTransaction();
                $updatePassword = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND role = 'admin' AND is_active = 1");
                $updatePassword->execute([$newHash, $adminId]);
                if ($updatePassword->rowCount() !== 1) {
                    throw new RuntimeException('حساب مدیر فعال نیست یا تغییر رمز انجام نشد.');
                }
                $db->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
                    ->execute([$adminId]);
                $db->prepare("
                    INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                    VALUES (?, 'profile.change_password', 'user', ?, ?)
                ")->execute([$adminId, $adminId, $limitIp]);
                $db->commit();
                rate_limit_hit('admin_profile_password_change', $limitKey);
                rate_limit_hit('admin_profile_password_change_ip', $limitIp);
                if (!session_regenerate_id(true)) {
                    logout_session();
                    header('Location: /admin/login?password_changed=1');
                    exit;
                }
                $_SESSION['pw_fp'] = session_password_fingerprint($newHash);
                $_SESSION['pw_checked_at'] = time();
                $flash = 'رمز عبور تغییر کرد.';
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                error_log('[admin-profile:password-change] ' . $e->getMessage());
                $flashErr = 'تغییر رمز عبور انجام نشد. دوباره تلاش کنید.';
            }
        }
    }
}

/* بارگذاری اطلاعات کاربر */
$stmt = $db->prepare("SELECT id, full_name, mobile, last_login_at, created_at FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$adminId]);
$admin = $stmt->fetch();

if (!$admin) {
    logout_session();
    header('Location: /admin/login');
    exit;
}

$activeMenu = 'profile';
$pageTitle  = 'پروفایل مدیر';

ob_start();
?>

<div class="admin-page-intro">
    <div>
        <span class="admin-kicker">حساب کاربری</span>
        <h1>پروفایل مدیر</h1>
        <p>مدیریت اطلاعات حساب کاربری و رمز عبور.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-success" style="background:#e8f5ee;color:#1a7f4b;padding:12px 16px;border-radius:8px;margin-bottom:16px;">
        ✓ <?= htmlspecialchars($flash) ?>
    </div>
<?php endif; ?>
<?php if ($flashErr): ?>
    <div class="alert alert-error" style="background:#fff0f0;color:#c62828;padding:12px 16px;border-radius:8px;margin-bottom:16px;">
        ✗ <?= htmlspecialchars($flashErr) ?>
    </div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">

    <!-- فرم ویرایش اطلاعات -->
    <div class="admin-card" style="background:#fff;border:1px solid var(--card-border);border-radius:14px;padding:18px;">
        <h3 style="font-size:.95rem;margin:0 0 12px;">اطلاعات حساب</h3>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="update_info">

            <div style="margin-bottom:14px;">
                <label style="font-size:.82rem;font-weight:700;display:block;margin-bottom:6px;">نام و نام خانوادگی:</label>
                <input type="text" name="full_name" required
                    value="<?= htmlspecialchars($admin['full_name']) ?>"
                    style="width:100%;padding:8px 10px;border:1px solid #ddd;border-radius:6px;">
            </div>

            <div style="margin-bottom:14px;">
                <label style="font-size:.82rem;font-weight:700;display:block;margin-bottom:6px;">شماره موبایل تأییدشده:</label>
                <input type="text" readonly dir="ltr"
                    value="<?= htmlspecialchars($admin['mobile']) ?>"
                    style="width:100%;padding:8px 10px;border:1px solid #ddd;border-radius:6px;background:#f8fafc;">
                <small style="color:#667085;">برای تغییر شماره، از بخش «تغییر شماره موبایل» و تأیید پیامکی استفاده کنید.</small>
            </div>

            <div style="margin-bottom:14px;font-size:.72rem;color:#999;">
                آخرین ورود: <?= jdate_fa($admin['last_login_at'] ?? null, true) ?>
                <br>تاریخ ثبت: <?= jdate_fa($admin['created_at']) ?>
            </div>

            <button type="submit" style="padding:8px 18px;background:var(--teal-700);color:#fff;border:none;border-radius:6px;cursor:pointer;">
                ذخیره
            </button>
        </form>
    </div>

    <!-- فرم تغییر رمز -->
    <div class="admin-card" style="background:#fff;border:1px solid var(--card-border);border-radius:14px;padding:18px;">
        <h3 style="font-size:.95rem;margin:0 0 12px;">تغییر رمز عبور</h3>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="change_password">

            <div style="margin-bottom:14px;">
                <label style="font-size:.82rem;font-weight:700;display:block;margin-bottom:6px;">رمز جدید مدیر (حداقل ۱۲ کاراکتر):</label>
                <input type="password" name="new_password" required minlength="12"
                    style="width:100%;padding:8px 10px;border:1px solid #ddd;border-radius:6px;">
            </div>

            <div style="margin-bottom:14px;">
                <label style="font-size:.82rem;font-weight:700;display:block;margin-bottom:6px;">تکرار رمز جدید:</label>
                <input type="password" name="confirm_password" required minlength="12"
                    style="width:100%;padding:8px 10px;border:1px solid #ddd;border-radius:6px;">
            </div>

            <button type="submit" style="padding:8px 18px;background:var(--teal-700);color:#fff;border:none;border-radius:6px;cursor:pointer;">
                تغییر رمز
            </button>
        </form>
    </div>

<div class="admin-card" style="background:#fff;border:1px solid var(--card-border);border-radius:14px;padding:18px;margin-top:16px;">
    <h3 style="font-size:.95rem;margin:0 0 8px;">تغییر شماره موبایل</h3>
    <p style="font-size:.78rem;color:#667085;line-height:1.9;margin:0 0 14px;">برای تغییر شماره مدیر، کد پیامکی به شماره جدید ارسال می‌شود و پس از تأیید اعمال خواهد شد.</p>
    <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:end;">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="request_mobile_code">
        <div>
            <label style="font-size:.82rem;font-weight:700;display:block;margin-bottom:6px;">شماره موبایل جدید</label>
            <input type="text" name="new_mobile" required pattern="09[0-9]{9}" inputmode="tel" dir="ltr" placeholder="09xxxxxxxxx" style="width:100%;padding:8px 10px;border:1px solid #ddd;border-radius:6px;">
        </div>
        <button type="submit" style="padding:8px 18px;background:var(--teal-700);color:#fff;border:none;border-radius:6px;cursor:pointer;">ارسال کد تأیید</button>
    </form>
    <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:end;margin-top:14px;">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="verify_mobile_code">
        <div>
            <label style="font-size:.82rem;font-weight:700;display:block;margin-bottom:6px;">شماره موبایل جدید</label>
            <input type="text" name="new_mobile" required pattern="09[0-9]{9}" inputmode="tel" dir="ltr" placeholder="09xxxxxxxxx" style="width:100%;padding:8px 10px;border:1px solid #ddd;border-radius:6px;">
        </div>
        <div>
            <label style="font-size:.82rem;font-weight:700;display:block;margin-bottom:6px;">کد پیامک‌شده</label>
            <input type="text" name="verification_code" required pattern="[0-9۰-۹]{6}" maxlength="6" inputmode="numeric" dir="ltr" style="width:100%;padding:8px 10px;border:1px solid #ddd;border-radius:6px;">
        </div>
        <button type="submit" style="padding:8px 18px;background:var(--teal-700);color:#fff;border:none;border-radius:6px;cursor:pointer;">تأیید و تغییر شماره</button>
    </form>
</div>

<!-- خروج امن -->
<div style="margin-top:20px;text-align:left;">
    <a href="/admin/logout?t=<?= urlencode(logout_token()) ?>" class="admin-soft-action" style="background:#fff0f0;color:#c62828;text-decoration:none;padding:8px 18px;border-radius:6px;display:inline-block;">
        خروج از سامانه
    </a>
</div>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
