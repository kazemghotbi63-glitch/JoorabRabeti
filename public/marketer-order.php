<?php
/* Marketer-assisted order context. Buyer mobile must be verified by the existing checkout OTP before order creation. */
$__bp = [__DIR__ . '/../sock-b2b/config/bootstrap.php', __DIR__ . '/../config/bootstrap.php'];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
if (!is_customer_logged_in()) { header('Location: /'); exit; }

$db = db();
$marketerId = (int)$_SESSION['customer_id'];
$stmt = $db->prepare("
    SELECT mp.profile_type, mp.parent_marketer_id, mp.referral_code,
           parent.referral_code AS parent_referral_code, parent.status AS parent_status
    FROM marketer_profiles mp
    LEFT JOIN marketer_profiles parent ON parent.user_id=mp.parent_marketer_id
    WHERE mp.user_id=? AND mp.status='active' LIMIT 1
");
$stmt->execute([$marketerId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$profile) { http_response_code(403); exit('دسترسی فقط برای همکار فعال مجاز است.'); }
$isAssistant = $profile['profile_type'] === 'assistant';
$salesMarketerId = $isAssistant ? (int)$profile['parent_marketer_id'] : $marketerId;
$referralCode = $isAssistant ? (string)($profile['parent_referral_code'] ?? '') : (string)$profile['referral_code'];
if ($salesMarketerId < 1 || $referralCode === '' || ($isAssistant && $profile['parent_status'] !== 'active')) {
    http_response_code(403);
    exit('بازاریاب اصلی این دستیار فعال نیست.');
}

$activeCommissionPlan = $db->query("SELECT id FROM commission_plans WHERE status='active' ORDER BY version_no DESC LIMIT 1")->fetchColumn();
$hasActiveCommissionPlan = $activeCommissionPlan !== false;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $buyerName = trim((string)($_POST['buyer_name'] ?? ''));
    $mobile = strtr(trim((string)($_POST['buyer_mobile'] ?? '')), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
    $mobile = preg_replace('/[\s\-]/', '', $mobile) ?? $mobile;
    $province = trim((string)($_POST['province'] ?? ''));
    $city = trim((string)($_POST['city'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $postal = preg_replace('/\D/', '', strtr((string)($_POST['postal_code'] ?? ''), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9'])) ?? '';
    if ($buyerName === '' || mb_strlen($buyerName) > 150 || !preg_match('/^09\d{9}$/', $mobile) || $mobile === (string)($_SESSION['customer_mobile'] ?? '') || $province === '' || $city === '' || mb_strlen($address) < 10 || ($postal !== '' && strlen($postal) !== 10)) {
        $error = 'اطلاعات مشتری را کامل و معتبر وارد کنید. شماره موبایل باید متعلق به مشتری باشد، نه حساب خودتان.';
    } else {
        $cartCheck = $db->prepare("SELECT COUNT(*) FROM carts c JOIN cart_items ci ON ci.cart_id=c.id WHERE c.user_id=? AND c.status='active'");
        $cartCheck->execute([$marketerId]);
        if ((int)$cartCheck->fetchColumn() > 0) {
            $error = 'سبد فعلی حساب شما خالی نیست. ابتدا اقلام قبلی را بررسی و خالی کنید تا با سفارش مشتری مخلوط نشوند.';
        } else {
            $_SESSION['marketer_order_context'] = [
                'marketer_id' => $salesMarketerId,
                'entered_by_marketer_id' => $marketerId,
                'buyer_mobile' => $mobile,
                'buyer_name' => $buyerName,
                'started_at' => time(),
            ];
            unset($_SESSION['marketer_order_customer_id'], $_SESSION['marketer_order_mobile'], $_SESSION['checkout_verified_mobile'], $_SESSION['checkout_verified_at']);
            $_SESSION['guest_checkout_address'] = [
                'label' => 'سفارش ثبت‌شده توسط بازاریاب',
                'province' => $province,
                'city' => $city,
                'address' => $address,
                'postal_code' => $postal,
                'plate_no' => trim((string)($_POST['plate_no'] ?? '')),
                'unit_no' => trim((string)($_POST['unit_no'] ?? '')),
                'receiver_name' => $buyerName,
                'receiver_mobile' => $mobile,
                'is_default' => false,
            ];
            $_SESSION['checkout_address_id'] = 0;
            unset($_SESSION['checkout_shipping']);
            header('Location: /quick-order');
            exit;
        }
    }
}
$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pageTitle = 'ثبت سفارش برای مشتری';
$activeMenu = '';
ob_start();
?>
<main class="container" style="max-width:760px;margin:28px auto;padding:0 16px;direction:rtl">
 <header style="margin-bottom:18px"><p style="color:#9a7842;font-weight:800">پنل <?= $isAssistant ? 'دستیار بازاریاب' : 'بازاریاب' ?> رابطی</p><h1>ثبت سفارش برای مشتری</h1><p>شما کالاها و نشانی را وارد می‌کنید؛ شماره موبایل مشتری باید با رمز یک‌بارمصرف پیامکی تأیید شود. سفارش و فاکتور به نام خود مشتری صادر می‌شود و مالک فروش به بازاریاب اصلی منتسب خواهد شد.</p></header>
 <?php if (!$hasActiveCommissionPlan): ?><div role="status" style="padding:12px;background:#fff8e8;color:#76551f;border-radius:12px;margin-bottom:14px">در حال حاضر طرح پورسانت فعالی وجود ندارد؛ سفارش ثبت می‌شود و انتساب فروش حفظ خواهد شد، اما تا زمان تصویب و فعال‌سازی طرح، کمیسیونی محاسبه یا تسویه نمی‌شود.</div><?php endif; ?>
 <?php if($error!==''): ?><div role="alert" style="padding:12px;background:#fff0ed;color:#963c31;border-radius:12px;margin-bottom:14px"><?= $h($error) ?></div><?php endif; ?>
 <form method="post" style="padding:20px;background:#fff;border:1px solid #e8dfd1;border-radius:16px;display:grid;gap:12px">
  <?= csrf_field() ?>
  <label>نام مشتری<input name="buyer_name" required maxlength="150" autocomplete="name" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
  <label>موبایل مشتری<input name="buyer_mobile" required inputmode="tel" autocomplete="tel" placeholder="09xxxxxxxxx" maxlength="11" dir="ltr" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
  <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px">
   <label>استان<input name="province" required maxlength="80" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
   <label>شهر<input name="city" required maxlength="80" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
  </div>
  <label>نشانی کامل<input name="address" required minlength="10" maxlength="500" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
  <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px">
   <label>کد پستی<input name="postal_code" inputmode="numeric" maxlength="10" dir="ltr" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
   <label>پلاک<input name="plate_no" maxlength="20" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
   <label>واحد<input name="unit_no" maxlength="20" style="display:block;width:100%;padding:12px;border:1px solid #d8d0c4;border-radius:10px;margin-top:6px"></label>
  </div>
  <p style="font-size:12px;color:#786d5d;margin:0">پس از ثبت این اطلاعات، کالاها را در صفحه سفارش سریع انتخاب کنید. در مرحله نهایی، کد تأیید برای موبایل مشتری ارسال می‌شود؛ بدون تأیید مشتری سفارشی ثبت نخواهد شد.</p>
  <button type="submit" style="padding:13px 20px;border:0;border-radius:11px;background:#9a7842;color:#fff;font:inherit;font-weight:800">ادامه و انتخاب کالاها</button>
 </form>
</main>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
