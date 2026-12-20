<?php
/* Auto-detect bootstrap (local + host) */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
// admin/login.php

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';

if (is_admin_logged_in()) {
    header('Location: /admin');
    exit;
}

$error  = '';
$mobile = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();


    $mobile   = trim($_POST['mobile'] ?? '');
    $password = $_POST['password'] ?? '';

    if (attempt_admin_login($mobile, $password)) {

        header('Location: /admin');
        exit;
    }

    $error =
        'شماره موبایل یا رمز عبور نادرست است.';
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        ورود مدیریت | رابطی
    </title>

    <link rel="stylesheet" href="/assets/css/typography.css?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/css/typography.css') ?>">
    <link rel="stylesheet" href="/assets/css/design-tokens.css?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/css/design-tokens.css') ?>">

    <link rel="stylesheet" href="/assets/css/core.min.css?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/css/core.min.css') ?>">

    

<link rel="stylesheet" href="/assets/css/admin-login.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin-login.css') ?>">
</head>

<body>

    <div class="admin-login-page">

        <div class="admin-login-card">

            <div class="admin-login-brand">

                <div class="admin-login-mark">
                    ر
                </div>

                <h1>
                    ورود مدیریت
                </h1>

                <p>
                    دسترسی امن به پنل مدیریت فروشگاه رابطی
                </p>

            </div>

            <?php if ($error): ?>

                <div class="admin-login-error">
                    <?= htmlspecialchars(
                        $error,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </div>

            <?php endif; ?>

            <form method="post">
                <?= csrf_field() ?>

                <div class="admin-login-field">

                    <label
                        class="admin-login-label"
                        for="adminMobile">
                        شماره موبایل
                    </label>

                    <input
                        id="adminMobile"
                        type="tel"
                        name="mobile"
                         dir="ltr"
                         inputmode="text"
                        autocomplete="tel"
                        placeholder="09121234567"
                        value="<?= htmlspecialchars(
                                    $mobile,
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                        required>

                </div>

                <div class="admin-login-field">

                    <label
                        class="admin-login-label"
                        for="adminPassword">
                        رمز عبور
                    </label>

                    <input
                        id="adminPassword"
                        type="password"
                        name="password"
                        dir="ltr"
                        autocomplete="current-password"
                        required>

                </div>

                <button
                    type="submit"
                    class="admin-login-submit">
                    ورود به پنل
                </button>

            </form>

            <div class="admin-login-footer">

                <a href="/">
                    بازگشت به سایت
                </a>

            </div>

        </div>

    </div>

</body>

</html>
