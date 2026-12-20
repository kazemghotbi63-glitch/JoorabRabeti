<?php
/* ═══════════════════════════════════════════════════════════════════
 *  RABETI — ثبت‌نام مشتری
 *  ثبت‌نام با نام، فروشگاه، موبایل و رمز عبور؛ شناسه‌های مالیاتی در DB حفظ می‌شوند.
 * ═══════════════════════════════════════════════════════════════════ */

/* Auto-detect bootstrap (local + host) */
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

if (is_logged_in()) {
    header('Location: /');
    exit;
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

$error = '';

$fullName     = trim((string)($_POST['full_name']     ?? ''));
$companyName  = trim((string)($_POST['company_name']  ?? ''));
$customerType = 'individual';
$taxData = [
    'legal_name' => trim((string)($_POST['legal_name'] ?? '')),
    'registration_no' => trim((string)($_POST['registration_no'] ?? '')),
    'postal_code' => $toEnDigits(trim((string)($_POST['postal_code'] ?? ''))),
    'province' => trim((string)($_POST['province'] ?? '')),
    'city' => trim((string)($_POST['city'] ?? '')),
    'address' => trim((string)($_POST['address'] ?? '')),
];
$mobile       = trim((string)($_POST['mobile']        ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    /* تبدیل موبایل (فارسی → انگلیسی) */
    $mobile = $toEnDigits($mobile);

    $password  = (string)($_POST['password']  ?? '');
    $password2 = (string)($_POST['password2'] ?? '');

    if ($fullName === '') {
        $error = 'نام و نام خانوادگی را وارد کنید.';
    } elseif (!preg_match('/^09\d{9}$/', $mobile)) {
        $error = 'شماره موبایل صحیح نیست.';
    } elseif (!preg_match('/^\\d{4,}$/', $password)) {
        $error = 'رمز عبور باید حداقل ۴ رقم باشد.';
    } elseif ($password !== $password2) {
        $error = 'تکرار رمز عبور صحیح نیست.';
    } else {
        try {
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
                $error = $result['error'];
            } else {
                $pendingRef = strtoupper(trim((string)($_SESSION['pending_marketer_ref'] ?? '')));
                $pendingType = (string)($_SESSION['pending_marketer_type'] ?? '');
                if (in_array($pendingType, ['marketer', 'assistant'], true)) {
                    $target = '/marketer?type=' . rawurlencode($pendingType);
                    if ($pendingRef !== '' && preg_match('/^[A-Z0-9]{6,24}$/', $pendingRef)) {
                        $target .= '&ref=' . rawurlencode($pendingRef);
                    }
                    header('Location: ' . $target);
                } else {
                    header('Location: /?registered=1');
                }
                exit;
            }
        } catch (Throwable $e) {
            $error = 'ثبت‌نام انجام نشد. لطفاً دوباره تلاش کنید.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>ثبت‌نام | رابطی</title>

    <link rel="stylesheet" href="/assets/css/typography.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/typography.css') ?>">
    <link rel="stylesheet" href="/assets/css/design-tokens.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/design-tokens.css') ?>">
    <!-- core.css جایگزین app.css شد (تفکیک CSS — فقط قوانین سراسری لازم برای صفحه ثبت‌نام) -->
    <link rel="stylesheet" href="/assets/css/core.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/core.css') ?>">
    <link rel="stylesheet" href="/assets/css/register.css?v=<?= filemtime(__DIR__ . '/assets/css/register.css') ?>">

    
</head>

<body class="register-page">

    <div class="register-screen">
        <div class="register-card">

            <div class="register-brand">
                <div class="register-mark">ر</div>
                <h1>ایجاد حساب رابطی</h1>
                <p>
                    برای ادامه سفارش و استفاده از امکانات فروشگاه،
                    اطلاعات خود را وارد کنید.
                </p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="register-error">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="post" action="/register" novalidate>
                <?= csrf_field() ?>

                <div class="register-field">
                    <label>
                        نام و نام خانوادگی
                        <i>*</i>
                    </label>
                    <input
                        type="text"
                        name="full_name"
                        value="<?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="name"
                        required>
                </div>

                <div class="register-field">
                    <label>نام فروشگاه / واحد تجاری (اختیاری)</label>
                    <input type="text" name="company_name" value="<?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?>" autocomplete="organization">
                </div>

                <div class="register-field">
                    <label>
                        شماره موبایل
                        <i>*</i>
                    </label>
                    <input
                        type="tel"
                        name="mobile"
                        value="<?= htmlspecialchars($mobile, ENT_QUOTES, 'UTF-8') ?>"
                        dir="ltr"
                        inputmode="numeric"
                        autocomplete="tel"
                        placeholder="09121234567"
                        required>
                    <span class="register-hint">
                        این شماره برای ورود به حساب استفاده می‌شود.
                    </span>
                </div>

                <div class="register-field">
                    <label>کد پستی محل فعالیت (اختیاری)</label>
                    <input type="text" name="postal_code" value="<?= htmlspecialchars((string)($_POST['postal_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" inputmode="numeric" dir="ltr" maxlength="10">
                </div>
                <div class="register-field">
                    <label>استان</label>
                    <input type="text" name="province" value="<?= htmlspecialchars((string)($_POST['province'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="register-field">
                    <label>شهر</label>
                    <input type="text" name="city" value="<?= htmlspecialchars((string)($_POST['city'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="register-field">
                    <label>نشانی محل فعالیت</label>
                    <input type="text" name="address" value="<?= htmlspecialchars((string)($_POST['address'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="register-field">
                    <label>
                        رمز عبور
                        <i>*</i>
                    </label>
                    <input
                        type="password"
                        inputmode="numeric"
                        pattern="[0-9]{4,}" minlength="4"
                        
                        name="password"
                        dir="ltr"
                        autocomplete="new-password"
                        placeholder="حداقل ۴ رقم"
                        required>
                </div>

                <div class="register-field">
                    <label>
                        تکرار رمز عبور
                        <i>*</i>
                    </label>
                    <input
                        type="password"
                        inputmode="numeric"
                        pattern="[0-9]{4,}" minlength="4"
                        
                        name="password2"
                        dir="ltr"
                        autocomplete="new-password"
                        required>
                </div>

                <button type="submit" class="register-submit">
                    ایجاد حساب
                </button>
            </form>

            <div class="register-back">
                حساب دارید؟
                <a href="/">بازگشت به سایت</a>
            </div>

        </div>
    </div>

    <script>
        /* ⭐ تبدیل خودکار موبایل (فارسی → انگلیسی) */
        (function() {
            const input = document.querySelector('input[name="mobile"]');
            if (!input) return;

            const fa = '۰۱۲۳۴۵۶۷۸۹';
            const ar = '٠١٢٣٤٥٦٧٨٩';

            input.addEventListener('input', function() {
                let v = this.value;
                v = v.replace(/[۰-۹]/g, d => fa.indexOf(d));
                v = v.replace(/[٠-٩]/g, d => ar.indexOf(d));
                v = v.replace(/[^\d]/g, '');
                if (v.length > 11) v = v.slice(0, 11);
                this.value = v;
            });
        })();
    </script>

</body>

</html>