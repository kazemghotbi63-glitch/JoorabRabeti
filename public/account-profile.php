<?php
declare(strict_types=1);

/* RABETI — Customer profile */
$__bp = [
    __DIR__ . '/../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../config/bootstrap.php',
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
require_once ROOT_PATH . '/app/services/AddressService.php';
require_once ROOT_PATH . '/app/services/SmsService.php';

if (!is_customer_logged_in()) {
    header('Location: /');
    exit;
}

$db = db();
$userId = (int)$_SESSION['customer_id'];
$flashSuccess = (string)($_SESSION['profile_flash_success'] ?? '');
$flashError = (string)($_SESSION['profile_flash_error'] ?? '');
unset($_SESSION['profile_flash_success'], $_SESSION['profile_flash_error']);

$digitsToEnglish = static fn(string $value): string => strtr(trim($value), [
    '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
    '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
    '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
]);
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$validNationalCode = static function (string $code): bool {
    if (!preg_match('/^\d{10}$/', $code) || preg_match('/^(\d)\1{9}$/', $code)) {
        return false;
    }
    $sum = 0;
    for ($i = 0; $i < 9; $i++) {
        $sum += (int)$code[$i] * (10 - $i);
    }
    $remainder = $sum % 11;
    $check = (int)$code[9];
    return $remainder < 2 ? $check === $remainder : $check === 11 - $remainder;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_profile') {
            $fullName = trim((string)($_POST['full_name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $birthDateInput = trim(en_digits((string)($_POST['birth_date'] ?? '')));
            $birthDate = '';
            $nationalCode = $digitsToEnglish((string)($_POST['national_code'] ?? ''));
            $customerType = (string)($_POST['customer_type'] ?? 'real');

            if ($fullName === '' || mb_strlen($fullName) > 100) {
                throw new RuntimeException('نام و نام خانوادگی را به‌درستی وارد کنید.');
            }
            if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) {
                throw new RuntimeException('نشانی ایمیل معتبر نیست.');
            }
            if ($birthDateInput !== '') {
                if (
                    preg_match('/^(\d{4}[\/\.-]\d{1,2}[\/\.-]\d{1,2})$/', $birthDateInput, $birthParts)
                    && (int)substr($birthParts[1], 0, 4) >= 1200
                    && (int)substr($birthParts[1], 0, 4) <= 1599
                ) {
                    $birthDate = jalali_to_gregorian($birthParts[1]) ?? '';
                } else {
                    $gregorianDate = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDateInput);
                    if ($gregorianDate && $gregorianDate->format('Y-m-d') === $birthDateInput) {
                        $birthDate = $gregorianDate->format('Y-m-d');
                    }
                }
                $date = $birthDate !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate) : false;
                if (!$date || $date->format('Y-m-d') !== $birthDate || $date > new DateTimeImmutable('today')) {
                    throw new RuntimeException('تاریخ تولد شمسی معتبر نیست.');
                }
            }
            if ($nationalCode !== '' && !$validNationalCode($nationalCode)) {
                throw new RuntimeException('کد ملی واردشده معتبر نیست.');
            }
            if (!in_array($customerType, ['real', 'legal'], true)) {
                throw new RuntimeException('نوع مشتری نامعتبر است.');
            }

            $duplicate = $db->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
            $duplicate->execute([$email !== '' ? $email : null, $userId]);
            if ($email !== '' && $duplicate->fetchColumn()) {
                throw new RuntimeException('این ایمیل قبلاً برای حساب دیگری ثبت شده است.');
            }

            $duplicate = $db->prepare('SELECT id FROM users WHERE national_code = ? AND id <> ? LIMIT 1');
            $duplicate->execute([$nationalCode !== '' ? $nationalCode : null, $userId]);
            if ($nationalCode !== '' && $duplicate->fetchColumn()) {
                throw new RuntimeException('این کد ملی قبلاً در حساب دیگری ثبت شده است.');
            }

            $db->beginTransaction();
            $db->prepare("
                UPDATE users
                SET full_name = ?, email = ?, birth_date = ?, national_code = ?,
                    customer_type = ?, user_type = ?
                WHERE id = ? AND role = 'customer'
            ")->execute([
                $fullName,
                $email !== '' ? $email : null,
                $birthDate !== '' ? $birthDate : null,
                $nationalCode !== '' ? $nationalCode : null,
                $customerType,
                $customerType === 'legal' ? 'legal' : 'real',
                $userId,
            ]);
            $db->prepare("
                UPDATE companies c
                INNER JOIN company_users cu ON cu.company_id = c.id
                SET c.account_type = ?
                WHERE cu.user_id = ? AND cu.role = 'owner'
            ")->execute([
                $customerType === 'legal' ? 'legal_entity' : 'individual_business',
                $userId,
            ]);
            $db->prepare("
                UPDATE company_tax_profiles p
                INNER JOIN company_users cu ON cu.company_id = p.company_id
                SET p.taxpayer_type = ?
                WHERE cu.user_id = ? AND cu.role = 'owner'
            ")->execute([$customerType === 'legal' ? 'legal' : 'individual', $userId]);

            $_SESSION['customer_name'] = $fullName;
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'customer.profile.update', 'user', ?, ?)
            ")->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
            $db->commit();
            $flashSuccess = 'مشخصات شخصی با موفقیت ذخیره شد.';

        } elseif ($action === 'save_business') {
            $companyName = trim((string)($_POST['company_name'] ?? ''));
            $economicCode = $digitsToEnglish((string)($_POST['economic_code'] ?? ''));
            $legalName = trim((string)($_POST['legal_name'] ?? ''));
            $nationalId = $digitsToEnglish((string)($_POST['national_id'] ?? ''));
            $registrationNo = trim((string)($_POST['registration_no'] ?? ''));
            $businessProvince = trim((string)($_POST['business_province'] ?? ''));
            $businessCity = trim((string)($_POST['business_city'] ?? ''));
            $businessAddress = trim((string)($_POST['business_address'] ?? ''));
            $businessPostalCode = $digitsToEnglish((string)($_POST['business_postal_code'] ?? ''));

            if ($economicCode !== '' && !preg_match('/^\d{8,20}$/', $economicCode)) {
                throw new RuntimeException('کد اقتصادی باید فقط شامل ۸ تا ۲۰ رقم باشد.');
            }
            if ($nationalId !== '' && !preg_match('/^\d{10,20}$/', $nationalId)) {
                throw new RuntimeException('شناسه ملی شرکت باید ۱۰ تا ۲۰ رقم باشد.');
            }
            if ($businessPostalCode !== '' && !preg_match('/^\d{10}$/', $businessPostalCode)) {
                throw new RuntimeException('کد پستی محل کسب‌وکار باید ۱۰ رقم باشد.');
            }

            $companyStmt = $db->prepare("
                SELECT c.id, u.full_name, u.customer_type, u.national_code
                FROM companies c
                INNER JOIN company_users cu ON cu.company_id = c.id
                INNER JOIN users u ON u.id = cu.user_id
                WHERE cu.user_id = ? AND cu.role = 'owner' AND u.id = ?
                ORDER BY c.id DESC LIMIT 1
            ");
            $companyStmt->execute([$userId, $userId]);
            $company = $companyStmt->fetch(PDO::FETCH_ASSOC);
            if (!$company) {
                throw new RuntimeException('پرونده کسب‌وکار حساب شما پیدا نشد.');
            }
            $companyId = (int)$company['id'];
            $customerType = (string)$company['customer_type'];

            $db->beginTransaction();
            $db->prepare("UPDATE users SET company_name = ?, economic_code = ? WHERE id = ?")
                ->execute([
                    $companyName !== '' ? $companyName : null,
                    $economicCode !== '' ? $economicCode : null,
                    $userId,
                ]);

            $db->prepare("
                UPDATE companies SET name = ?, account_type = ? WHERE id = ?
            ")->execute([
                $companyName !== '' ? $companyName : (string)$company['full_name'],
                $customerType === 'legal' ? 'legal_entity' : 'individual_business',
                $companyId,
            ]);

            $db->prepare("
                INSERT INTO company_tax_profiles
                    (company_id, taxpayer_type, legal_name, national_code, economic_code,
                     national_id, registration_no, verification_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'unverified')
                ON DUPLICATE KEY UPDATE
                    taxpayer_type = VALUES(taxpayer_type),
                    legal_name = VALUES(legal_name),
                    national_code = VALUES(national_code),
                    economic_code = VALUES(economic_code),
                    national_id = VALUES(national_id),
                    registration_no = VALUES(registration_no),
                    verification_status = IF(verification_status = 'authority_verified', verification_status, 'unverified')
            ")->execute([
                $companyId,
                $customerType === 'legal' ? 'legal' : 'individual',
                $legalName !== '' ? $legalName : null,
                !empty($company['national_code']) ? $company['national_code'] : null,
                $economicCode !== '' ? $economicCode : null,
                $nationalId !== '' ? $nationalId : null,
                $registrationNo !== '' ? $registrationNo : null,
            ]);

            $location = $db->prepare("
                SELECT id FROM company_business_locations
                WHERE company_id = ? AND is_default = 1
                ORDER BY id DESC LIMIT 1
            ");
            $location->execute([$companyId]);
            $locationId = (int)($location->fetchColumn() ?: 0);
            $hasBusinessAddress = $businessProvince !== '' || $businessCity !== ''
                || $businessAddress !== '' || $businessPostalCode !== '';

            if ($locationId > 0) {
                $db->prepare("
                    UPDATE company_business_locations
                    SET province = ?, city = ?, address = ?, postal_code = ?
                    WHERE id = ? AND company_id = ?
                ")->execute([
                    $businessProvince !== '' ? $businessProvince : null,
                    $businessCity !== '' ? $businessCity : null,
                    $businessAddress !== '' ? $businessAddress : null,
                    $businessPostalCode !== '' ? $businessPostalCode : null,
                    $locationId,
                    $companyId,
                ]);
            } elseif ($hasBusinessAddress) {
                $db->prepare("
                    INSERT INTO company_business_locations
                        (company_id, label, province, city, address, postal_code, is_default)
                    VALUES (?, 'نشانی کسب‌وکار', ?, ?, ?, ?, 1)
                ")->execute([
                    $companyId,
                    $businessProvince !== '' ? $businessProvince : null,
                    $businessCity !== '' ? $businessCity : null,
                    $businessAddress !== '' ? $businessAddress : null,
                    $businessPostalCode !== '' ? $businessPostalCode : null,
                ]);
            }

            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'customer.business_profile.update', 'user', ?, ?)
            ")->execute([$userId, $userId, client_ip()]);
            $db->commit();
            $flashSuccess = 'اطلاعات فروشگاه و شرکت ذخیره شد.';
        } elseif ($action === 'request_mobile_code') {
            $newMobile = $digitsToEnglish((string)($_POST['new_mobile'] ?? ''));
            if (!preg_match('/^09\d{9}$/', $newMobile)) {
                throw new RuntimeException('شماره موبایل جدید معتبر نیست.');
            }

            $current = $db->prepare('SELECT mobile FROM users WHERE id = ? LIMIT 1');
            $current->execute([$userId]);
            if (hash_equals((string)$current->fetchColumn(), $newMobile)) {
                throw new RuntimeException('این شماره در حال حاضر روی حساب شما ثبت شده است.');
            }

            $exists = $db->prepare('SELECT id FROM users WHERE mobile = ? LIMIT 1');
            $exists->execute([$newMobile]);
            if ($exists->fetchColumn()) {
                throw new RuntimeException('این شماره قبلاً برای حساب دیگری ثبت شده است.');
            }

            // Changing the account recovery number requires recent proof of the current password.
            $currentPassword = (string)($_POST['current_password'] ?? '');
            $mobileReauthKey = (string)$userId;
            $mobileReauthIp = client_ip();
            if (
                rate_limit_exceeded('profile_mobile_reauth', $mobileReauthKey, 5, 900) ||
                rate_limit_exceeded('profile_mobile_reauth_ip', $mobileReauthIp, 20, 900)
            ) {
                throw new RuntimeException('تعداد تلاش‌های تأیید رمز فعلی بیش از حد مجاز است. ۱۵ دقیقه دیگر دوباره تلاش کنید.');
            }
            $passwordStmt = $db->prepare("SELECT password_hash FROM users WHERE id = ? AND role = 'customer' AND is_active = 1 LIMIT 1");
            $passwordStmt->execute([$userId]);
            $currentHash = (string)($passwordStmt->fetchColumn() ?: '');
            if ($currentPassword === '' || !password_verify($currentPassword, $currentHash)) {
                rate_limit_hit('profile_mobile_reauth', $mobileReauthKey);
                rate_limit_hit('profile_mobile_reauth_ip', $mobileReauthIp);
                throw new RuntimeException('برای تغییر شماره، ابتدا رمز عبور فعلی حساب را درست وارد کنید.');
            }
            rate_limit_clear('profile_mobile_reauth', $mobileReauthKey);
            rate_limit_clear('profile_mobile_reauth_ip', $mobileReauthIp);

            $rlKey = 'profile-mobile:' . $userId . ':' . $newMobile;
            if (rate_limit_exceeded('profile_mobile_request', $rlKey, 1, 60)
                || rate_limit_exceeded('profile_mobile_request', $rlKey, 3, 900)
                || rate_limit_exceeded('profile_mobile_request_ip', client_ip(), 10, 3600)) {
                throw new RuntimeException('درخواست ارسال کد بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.');
            }

            $patternId = Setting::getInt('sms_pattern_password_reset', 0);
            if ($patternId <= 0) {
                throw new RuntimeException('الگوی پیامک فراموشی رمز در تنظیمات تعریف نشده است.');
            }

            $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $codeHash = password_hash($code, PASSWORD_DEFAULT);
            rate_limit_hit('profile_mobile_request', $rlKey);
            rate_limit_hit('profile_mobile_request_ip', client_ip());
            $db->prepare("
                UPDATE password_resets
                SET used_at = NOW()
                WHERE user_id = ? AND channel = 'sms' AND used_at IS NULL
            ")->execute([$userId]);
            $db->prepare("
                INSERT INTO password_resets (user_id, token, channel, destination, code_hash, expires_at)
                VALUES (?, ?, 'sms', ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))
            ")->execute([$userId, bin2hex(random_bytes(32)), $newMobile, $codeHash]);
            $resetId = (int)$db->lastInsertId();

            try {
                SmsService::sendPattern(
                    $newMobile,
                    $patternId,
                    ['CODE' => $code],
                    $userId,
                    null,
                    'profile_mobile_verification'
                );
            } catch (Throwable $smsError) {
                $db->prepare("
                    UPDATE password_resets
                    SET used_at = NOW()
                    WHERE id = ? AND used_at IS NULL
                ")->execute([$resetId]);
                throw new RuntimeException('ارسال پیامک انجام نشد. کمی بعد دوباره تلاش کنید.');
            }

            $flashSuccess = 'کد تأیید به شماره جدید ارسال شد. کد تا ۱۰ دقیقه اعتبار دارد.';
        } elseif ($action === 'verify_mobile_code') {
            $newMobile = $digitsToEnglish((string)($_POST['new_mobile'] ?? ''));
            $code = $digitsToEnglish((string)($_POST['verification_code'] ?? ''));
            if (!preg_match('/^09\d{9}$/', $newMobile) || !preg_match('/^\d{6}$/', $code)) {
                throw new RuntimeException('شماره موبایل یا کد تأیید معتبر نیست.');
            }

            $rlKey = 'profile-mobile-verify:' . $userId . ':' . $newMobile;
            $verifyIp = client_ip();
            if (rate_limit_exceeded('profile_mobile_verify', $rlKey, 5, 900)
                || rate_limit_exceeded('profile_mobile_verify_ip', $verifyIp, 20, 900)) {
                throw new RuntimeException('تعداد تلاش‌های ناموفق زیاد است. ۱۵ دقیقه دیگر دوباره تلاش کنید.');
            }

            $db->beginTransaction();
            $verify = $db->prepare("
                SELECT id, code_hash
                FROM password_resets
                WHERE user_id = ? AND channel = 'sms' AND destination = ?
                  AND code_hash IS NOT NULL AND used_at IS NULL AND expires_at > NOW()
                ORDER BY id DESC LIMIT 1 FOR UPDATE
            ");
            $verify->execute([$userId, $newMobile]);
            $candidate = $verify->fetch(PDO::FETCH_ASSOC);
            $resetId = (int)($candidate['id'] ?? 0);
            $codeValid = $resetId > 0
                && password_verify($code, (string)($candidate['code_hash'] ?? ''));

            if (!$codeValid) {
                $db->rollBack();
                rate_limit_hit('profile_mobile_verify', $rlKey);
                rate_limit_hit('profile_mobile_verify_ip', $verifyIp);
                throw new RuntimeException('کد تأیید اشتباه است یا اعتبار آن پایان یافته است.');
            }

            $exists = $db->prepare('SELECT id FROM users WHERE mobile = ? AND id <> ? LIMIT 1');
            $exists->execute([$newMobile, $userId]);
            if ($exists->fetchColumn()) {
                $db->rollBack();
                throw new RuntimeException('این شماره در این فاصله برای حساب دیگری ثبت شده است.');
            }

            $db->prepare('UPDATE users SET mobile = ?, mobile_verified_at = NOW() WHERE id = ?')
                ->execute([$newMobile, $userId]);
            // با تغییر شماره، همه کدهای قدیمی بازیابی/تأیید قبلی بی‌اعتبار می‌شوند.
            $db->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
                ->execute([$userId]);
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'customer.mobile.change', 'user', ?, ?)
            ")->execute([$userId, $userId, client_ip()]);
            $db->commit();

            rate_limit_clear('profile_mobile_verify', $rlKey);
            rate_limit_clear('profile_mobile_verify_ip', $verifyIp);
            $flashSuccess = 'شماره موبایل با موفقیت تغییر و تأیید شد.';
        } elseif ($action === 'change_password') {
            $currentPassword = (string)($_POST['current_password'] ?? '');
            $newPassword = (string)($_POST['new_password'] ?? '');
            $confirmPassword = (string)($_POST['confirm_password'] ?? '');

            $stmt = $db->prepare('SELECT password_hash FROM users WHERE id = ? AND role = \'customer\' LIMIT 1');
            $stmt->execute([$userId]);
            $passwordHash = (string)($stmt->fetchColumn() ?: '');
            $passwordLimitKey = (string)$userId;
            $passwordLimitIp = client_ip();

            if (
                rate_limit_exceeded('profile_password_change', $passwordLimitKey, 5, 900) ||
                rate_limit_exceeded('profile_password_change_ip', $passwordLimitIp, 20, 900)
            ) {
                throw new RuntimeException('تعداد تلاش‌های تأیید رمز فعلی بیش از حد مجاز است. ۱۵ دقیقه دیگر دوباره تلاش کنید.');
            }
            if ($currentPassword === '' || !password_verify($currentPassword, $passwordHash)) {
                rate_limit_hit('profile_password_change', $passwordLimitKey);
                rate_limit_hit('profile_password_change_ip', $passwordLimitIp);
                throw new RuntimeException('رمز عبور فعلی صحیح نیست.');
            }
            rate_limit_clear('profile_password_change', $passwordLimitKey);
            rate_limit_clear('profile_password_change_ip', $passwordLimitIp);

            if (!preg_match('/^\\d{4}$/', $newPassword)) {
                throw new RuntimeException('رمز جدید باید دقیقاً ۴ رقم باشد.');
            }
            if ($newPassword !== $confirmPassword) {
                throw new RuntimeException('تکرار رمز جدید با آن مطابقت ندارد.');
            }
            if (password_verify($newPassword, $passwordHash)) {
                throw new RuntimeException('رمز جدید باید با رمز فعلی متفاوت باشد.');
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $db->beginTransaction();
            try {
                $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $userId]);
                $db->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
                    ->execute([$userId]);
                $db->prepare("
                    INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                    VALUES (?, 'customer.password.change', 'user', ?, ?)
                ")->execute([$userId, $userId, client_ip()]);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }

            if (!session_regenerate_id(true)) {
                logout_session();
                throw new RuntimeException('رمز تغییر کرد؛ لطفاً با رمز جدید دوباره وارد شوید.');
            }
            $_SESSION['pw_fp'] = session_password_fingerprint($newHash);
            $_SESSION['pw_checked_at'] = time();
            $flashSuccess = 'رمز عبور با موفقیت تغییر کرد.';
        } elseif (in_array($action, ['create_address', 'update_address', 'delete_address', 'default_address'], true)) {
            $addressId = (int)($_POST['address_id'] ?? 0);

            if ($action === 'create_address' || $action === 'update_address') {
                $addressData = [
                    'label' => trim((string)($_POST['label'] ?? '')),
                    'province' => trim((string)($_POST['province'] ?? '')),
                    'city' => trim((string)($_POST['city'] ?? '')),
                    'address' => trim((string)($_POST['address'] ?? '')),
                    'postal_code' => $digitsToEnglish((string)($_POST['postal_code'] ?? '')),
                    'plate_no' => trim((string)($_POST['plate_no'] ?? '')),
                    'unit_no' => trim((string)($_POST['unit_no'] ?? '')),
                    'receiver_name' => trim((string)($_POST['receiver_name'] ?? '')),
                    'receiver_mobile' => $digitsToEnglish((string)($_POST['receiver_mobile'] ?? '')),
                    'is_default' => !empty($_POST['is_default']) ? 1 : 0,
                ];
                if ($action === 'create_address') {
                    AddressService::create($userId, $addressData);
                    $flashSuccess = 'نشانی جدید ثبت شد.';
                } else {
                    AddressService::update($userId, $addressId, $addressData);
                    if (!empty($_POST['is_default'])) {
                        AddressService::setDefault($userId, $addressId);
                    } else {
                        $db->prepare("UPDATE customer_addresses SET is_default = 0 WHERE id = ? AND user_id = ?")
                            ->execute([$addressId, $userId]);
                    }
                    $flashSuccess = 'نشانی ویرایش شد.';
                }
            } elseif ($action === 'delete_address') {
                $wasDefault = AddressService::get($userId, $addressId);
                AddressService::deactivate($userId, $addressId);
                if ($wasDefault && (int)$wasDefault['is_default'] === 1) {
                    $nextAddress = AddressService::list($userId);
                    if ($nextAddress) {
                        AddressService::setDefault($userId, (int)$nextAddress[0]['id']);
                    }
                }
                $flashSuccess = 'نشانی حذف شد.';
            } else {
                AddressService::setDefault($userId, $addressId);
                $flashSuccess = 'نشانی پیش‌فرض تغییر کرد.';
            }
        } else {
            throw new RuntimeException('درخواست نامعتبر است.');
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[customer-profile] ' . $e->getMessage());
        $flashError = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'عملیات انجام نشد. لطفاً دوباره تلاش کنید.';
    }

    $_SESSION['profile_flash_success'] = $flashSuccess;
    $_SESSION['profile_flash_error'] = $flashError;
    header('Location: /account/profile');
    exit;
}

/* اطلاعات پروفایل متعلق به حساب واردشده */
$profileStmt = $db->prepare("
    SELECT
        u.id, u.full_name, u.company_name, u.mobile, u.email, u.customer_type,
        u.gender, u.birth_date, u.national_code, u.economic_code, u.mobile_verified_at,
        c.id AS company_id, c.name AS company_record_name,
        ctp.legal_name, ctp.national_id, ctp.registration_no,
        cbl.province AS business_province, cbl.city AS business_city,
        cbl.address AS business_address, cbl.postal_code AS business_postal_code
    FROM users u
    LEFT JOIN company_users cu ON cu.user_id = u.id AND cu.role = 'owner'
    LEFT JOIN companies c ON c.id = cu.company_id
    LEFT JOIN company_tax_profiles ctp ON ctp.company_id = c.id
    LEFT JOIN company_business_locations cbl ON cbl.company_id = c.id AND cbl.is_default = 1
    WHERE u.id = ? AND u.role = 'customer'
    ORDER BY c.id DESC, cbl.id DESC
    LIMIT 1
");
$profileStmt->execute([$userId]);
$profile = $profileStmt->fetch(PDO::FETCH_ASSOC);
if (!$profile) {
    http_response_code(404);
    exit('حساب مشتری پیدا نشد.');
}
$addresses = AddressService::list($userId);

$completeFields = [
    trim((string)$profile['full_name']) !== '',
    trim((string)($profile['email'] ?? '')) !== '',
    !empty($profile['birth_date']),
    !empty($profile['national_code']),
    count($addresses) > 0,
];
$completionPercent = (int)round(count(array_filter($completeFields)) / count($completeFields) * 100);

$pageTitle = 'پروفایل من | رابطی';
$pageDescription = 'مدیریت مشخصات شخصی، نشانی‌ها و امنیت حساب کاربری رابطی.';
$pageRobots = 'noindex,nofollow';
ob_start();
?>

<style>
.rbt-profile{max-width:980px;margin:28px auto 60px;color:#243238}
.rbt-profile-head{display:flex;align-items:center;justify-content:space-between;gap:18px;margin-bottom:22px}
.rbt-profile-head h1{font-size:clamp(22px,3vw,30px);margin:0 0 7px}
.rbt-profile-sub{margin:0;color:#718087;font-size:13px}
.rbt-profile-card{background:#fff;border:1px solid #e8ecec;border-radius:18px;padding:22px;margin-bottom:16px;box-shadow:0 8px 26px rgba(20,50,55,.035)}
.rbt-profile-card h2{font-size:17px;margin:0 0 7px;color:#174e50}
.rbt-profile-help{font-size:12px;color:#78868b;margin:0 0 18px;line-height:1.9}
.rbt-profile-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.rbt-profile-field{display:flex;flex-direction:column;gap:6px}
.rbt-profile-field.full{grid-column:1/-1}
.rbt-profile-field label{font-size:12px;font-weight:700;color:#42545a}
.rbt-profile-field input,.rbt-profile-field select,.rbt-profile-field textarea{width:100%;border:1px solid #dce4e5;border-radius:10px;padding:11px 12px;font:inherit;font-size:13px;background:#fff;color:#243238;box-sizing:border-box}
.rbt-profile-field textarea{min-height:84px;resize:vertical}
.rbt-profile-field input:focus,.rbt-profile-field select:focus,.rbt-profile-field textarea:focus{outline:2px solid rgba(0,105,108,.14);border-color:#08777a}
.rbt-profile-btn{border:0;border-radius:10px;background:#07595c;color:#fff;padding:11px 19px;font:inherit;font-size:13px;font-weight:700;cursor:pointer}
.rbt-profile-btn.secondary{background:#eef4f3;color:#07595c}
.rbt-profile-btn.danger{background:#fff0ef;color:#a33c36}
.rbt-profile-actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin-top:16px}
.rbt-profile-alert{padding:12px 15px;border-radius:11px;margin-bottom:14px;font-size:13px}
.rbt-profile-alert.success{background:#eaf7ef;color:#176b3a}
.rbt-profile-alert.error{background:#fff0ef;color:#a33c36}
.rbt-profile-progress{height:7px;background:#edf1f1;border-radius:10px;overflow:hidden;margin-top:10px}
.rbt-profile-progress span{display:block;height:100%;background:#c59b55;border-radius:10px}
.rbt-profile-address{border:1px solid #e7ecec;border-radius:13px;padding:15px;margin-top:12px}
.rbt-profile-address-head{display:flex;justify-content:space-between;gap:10px;align-items:center}
.rbt-profile-address p{font-size:12px;color:#64747a;line-height:1.8;margin:8px 0}
.rbt-profile-tag{font-size:10px;background:#edf5f2;color:#176b56;padding:4px 8px;border-radius:20px}
.rbt-profile-inline{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.rbt-profile-inline input{max-width:270px}
.rbt-profile-optional{font-size:10px;color:#879397;font-weight:400}
@media(max-width:650px){.rbt-profile{margin:18px auto 40px}.rbt-profile-card{padding:17px;border-radius:14px}.rbt-profile-grid{grid-template-columns:1fr}.rbt-profile-head{align-items:flex-start;flex-direction:column}}
</style>

<div class="rbt-profile" dir="rtl">
    <header class="rbt-profile-head">
        <div>
            <h1>پروفایل من</h1>
            <p class="rbt-profile-sub">مشخصات و نشانی‌هایتان را مدیریت کنید؛ تکمیل اطلاعات اختیاری است.</p>
        </div>
        <a class="rbt-profile-btn secondary" href="/account-orders" style="text-decoration:none">سفارش‌های من</a>
    </header>

    <?php if ($flashSuccess !== ''): ?><div class="rbt-profile-alert success"><?= $h($flashSuccess) ?></div><?php endif; ?>
    <?php if ($flashError !== ''): ?><div class="rbt-profile-alert error"><?= $h($flashError) ?></div><?php endif; ?>

    <section class="rbt-profile-card">
        <h2>میزان تکمیل مشخصات</h2>
        <p class="rbt-profile-help">تکمیل اطلاعات اجباری نیست؛ هر زمان بخواهید می‌توانید آن را کامل کنید.</p>
        <strong><?= $completionPercent ?>٪</strong>
        <div class="rbt-profile-progress"><span style="width:<?= $completionPercent ?>%"></span></div>
    </section>

    <form method="post" class="rbt-profile-card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_profile">
        <h2>اطلاعات شخصی</h2>
        <p class="rbt-profile-help">اطلاعات پایه حساب خود را وارد یا اصلاح کنید. نام و نام خانوادگی تنها فیلد ضروری این بخش است.</p>
        <div class="rbt-profile-grid">
            <div class="rbt-profile-field">
                <label for="full_name">نام و نام خانوادگی *</label>
                <input id="full_name" name="full_name" maxlength="100" required value="<?= $h($profile['full_name']) ?>">
            </div>
            <div class="rbt-profile-field">
                <label for="email">ایمیل <span class="rbt-profile-optional">اختیاری</span></label>
                <input id="email" name="email" type="email" maxlength="190" value="<?= $h($profile['email']) ?>" placeholder="name@example.com">
            </div>
            <div class="rbt-profile-field">
                <label>شماره موبایل فعلی</label>
                <input value="<?= $h($profile['mobile']) ?>" dir="ltr" disabled>
                <small class="rbt-profile-optional"><?= !empty($profile['mobile_verified_at']) ? 'شماره تأیید شده است' : 'وضعیت تأیید شماره در حساب ثبت نشده است' ?></small>
            </div>
            <div class="rbt-profile-field">
                <label for="birth_date">تاریخ تولد <span class="rbt-profile-optional">اختیاری</span></label>
                <input id="birth_date" name="birth_date" type="text" inputmode="numeric" maxlength="10" placeholder="۱۴۰۵/۰۹/۲۰" value="<?= !empty($profile['birth_date']) ? $h(to_jalali((string)$profile['birth_date'])) : '' ?>">
            </div>
            <div class="rbt-profile-field">
                <label for="national_code">کد ملی <span class="rbt-profile-optional">اختیاری</span></label>
                <input id="national_code" name="national_code" inputmode="numeric" maxlength="10" value="<?= $h($profile['national_code']) ?>" placeholder="۱۰ رقم">
            </div>
            <div class="rbt-profile-field">
                <label for="customer_type">نوع حساب</label>
                <select id="customer_type" name="customer_type">
                    <option value="real" <?= $profile['customer_type'] === 'real' ? 'selected' : '' ?>>حقیقی</option>
                    <option value="legal" <?= $profile['customer_type'] === 'legal' ? 'selected' : '' ?>>حقوقی</option>
                </select>
            </div>
        </div>
        <div class="rbt-profile-actions">
            <button class="rbt-profile-btn" type="submit">ذخیره مشخصات</button>
        </div>
    </form>

    <section class="rbt-profile-card">
        <h2>تغییر شماره موبایل</h2>
        <p class="rbt-profile-help">برای امنیت حساب، شماره جدید فقط پس از واردکردن کد پیامک‌شده تغییر می‌کند. کد از همان الگوی پیامکی فراموشی رمز ارسال می‌شود.</p>
        <form method="post" class="rbt-profile-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="request_mobile_code">
            <div class="rbt-profile-field">
                <label for="new_mobile">شماره موبایل جدید</label>
                <input id="new_mobile" name="new_mobile" inputmode="tel" dir="ltr" required pattern="09[0-9]{9}" placeholder="09xxxxxxxxx">
            </div>
            <div class="rbt-profile-field">
                <label for="mobile_change_current_password">رمز عبور فعلی</label>
                <input id="mobile_change_current_password" name="current_password" type="password" autocomplete="current-password" required>
            </div>
            <button class="rbt-profile-btn" type="submit">ارسال کد تأیید</button>
        </form>
        <form method="post" class="rbt-profile-inline" style="margin-top:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify_mobile_code">
            <div class="rbt-profile-field">
                <label for="verify_mobile">شماره‌ای که کد به آن ارسال شد</label>
                <input id="verify_mobile" name="new_mobile" inputmode="tel" dir="ltr" required pattern="09[0-9]{9}" placeholder="09xxxxxxxxx">
            </div>
            <div class="rbt-profile-field">
                <label for="verification_code">کد پیامک‌شده</label>
                <input id="verification_code" name="verification_code" inputmode="numeric" maxlength="6" required pattern="[0-9۰-۹]{6}" placeholder="کد ۶ رقمی">
            </div>
            <button class="rbt-profile-btn secondary" type="submit">تأیید و تغییر شماره</button>
        </form>
    </section>

    <form method="post" class="rbt-profile-card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">
        <h2>تغییر رمز عبور</h2>
        <p class="rbt-profile-help">برای تغییر رمز، ابتدا رمز فعلی را وارد کنید. رمز جدید باید دقیقاً ۴ رقم باشد.</p>
        <div class="rbt-profile-grid">
            <div class="rbt-profile-field">
                <label for="current_password">رمز عبور فعلی</label>
                <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
            </div>
            <div class="rbt-profile-field">
                <label for="new_password">رمز عبور جدید</label>
                <input id="new_password" name="new_password" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="new-password" required>
            </div>
            <div class="rbt-profile-field">
                <label for="confirm_password">تکرار رمز جدید</label>
                <input id="confirm_password" name="confirm_password" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="new-password" required>
            </div>
        </div>
        <div class="rbt-profile-actions"><button class="rbt-profile-btn" type="submit">تغییر رمز عبور</button></div>
    </form>

    <form method="post" class="rbt-profile-card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_business">
        <h2>اطلاعات فروشگاه و شرکت <span class="rbt-profile-optional">اختیاری</span></h2>
        <p class="rbt-profile-help">اگر فروشگاه یا شخصیت حقوقی دارید، اطلاعات آن را وارد کنید. خالی‌بودن این بخش هیچ محدودیتی برای خرید ایجاد نمی‌کند.</p>
        <div class="rbt-profile-grid">
            <div class="rbt-profile-field">
                <label for="company_name">نام فروشگاه / شرکت</label>
                <input id="company_name" name="company_name" maxlength="150" value="<?= $h($profile['company_name']) ?>">
            </div>
            <div class="rbt-profile-field">
                <label for="economic_code">کد اقتصادی</label>
                <input id="economic_code" name="economic_code" inputmode="numeric" maxlength="20" value="<?= $h($profile['economic_code']) ?>">
            </div>
            <div class="rbt-profile-field">
                <label for="legal_name">نام کامل حقوقی</label>
                <input id="legal_name" name="legal_name" maxlength="190" value="<?= $h($profile['legal_name']) ?>">
            </div>
            <div class="rbt-profile-field">
                <label for="national_id">شناسه ملی شرکت</label>
                <input id="national_id" name="national_id" inputmode="numeric" maxlength="20" value="<?= $h($profile['national_id']) ?>">
            </div>
            <div class="rbt-profile-field">
                <label for="registration_no">شماره ثبت</label>
                <input id="registration_no" name="registration_no" maxlength="40" value="<?= $h($profile['registration_no']) ?>">
            </div>
            <div class="rbt-profile-field">
                <label for="business_province">استان محل کسب‌وکار</label>
                <input id="business_province" name="business_province" value="<?= $h($profile['business_province']) ?>">
            </div>
            <div class="rbt-profile-field">
                <label for="business_city">شهر محل کسب‌وکار</label>
                <input id="business_city" name="business_city" value="<?= $h($profile['business_city']) ?>">
            </div>
            <div class="rbt-profile-field">
                <label for="business_postal_code">کد پستی محل کسب‌وکار</label>
                <input id="business_postal_code" name="business_postal_code" inputmode="numeric" maxlength="10" value="<?= $h($profile['business_postal_code']) ?>">
            </div>
            <div class="rbt-profile-field full">
                <label for="business_address">نشانی محل کسب‌وکار</label>
                <textarea id="business_address" name="business_address"><?= $h($profile['business_address']) ?></textarea>
            </div>
        </div>
        <div class="rbt-profile-actions"><button class="rbt-profile-btn" type="submit">ذخیره اطلاعات کسب‌وکار</button></div>
    </form>

    <section class="rbt-profile-card">
        <h2>دفترچه نشانی‌ها</h2>
        <p class="rbt-profile-help">می‌توانید چند نشانی ثبت کنید و هنگام ثبت سفارش، نشانی موردنظر را انتخاب کنید.</p>

        <?php foreach ($addresses as $address): ?>
            <details class="rbt-profile-address">
                <summary class="rbt-profile-address-head">
                    <strong><?= $h($address['label']) ?></strong>
                    <?php if ((int)$address['is_default'] === 1): ?><span class="rbt-profile-tag">نشانی پیش‌فرض</span><?php endif; ?>
                </summary>
                <p><?= $h($address['province']) ?>، <?= $h($address['city']) ?>، <?= $h($address['address']) ?><br>
                    کد پستی: <?= $h($address['postal_code'] ?? '—') ?>
                    <?php if (!empty($address['receiver_name'])): ?><br>گیرنده: <?= $h($address['receiver_name']) ?><?php endif; ?>
                    <?php if (!empty($address['receiver_mobile'])): ?> — <?= $h($address['receiver_mobile']) ?><?php endif; ?>
                </p>
                <form method="post" class="rbt-profile-grid">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_address">
                    <input type="hidden" name="address_id" value="<?= (int)$address['id'] ?>">
                    <?php foreach (['label'=>'عنوان نشانی','province'=>'استان','city'=>'شهر','postal_code'=>'کد پستی','plate_no'=>'پلاک','unit_no'=>'واحد','receiver_name'=>'نام گیرنده','receiver_mobile'=>'موبایل گیرنده'] as $field=>$label): ?>
                        <div class="rbt-profile-field">
                            <label><?= $h($label) ?></label>
                            <input name="<?= $h($field) ?>" value="<?= $h($address[$field] ?? '') ?>" <?= $field === 'postal_code' ? 'inputmode="numeric" maxlength="10"' : '' ?>>
                        </div>
                    <?php endforeach; ?>
                    <div class="rbt-profile-field full">
                        <label>نشانی کامل</label>
                        <textarea name="address" required><?= $h($address['address']) ?></textarea>
                    </div>
                    <div class="rbt-profile-field full">
                        <label><input type="checkbox" name="is_default" value="1" <?= (int)$address['is_default'] === 1 ? 'checked' : '' ?>> انتخاب به‌عنوان نشانی پیش‌فرض</label>
                    </div>
                    <div class="rbt-profile-actions">
                        <button class="rbt-profile-btn" type="submit">ذخیره تغییرات</button>
                    </div>
                </form>
                <div class="rbt-profile-actions">
                    <?php if ((int)$address['is_default'] !== 1): ?>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="default_address">
                            <input type="hidden" name="address_id" value="<?= (int)$address['id'] ?>">
                            <button class="rbt-profile-btn secondary" type="submit">پیش‌فرض کردن</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" onsubmit="return confirm('این نشانی حذف شود؟')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_address">
                        <input type="hidden" name="address_id" value="<?= (int)$address['id'] ?>">
                        <button class="rbt-profile-btn danger" type="submit">حذف نشانی</button>
                    </form>
                </div>
            </details>
        <?php endforeach; ?>

        <details class="rbt-profile-address">
            <summary><strong>＋ افزودن نشانی جدید</strong></summary>
            <form method="post" class="rbt-profile-grid" style="margin-top:15px">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_address">
                <div class="rbt-profile-field"><label>عنوان نشانی</label><input name="label" placeholder="مثلاً منزل یا محل کار"></div>
                <div class="rbt-profile-field"><label>استان *</label><input name="province" required></div>
                <div class="rbt-profile-field"><label>شهر *</label><input name="city" required></div>
                <div class="rbt-profile-field"><label>کد پستی</label><input name="postal_code" inputmode="numeric" maxlength="10"></div>
                <div class="rbt-profile-field"><label>پلاک</label><input name="plate_no"></div>
                <div class="rbt-profile-field"><label>واحد</label><input name="unit_no"></div>
                <div class="rbt-profile-field"><label>نام گیرنده</label><input name="receiver_name"></div>
                <div class="rbt-profile-field"><label>موبایل گیرنده</label><input name="receiver_mobile" inputmode="tel"></div>
                <div class="rbt-profile-field full"><label>نشانی کامل *</label><textarea name="address" required minlength="10"></textarea></div>
                <div class="rbt-profile-field full"><label><input type="checkbox" name="is_default" value="1"> نشانی پیش‌فرض باشد</label></div>
                <div class="rbt-profile-actions"><button class="rbt-profile-btn" type="submit">ثبت نشانی</button></div>
            </form>
        </details>
    </section>
</div>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
