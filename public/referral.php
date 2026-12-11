<?php
/* Capture a verified active marketer referral and continue to the wholesale catalog. */
$__bp = [__DIR__ . '/../sock-b2b/config/bootstrap.php', __DIR__ . '/../config/bootstrap.php'];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
$db = db();

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if (!preg_match('/^[A-Z0-9]{6,24}$/', $code)) {
    $_SESSION['flash_error'] = 'پیوند معرفی معتبر نیست.';
    header('Location: /');
    exit;
}
try {
    $stmt = db()->prepare("SELECT user_id, referral_code FROM marketer_profiles WHERE referral_code=? AND status='active' AND profile_type='marketer' LIMIT 1");
    $stmt->execute([$code]);
    $marketer = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$marketer) {
        $_SESSION['flash_error'] = 'کد معرفی پیدا نشد یا بازاریاب غیرفعال است.';
        header('Location: /');
        exit;
    }
    $activePlan = $db->query("SELECT id FROM commission_plans WHERE status='active' ORDER BY version_no DESC LIMIT 1")->fetchColumn();
    if ($activePlan === false) {
        $_SESSION['flash_error'] = 'طرح پورسانت فروش فعلاً فعال نیست؛ خرید با کد معرف پس از فعال‌سازی طرح امکان‌پذیر می‌شود.';
        header('Location: /');
        exit;
    }
    $buyerId = (int)($_SESSION['customer_id'] ?? 0);
    if ($buyerId > 0 && $buyerId === (int)$marketer['user_id']) {
        unset($_SESSION['sales_referral_marketer_id'], $_SESSION['sales_referral_code'], $_SESSION['sales_referral_at']);
        $_SESSION['flash_error'] = 'کد معرفی خودتان برای خرید قابل استفاده نیست.';
        header('Location: /');
        exit;
    }
    $_SESSION['sales_referral_marketer_id'] = (int)$marketer['user_id'];
    $_SESSION['sales_referral_code'] = (string)$marketer['referral_code'];
    $_SESSION['sales_referral_at'] = time();
    header('Location: /products?referral=1');
    exit;
} catch (Throwable $e) {
    error_log('[sales-referral] ' . $e->getMessage());
    $_SESSION['flash_error'] = 'ثبت کد معرفی موقتاً ممکن نیست.';
    header('Location: /');
    exit;
}
