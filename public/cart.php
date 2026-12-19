<?php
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
require_once ROOT_PATH . '/app/services/PricingService.php';
require_once ROOT_PATH . '/app/services/AddressService.php';
require_once ROOT_PATH . '/app/services/ShippingService.php';
require_once ROOT_PATH . '/app/services/OrderService.php';
require_once ROOT_PATH . '/app/services/OrderExpiryService.php';
require_once ROOT_PATH . '/app/services/InvoiceSnapshotService.php';
require_once ROOT_PATH . '/app/services/SalesCommissionService.php';

if (is_admin_logged_in() && !is_customer_logged_in()) {
    header('Location: /admin');
    exit;
}
$isCustomer = is_customer_logged_in();

/* ═══════════════════════════════════════════════════════════
 * Helper ها (بدون تغییر)
 * ═══════════════════════════════════════════════════════════ */
$h = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$moneyFa = static function ($amount, int $decimals = 0): string {
    $formatted = number_format((float)$amount, $decimals, '.', ',');
    return strtr($formatted, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬', '.' => '٫']) . ' تومان';
};
$numFa = static function ($value, int $decimals = 0): string {
    $formatted = number_format((float)$value, $decimals, '.', ',');
    return strtr($formatted, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬', '.' => '٫']);
};

function validateCartQty(int $qty, int $moq, int $stock, string $unit = 'جفت'): array
{
    $fa = static fn($v) => strtr((string)$v, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
    if ($qty < $moq) return ['ok' => false, 'error' => 'حداقل سفارش این محصول ' . $fa($moq) . ' ' . $unit . ' است.'];
    if ($qty > $stock) return ['ok' => false, 'error' => 'موجودی این محصول فقط ' . $fa($stock) . ' ' . $unit . ' است.'];
    return ['ok' => true, 'error' => null];
}

/* ─── استان‌ها (بدون تغییر) ─── */
if (!function_exists('iran_provinces')) {
    function iran_provinces(): array
    {
        return [
            'آذربایجان شرقی'      => ['تبریز', 'مراغه', 'مرند', 'اهر', 'بناب', 'میانه', 'سراب', 'آذرشهر', 'اسکو', 'شبستر', 'عجب‌شیر', 'هریس', 'جلفا', 'ملکان', 'بستان‌آباد'],
            'آذربایجان غربی'      => ['ارومیه', 'خوی', 'میاندوآب', 'بوکان', 'مهاباد', 'سلماس', 'نقده', 'پیرانشهر', 'سردشت', 'شاهین‌دژ', 'تکاب', 'ماکو', 'چالدران', 'اشنویه'],
            'اردبیل'              => ['اردبیل', 'پارس‌آباد', 'مشکین‌شهر', 'خلخال', 'گرمی', 'بیله‌سوار', 'نمین', 'نیر', 'کوثر', 'سرعین'],
            'اصفهان'              => ['اصفهان', 'کاشان', 'نجف‌آباد', 'خمینی‌شهر', 'شهرضا', 'زرین‌شهر', 'فولادشهر', 'نطنز', 'آران و بیدگل', 'گلپایگان', 'خوانسار', 'سمیرم', 'فریدن', 'چادگان', 'دهاقان', 'برخوار', 'شاهین‌شهر'],
            'البرز'               => ['کرج', 'فردیس', 'هشتگرد', 'نظرآباد', 'اشتهارد', 'طالقان', 'محمدشهر', 'ماهدشت', 'گرمدره', 'کمال‌شهر'],
            'ایلام'               => ['ایلام', 'دهلران', 'آبدانان', 'ایوان', 'دره‌شهر', 'مهران', 'ملکشاهی', 'چرداول', 'بدره'],
            'بوشهر'               => ['بوشهر', 'برازجان', 'گناوه', 'کنگان', 'دیلم', 'دیر', 'جم', 'خورموج', 'اهرم', 'عسلویه'],
            'تهران'               => ['تهران', 'شهریار', 'اسلامشهر', 'رباط‌کریم', 'ورامین', 'پاکدشت', 'قرچک', 'پردیس', 'دماوند', 'فیروزکوه', 'ملارد', 'قدس', 'بهارستان', 'پیشوا', 'چهاردانگه', 'لواسان', 'شمشک'],
            'چهارمحال و بختیاری'  => ['شهرکرد', 'بروجن', 'فارسان', 'لردگان', 'سامان', 'اردل', 'کیار', 'بن', 'خانمیرزا'],
            'خراسان جنوبی'        => ['بیرجند', 'قائن', 'فردوس', 'نهبندان', 'طبس', 'بشرویه', 'سربیشه', 'درمیان', 'خوسف', 'زیرکوه'],
            'خراسان رضوی'         => ['مشهد', 'نیشابور', 'سبزوار', 'تربت حیدریه', 'قوچان', 'کاشمر', 'تربت جام', 'گناباد', 'چناران', 'خواف', 'درگز', 'طرقبه', 'شاندیز', 'فریمان', 'بردسکن', 'جغتای', 'خلیل‌آباد', 'رشتخوار', 'کلات', 'مه‌ولات', 'باخرز', 'تایباد', 'بجستان', 'جوبین'],
            'خراسان شمالی'        => ['بجنورد', 'شیروان', 'اسفراین', 'آشخانه', 'گرمه', 'جاجرم', 'فاروج', 'راز', 'صفی‌آباد', 'مانه و سملقان'],
            'خوزستان'             => ['اهواز', 'آبادان', 'خرمشهر', 'دزفول', 'اندیمشک', 'بهبهان', 'ماهشهر', 'شوشتر', 'شوش', 'ایذه', 'باغ‌ملک', 'امیدیه', 'رامهرمز', 'مسجد سلیمان', 'هندیجان', 'بندر ماهشهر', 'حمیدیه', 'سوسنگرد', 'لالی', 'هفتکل', 'رامشیر', 'آغاجاری', 'کارون'],
            'زنجان'               => ['زنجان', 'ابهر', 'خرمدره', 'قیدار', 'هیدج', 'صائین‌قلعه', 'ماه‌نشان', 'طارم', 'ایجرود', 'سلطانیه'],
            'سمنان'               => ['سمنان', 'شاهرود', 'گرمسار', 'دامغان', 'مهدی‌شهر', 'آرادان', 'میامی', 'بسطام', 'مجن'],
            'سیستان و بلوچستان'   => ['زاهدان', 'چابهار', 'زابل', 'ایرانشهر', 'سراوان', 'خاش', 'کنارک', 'نیک‌شهر', 'میرجاوه', 'راسک', 'سرباز', 'قصرقند', 'زهک', 'هیرمند', 'نیمروز', 'هامون'],
            'فارس'                => ['شیراز', 'مرودشت', 'کازرون', 'جهرم', 'فسا', 'داراب', 'لار', 'آباده', 'صدرا', 'نی‌ریز', 'اقلید', 'استهبان', 'سپیدان', 'فراشبند', 'قیر و کارزین', 'لامرد', 'مهر', 'خرامه', 'سروستان', 'زرین‌دشت', 'بوانات', 'ارسنجان', 'پاسارگاد', 'رستم'],
            'قزوین'               => ['قزوین', 'تاکستان', 'آبیک', 'بوئین‌زهرا', 'الوند', 'محمدیه', 'اقبالیه', 'آوج', 'شال', 'ضیاءآباد'],
            'قم'                  => ['قم', 'سلفچگان', 'پردیسان', 'کهک', 'جعفریه', 'دستجرد'],
            'کردستان'             => ['سنندج', 'سقز', 'مریوان', 'بانه', 'قروه', 'بیجار', 'دیواندره', 'کامیاران', 'دهگلان', 'سروآباد'],
            'کرمان'               => ['کرمان', 'رفسنجان', 'سیرجان', 'بم', 'جیرفت', 'زرند', 'کهنوج', 'بردسیر', 'بافت', 'شهربابک', 'راور', 'انار', 'ریگان', 'منوجان', 'فهرج', 'قلعه‌گنج', 'نرماشیر'],
            'کرمانشاه'            => ['کرمانشاه', 'اسلام‌آباد غرب', 'هرسین', 'سنقر', 'پاوه', 'صحنه', 'قصر شیرین', 'جوانرود', 'سرپل ذهاب', 'کنگاور', 'گیلانغرب', 'روانسر', 'ثلاث باباجانی', 'دالاهو'],
            'کهگیلویه و بویراحمد' => ['یاسوج', 'دوگنبدان', 'دهدشت', 'سی‌سخت', 'لیکک', 'چرام', 'باشت', 'مارگون', 'بویراحمد'],
            'گلستان'              => ['گرگان', 'گنبد کاووس', 'علی‌آباد', 'بندر ترکمن', 'آزادشهر', 'کردکوی', 'بندر گز', 'آق‌قلا', 'رامیان', 'مینودشت', 'کلاله', 'مراوه‌تپه', 'گمیشان'],
            'گیلان'               => ['رشت', 'بندر انزلی', 'لاهیجان', 'آستارا', 'آستانه اشرفیه', 'تالش', 'رودسر', 'رودبار', 'صومعه‌سرا', 'فومن', 'شفت', 'ماسال', 'سیاهکل', 'املش', 'خمام', 'لنگرود', 'منجیل', 'رستم‌آباد'],
            'لرستان'              => ['خرم‌آباد', 'بروجرد', 'دورود', 'الیگودرز', 'کوهدشت', 'نورآباد', 'پل‌دختر', 'ازنا', 'الشتر', 'سلسله', 'چگنی', 'رومشکان'],
            'مازندران'            => ['ساری', 'بابل', 'آمل', 'قائم‌شهر', 'بهشهر', 'چالوس', 'نوشهر', 'رامسر', 'تنکابن', 'بابلسر', 'فریدون‌کنار', 'محمودآباد', 'نکا', 'سوادکوه', 'جویبار', 'عباس‌آباد', 'کلاردشت', 'شیرگاه', 'بلده', 'پل سفید', 'گلوگاه'],
            'مرکزی'               => ['اراک', 'ساوه', 'خمین', 'محلات', 'دلیجان', 'شازند', 'تفرش', 'آشتیان', 'زرندیه', 'فراهان', 'کمیجان', 'خنداب'],
            'هرمزگان'             => ['بندرعباس', 'قشم', 'میناب', 'بندر لنگه', 'کیش', 'بندر خمیر', 'رودان', 'بستک', 'پارسیان', 'حاجی‌آباد', 'ابوموسی', 'سیریک', 'بشاگرد'],
            'همدان'               => ['همدان', 'ملایر', 'نهاوند', 'تویسرکان', 'اسدآباد', 'بهار', 'کبودرآهنگ', 'رزن', 'لالجین', 'فامنین'],
            'یزد'                 => ['یزد', 'میبد', 'اردکان', 'بافق', 'مهریز', 'ابرکوه', 'تفت', 'خاتم', 'اشکذر', 'بهاباد', 'مروست'],
        ];
    }
}

$userId = (int)($_SESSION['customer_id'] ?? 0);
$db = db();
$isGuestAccount = false;
if ($isCustomer && $userId > 0) {
    // Older local databases may not yet include migration 076. A regular
    // customer account remains a normal account when the optional flag is absent.
    try {
        $guestAccountStmt = $db->prepare("SELECT is_guest FROM users WHERE id=? AND role='customer' LIMIT 1");
        $guestAccountStmt->execute([$userId]);
        $isGuestAccount = (bool)$guestAccountStmt->fetchColumn();
    } catch (PDOException $e) {
        $driverCode = (string)($e->errorInfo[1] ?? '');
        if ($driverCode !== '1054') {
            throw $e;
        }
        $isGuestAccount = false;
    }
}
$isGuestCheckout = !$isCustomer || $isGuestAccount;
$marketerOrderMode = false;
$marketerOrderCustomerId = 0;
$marketerOrderSalesId = 0;
$marketerOrderContext = $_SESSION['marketer_order_context'] ?? null;
if (is_array($marketerOrderContext)) {
    $contextMarketerId = (int)($marketerOrderContext['marketer_id'] ?? 0);
    $contextEnteredById = (int)($marketerOrderContext['entered_by_marketer_id'] ?? $userId);
    $contextStartedAt = (int)($marketerOrderContext['started_at'] ?? 0);
    $contextMobile = (string)($marketerOrderContext['buyer_mobile'] ?? '');
    $operatorStmt = $db->prepare("SELECT profile_type,parent_marketer_id,status FROM marketer_profiles WHERE user_id=? LIMIT 1");
    $operatorStmt->execute([$userId]);
    $operatorProfile = $operatorStmt->fetch(PDO::FETCH_ASSOC);
    $validOperator = $operatorProfile && $operatorProfile['status'] === 'active'
        && $contextEnteredById === $userId
        && (
            ($operatorProfile['profile_type'] === 'marketer' && $contextMarketerId === $userId)
            || ($operatorProfile['profile_type'] === 'assistant' && (int)$operatorProfile['parent_marketer_id'] === $contextMarketerId)
        );
    $ownerStmt = $db->prepare("SELECT 1 FROM marketer_profiles WHERE user_id=? AND status='active' AND profile_type='marketer' LIMIT 1");
    $ownerStmt->execute([$contextMarketerId]);
    if ($validOperator && $contextMarketerId > 0 && $contextStartedAt >= time() - 3600 && $ownerStmt->fetchColumn()) {
        $marketerOrderMode = true;
        $marketerOrderSalesId = $contextMarketerId;
        $isGuestCheckout = true; // use the buyer's one-time delivery snapshot, not the operator's address book
        $marketerOrderCustomerId = (int)($_SESSION['marketer_order_customer_id'] ?? 0);
        if ($marketerOrderCustomerId > 0) {
            $buyerStmt = $db->prepare("SELECT id,mobile,customer_group,role,is_active FROM users WHERE id=? LIMIT 1");
            $buyerStmt->execute([$marketerOrderCustomerId]);
            $buyer = $buyerStmt->fetch(PDO::FETCH_ASSOC);
            if (!$buyer || $buyer['role'] !== 'customer' || (int)$buyer['is_active'] !== 1 || !hash_equals((string)$buyer['mobile'], (string)($_SESSION['marketer_order_mobile'] ?? '')) || !hash_equals($contextMobile, (string)$buyer['mobile'])) {
                $marketerOrderCustomerId = 0;
            }
        }
    } else {
        unset($_SESSION['marketer_order_context'], $_SESSION['marketer_order_customer_id'], $_SESSION['marketer_order_mobile']);
    }
}

/* احراز موبایل فقط برای نشست مهمانِ تأییدنشده یا سفارش ثبت‌شده توسط بازاریاب لازم است.
 * مشتری‌ای که از قبل وارد حساب خود است، نباید در هر خرید دوباره پیامک بگیرد. */
$checkoutVerifiedMobile = trim((string)($_SESSION['checkout_verified_mobile'] ?? ''));
$checkoutVerifiedAt = (int)($_SESSION['checkout_verified_at'] ?? 0);
$checkoutOtpVerified = $checkoutVerifiedMobile !== ''
    && $checkoutVerifiedAt >= time() - 900;
$requiresCheckoutOtp = !$isCustomer || $marketerOrderMode || $checkoutOtpVerified;

OrderExpiryService::expireDue($db);
$userGroup = current_user_group();
if ($marketerOrderMode) {
    $buyerGroupUserId = $marketerOrderCustomerId;
    if ($buyerGroupUserId < 1) {
        // Preview the known buyer tier by mobile; final ownership is still blocked until OTP succeeds.
        $previewBuyer = $db->prepare("SELECT id FROM users WHERE mobile=? AND role='customer' AND is_active=1 LIMIT 1");
        $previewBuyer->execute([(string)($marketerOrderContext['buyer_mobile'] ?? '')]);
        $buyerGroupUserId = (int)($previewBuyer->fetchColumn() ?: 0);
    }
    if ($buyerGroupUserId > 0) {
        $groupStmt = $db->prepare("SELECT customer_group FROM users WHERE id=? LIMIT 1");
        $groupStmt->execute([$buyerGroupUserId]);
        $buyerGroup = $groupStmt->fetchColumn();
        if ($buyerGroup === false || $buyerGroup === null || $buyerGroup === '') {
            $groupStmt = $db->prepare("SELECT c.customer_group FROM company_users cu JOIN companies c ON c.id=cu.company_id WHERE cu.user_id=? ORDER BY c.id DESC LIMIT 1");
            $groupStmt->execute([$buyerGroupUserId]);
            $buyerGroup = $groupStmt->fetchColumn();
        }
        $userGroup = is_string($buyerGroup) && $buyerGroup !== '' ? $buyerGroup : 'regular';
    } else {
        $userGroup = 'regular';
    }
}
$provincesList = iran_provinces();
$addressDigits = static function ($value): string {
    return strtr(trim(is_scalar($value) ? (string)$value : ''), array_combine(
        preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY),
        str_split('01234567890123456789')
    ));
};
$validateDeliveryAddress = static function (array $a) use ($provincesList, $addressDigits): string {
    $province = trim((string)($a['province'] ?? ''));
    $city = trim((string)($a['city'] ?? ''));
    if (mb_strlen(trim((string)(($a['receiver_name'] ?? '') ?: ($a['label'] ?? '')))) < 3) return 'نام گیرنده یا فروشگاه را کامل وارد کنید.';
    if (!preg_match('/^09[0-9]{9}$/D', $addressDigits($a['receiver_mobile'] ?? ''))) return 'شماره موبایل گیرنده معتبر نیست.';
    if (!isset($provincesList[$province])) return 'استان معتبر نیست.';
    if (!in_array($city, $provincesList[$province], true)) return 'شهر با استان همخوانی ندارد.';
    if (mb_strlen(trim((string)($a['address'] ?? ''))) < 10) return 'نشانی کامل را وارد کنید.';
    if (!preg_match('/^[0-9]{10}$/D', $addressDigits($a['postal_code'] ?? ''))) return 'کد پستی باید ۱۰ رقم باشد.';
    return '';
};

/* حالت ویرایش سفارش: همان order_id و invoice_id حفظ می‌شوند. */
$editOrderId = (int)($_GET['edit_order'] ?? $_POST['edit_order_id'] ?? 0);
$editOrder = null;
if ($editOrderId > 0) {
    $editStmt = $db->prepare("
        SELECT o.*, i.id AS invoice_id, i.invoice_number, i.total AS invoice_total,
               i.paid_total, i.status AS invoice_status,
               os.fee AS shipment_fee_estimate, os.calc_mode AS shipment_calc_mode
        FROM orders o
        LEFT JOIN invoices i ON i.order_id = o.id
        LEFT JOIN order_shipments os ON os.order_id = o.id
        WHERE o.id = ? AND o.user_id = ?
        ORDER BY i.id DESC LIMIT 1
    ");
    $editStmt->execute([$editOrderId, $userId]);
    $editOrder = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $allowedEditStatus = $editOrder && in_array((string)$editOrder['status'], ['awaiting_payment', 'pending_review', ''], true);
    $hasPaymentActivity = false;
    if ($editOrder) {
        $payCheck = $db->prepare("
            SELECT COUNT(*) FROM payment_submissions ps
            JOIN invoices i ON i.id = ps.invoice_id
            WHERE i.order_id = ? AND ps.status IN ('pending','verified')
        ");
        $payCheck->execute([$editOrderId]);
        $hasPaymentActivity = (int)$payCheck->fetchColumn() > 0;
    }
    if ($editOrder && (string)$editOrder['status'] === 'expired') {
        header('Location: /cart?expired_order=1');
        exit;
    }
    if (
        !$editOrder || !$allowedEditStatus || (int)($editOrder['paid_total'] ?? 0) > 0
        || $hasPaymentActivity || !in_array((string)($editOrder['invoice_status'] ?? 'unpaid'), ['unpaid', ''], true)
    ) {
        $_SESSION['flash_error'] = 'این سفارش دیگر در وضعیت قابل ویرایش نیست.';
        header('Location: /account-orders');
        exit;
    }
}


/* ═══════════════════════════════════════════════════════════
 * POST Handlers
 * ═══════════════════════════════════════════════════════════ */
$error = '';
$do = $_POST['do'] ?? '';
$addressPendingKey = 'checkout_address_pending_' . $editOrderId;


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    /* ─── حذف انتخابی یا خالی‌کردن کامل سبد / اقلام سفارش ─── */
    if ($do === 'remove_selected' || $do === 'clear_cart') {
        $clearAll = ($do === 'clear_cart');
        $selectedRaw = $_POST['selected_item_ids'] ?? [];
        if (!is_array($selectedRaw)) $selectedRaw = [];

        $selectedIds = array_values(array_unique(array_filter(
            array_map(static function ($value): int {
                if (!is_scalar($value)) return 0;
                $value = trim((string)$value);
                return preg_match('/^\d+$/', $value) ? (int)$value : 0;
            }, $selectedRaw),
            static fn($id) => $id > 0
        )));

        $redirectUrl = $editOrderId > 0 ? '/cart?edit_order=' . $editOrderId : '/cart';
        if (!$clearAll && !$selectedIds) {
            $_SESSION['cart_bulk_error'] = 'ابتدا حداقل یک محصول را برای حذف انتخاب کنید.';
            header('Location: ' . $redirectUrl);
            exit;
        }

        try {
            if ($editOrderId > 0) {
                /* ویرایش سفارش ثبت‌شده: اقلام لغو می‌شوند و رزرو انبار آزاد می‌گردد؛
                   خود سفارش و فاکتور قبلی حذف نمی‌شوند. */
                if ($userId < 1) throw new RuntimeException('برای ویرایش این سفارش، ورود به حساب لازم است.');

                $db->beginTransaction();
                $lockOrder = $db->prepare("SELECT id, status FROM orders WHERE id=? AND user_id=? FOR UPDATE");
                $lockOrder->execute([$editOrderId, $userId]);
                $lockedOrder = $lockOrder->fetch(PDO::FETCH_ASSOC);
                if (!$lockedOrder || !in_array((string)$lockedOrder['status'], ['awaiting_payment', 'pending_review', ''], true)) {
                    throw new RuntimeException('سفارش دیگر قابل ویرایش نیست.');
                }

                $paymentActivity = $db->prepare("SELECT COUNT(*) FROM payment_submissions ps JOIN invoices i ON i.id=ps.invoice_id WHERE i.order_id=? AND ps.status IN ('pending','verified')");
                $paymentActivity->execute([$editOrderId]);
                if ((int)$paymentActivity->fetchColumn() > 0) {
                    throw new RuntimeException('برای این سفارش رسید پرداخت ثبت شده و تا تعیین تکلیف مالی قابل ویرایش نیست.');
                }

                $itemsSql = "SELECT oi.id, oi.product_id, oi.qty, oi.qty_reserved
                    FROM order_items oi
                    WHERE oi.order_id=? AND oi.qty_cancelled=0";
                $itemsParams = [$editOrderId];
                if (!$clearAll) {
                    $itemsSql .= ' AND oi.id IN (' . implode(',', array_fill(0, count($selectedIds), '?')) . ')';
                    $itemsParams = array_merge($itemsParams, $selectedIds);
                }
                $itemsSql .= ' ORDER BY oi.id ASC FOR UPDATE';
                $itemsStmt = $db->prepare($itemsSql);
                $itemsStmt->execute($itemsParams);
                $orderItemsToRemove = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

                if (!$clearAll && count($orderItemsToRemove) !== count($selectedIds)) {
                    throw new RuntimeException('برخی از اقلام انتخاب‌شده در این سفارش وجود ندارند یا قبلاً حذف شده‌اند. صفحه را تازه‌سازی کنید.');
                }

                $releaseStmt = $db->prepare("UPDATE inventory SET reserved=GREATEST(0,COALESCE(reserved,0)-?) WHERE product_id=?");
                $movementStmt = $db->prepare("INSERT INTO stock_movements (product_id,movement_type,quantity,reference_type,reference_id,order_id,order_item_id,reason,created_by,ip) VALUES (?,'unreserve',?,'order',?,?,?,'آزادسازی رزرو در حذف گروهی اقلام سفارش',?,?)");
                $cancelStmt = $db->prepare("UPDATE order_items SET qty_cancelled=qty, qty_reserved=0 WHERE id=? AND order_id=? AND qty_cancelled=0");

                foreach ($orderItemsToRemove as $orderItem) {
                    $reservedQty = max(0, (int)$orderItem['qty_reserved']);
                    if ($reservedQty > 0) {
                        $releaseStmt->execute([$reservedQty, (int)$orderItem['product_id']]);
                        $movementStmt->execute([
                            (int)$orderItem['product_id'],
                            $reservedQty,
                            $editOrderId,
                            $editOrderId,
                            (int)$orderItem['id'],
                            $userId,
                            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
                        ]);
                    }
                    $cancelStmt->execute([(int)$orderItem['id'], $editOrderId]);
                }
                $db->commit();
            } elseif ($userId > 0) {
                /* سبد مشتری واردشده: فقط آیتم‌های سبد فعال همین کاربر حذف می‌شوند. */
                $db->beginTransaction();
                $findSql = "SELECT ci.id
                    FROM cart_items ci
                    INNER JOIN carts c ON c.id=ci.cart_id
                    WHERE c.user_id=? AND c.status='active'";
                $findParams = [$userId];
                if (!$clearAll) {
                    $findSql .= ' AND ci.id IN (' . implode(',', array_fill(0, count($selectedIds), '?')) . ')';
                    $findParams = array_merge($findParams, $selectedIds);
                }
                $findSql .= ' FOR UPDATE';
                $findStmt = $db->prepare($findSql);
                $findStmt->execute($findParams);
                $foundCartItems = $findStmt->fetchAll(PDO::FETCH_COLUMN);

                if (!$clearAll && count($foundCartItems) !== count($selectedIds)) {
                    throw new RuntimeException('برخی از اقلام انتخاب‌شده در سبد فعال شما وجود ندارند. صفحه را تازه‌سازی کنید.');
                }

                if ($foundCartItems) {
                    $deleteSql = "DELETE ci FROM cart_items ci
                        INNER JOIN carts c ON c.id=ci.cart_id
                        WHERE c.user_id=? AND c.status='active'";
                    $deleteParams = [$userId];
                    if (!$clearAll) {
                        $deleteSql .= ' AND ci.id IN (' . implode(',', array_fill(0, count($selectedIds), '?')) . ')';
                        $deleteParams = array_merge($deleteParams, $selectedIds);
                    }
                    $db->prepare($deleteSql)->execute($deleteParams);
                }
                $db->commit();
            } else {
                /* سبد مهمان: شناسه محصول، کلید آرایه نشست است. */
                $guestCart = $_SESSION['guest_cart'] ?? [];
                if (!is_array($guestCart)) $guestCart = [];

                if ($clearAll) {
                    $guestCart = [];
                } else {
                    $removedCount = 0;
                    foreach ($selectedIds as $selectedId) {
                        if (array_key_exists($selectedId, $guestCart) || array_key_exists((string)$selectedId, $guestCart)) {
                            unset($guestCart[$selectedId], $guestCart[(string)$selectedId]);
                            $removedCount++;
                        }
                    }
                    if ($removedCount !== count($selectedIds)) {
                        throw new RuntimeException('برخی از محصولات انتخاب‌شده در سبد مهمان وجود ندارند. صفحه را تازه‌سازی کنید.');
                    }
                }
                $_SESSION['guest_cart'] = $guestCart;
            }

            $resultKey = $clearAll ? 'all' : 'selected';
            $separator = str_contains($redirectUrl, '?') ? '&' : '?';
            header('Location: ' . $redirectUrl . $separator . 'cart_updated=' . $resultKey);
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $_SESSION['cart_bulk_error'] = $e->getMessage();
            header('Location: ' . $redirectUrl);
            exit;
        }
    }

    /* ─── تغییر تعداد / حذف سبد مهمان ─── */
    if (!$isCustomer && $editOrderId === 0 && ($do === 'update' || $do === 'remove')) {
        $productId = (int)($_POST['item_id'] ?? 0);
        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        $guestCart = $_SESSION['guest_cart'] ?? [];
        if (!is_array($guestCart)) $guestCart = [];

        if ($productId < 1) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'شناسه محصول نامعتبر است.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        if ($do === 'remove' || (int)($_POST['qty'] ?? 0) <= 0) {
            unset($guestCart[$productId]);
        } else {
            $stmt = $db->prepare("
                SELECT p.id, p.base_moq, p.is_active,
                       (SELECT spec_value FROM product_specs WHERE product_id=p.id AND spec_key='واحد سفارش' LIMIT 1) AS unit_code,
                       GREATEST(0,COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)) AS stock
                FROM products p
                LEFT JOIN inventory inv ON inv.product_id=p.id
                WHERE p.id=? LIMIT 1
            ");
            $stmt->execute([$productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);
            $qty = (int)($_POST['qty'] ?? 0);
            if (!$product || !(int)$product['is_active']) {
                $error = 'این محصول دیگر قابل سفارش نیست.';
            } else {
                $validation = validateCartQty(
                    $qty,
                    max(1, (int)$product['base_moq']),
                    max(0, (int)$product['stock']),
                    unit_label((string)($product['unit_code'] ?? 'جفتی'))
                );
                if (!$validation['ok']) $error = (string)$validation['error'];
                else $guestCart[$productId] = $qty;
            }
        }

        if ($error !== '') {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $_SESSION['flash_error'] = $error;
            header('Location: /cart');
            exit;
        }

        $_SESSION['guest_cart'] = $guestCart;
        if ($isAjax) {
            $guestIds = array_values(array_filter(array_map('intval', array_keys($guestCart)), static fn($id) => $id > 0));
            $guestRows = [];
            $freshSubtotal = 0;
            $freshUnitCounts = [];
            $pairQtyNow = 0;
            $currentPricing = null;
            $currentQty = (int)($guestCart[$productId] ?? 0);

            if ($guestIds) {
                $placeholders = implode(',', array_fill(0, count($guestIds), '?'));
                $guestRowsStmt = $db->prepare("
                    SELECT p.id AS product_id,
                           COALESCE((SELECT ps.spec_value FROM product_specs ps WHERE ps.product_id=p.id AND ps.spec_key='واحد سفارش' LIMIT 1),'جفتی') AS unit_code
                    FROM products p
                    WHERE p.id IN ($placeholders) AND p.is_active=1
                ");
                $guestRowsStmt->execute($guestIds);
                foreach ($guestRowsStmt->fetchAll(PDO::FETCH_ASSOC) as $guestRow) {
                    $guestProductId = (int)$guestRow['product_id'];
                    $guestQty = (int)($guestCart[$guestProductId] ?? $guestCart[(string)$guestProductId] ?? 0);
                    if ($guestQty < 1) continue;

                    $guestPricing = PricingService::calculate($db, $guestProductId, $guestQty, $userGroup);
                    $freshSubtotal += (int)$guestPricing['line_total'];
                    $rawUnit = (string)($guestRow['unit_code'] ?? 'جفتی');
                    $unitKey = str_contains($rawUnit, 'جین') ? 'جین' : (str_contains($rawUnit, 'بسته') ? 'بسته' : 'جفتی');
                    $freshUnitCounts[$unitKey] = ($freshUnitCounts[$unitKey] ?? 0) + $guestQty;
                    if ($unitKey === 'جفتی') $pairQtyNow += $guestQty;
                    $guestRows[] = ['product_id' => $guestProductId, 'qty' => $guestQty, 'unit_code' => $rawUnit];
                    if ($guestProductId === $productId) $currentPricing = $guestPricing;
                }
            }

            $guestCount = array_sum(array_map('intval', $guestCart));
            $freshShippingPayload = [
                'fee' => 0,
                'method' => '',
                'calc_mode' => '',
                'free' => false,
                'invalid' => false,
                'methods' => [],
                'subtotal' => $freshSubtotal,
                'free_remaining' => null,
                'free_threshold' => null,
            ];
            $guestAddress = $_SESSION['guest_checkout_address'] ?? null;
            if (
                is_array($guestAddress) && !empty($guestRows)
                && trim((string)($guestAddress['province'] ?? '')) !== ''
            ) {
                try {
                    $freshWeight = ShippingService::calculateCartWeight($db, $guestRows);
                    $freshOptions = ShippingService::getOptions(
                        $db,
                        (string)$guestAddress['province'],
                        (string)($guestAddress['city'] ?? ''),
                        (int)($freshWeight['pairs'] ?? 0),
                        (int)($freshWeight['grams'] ?? 0),
                        $freshSubtotal,
                        $freshUnitCounts
                    );
                    $freshMethods = $freshOptions['methods'] ?? [];
                    $preferredMethod = trim((string)($_SESSION['checkout_shipping']['method'] ?? ''));
                    if ($preferredMethod === '' || !isset($freshMethods[$preferredMethod])) {
                        $preferredMethod = isset($freshMethods['post'])
                            ? 'post'
                            : (string)(array_key_first($freshMethods) ?? '');
                    }
                    if ($preferredMethod !== '' && isset($freshMethods[$preferredMethod])) {
                        $chosen = $freshMethods[$preferredMethod];
                        $chosenCalc = $chosen['calc'] ?? [];
                        $chosenFee = max(0, (int)($chosen['fee'] ?? 0));
                        $chosenMode = strtolower((string)($chosenCalc['calc_mode'] ?? ''));
                        $_SESSION['checkout_shipping'] = [
                            'method' => $preferredMethod,
                            'slot' => (string)($_SESSION['checkout_shipping']['slot'] ?? ''),
                        ];
                        $freshShippingPayload = [
                            'fee' => $chosenFee,
                            'method' => $preferredMethod,
                            'calc_mode' => $chosenMode,
                            'free' => ($chosenMode === 'free'),
                            'invalid' => false,
                            'methods' => [],
                            'subtotal' => $freshSubtotal,
                            'free_remaining' => null,
                            'free_threshold' => null,
                        ];
                        foreach ($freshMethods as $methodKey => $methodData) {
                            $mode = strtolower((string)($methodData['calc']['calc_mode'] ?? ''));
                            $freshShippingPayload['methods'][$methodKey] = [
                                'fee' => max(0, (int)($methodData['fee'] ?? 0)),
                                'calc_mode' => $mode,
                                'free' => ($mode === 'free'),
                            ];
                        }
                        if ($chosenMode !== 'free') {
                            try {
                                $rulesStmt = $db->query("SELECT threshold, methods_json FROM shipping_free_rules WHERE is_active=1 AND rule_type='amount' ORDER BY threshold ASC, sort_order ASC");
                                foreach ($rulesStmt->fetchAll(PDO::FETCH_ASSOC) as $rule) {
                                    $ruleMethods = json_decode((string)($rule['methods_json'] ?? '["all"]'), true);
                                    if (!is_array($ruleMethods)) $ruleMethods = ['all'];
                                    $threshold = max(0, (int)$rule['threshold']);
                                    if ($threshold > $freshSubtotal && (in_array('all', $ruleMethods, true) || in_array($preferredMethod, $ruleMethods, true))) {
                                        $freshShippingPayload['free_threshold'] = $threshold;
                                        $freshShippingPayload['free_remaining'] = $threshold - $freshSubtotal;
                                        break;
                                    }
                                }
                            } catch (Throwable $ignored) {
                                // Missing optional free-shipping rules must not interrupt cart quantity updates.
                            }
                        }
                    }
                } catch (Throwable $shippingError) {
                    error_log('GUEST_CART_SHIPPING_REFRESH: ' . $shippingError->getMessage());
                }
            }

            $response = [
                'ok' => true,
                'removed' => !isset($guestCart[$productId]),
                'count' => $guestCount,
                'pair_qty' => $pairQtyNow,
                'pair_min' => PricingService::CART_MIN_PAIR_QTY,
                'pair_violated' => PricingService::violatesPairMinimum($pairQtyNow),
                'pair_needed' => max(0, PricingService::CART_MIN_PAIR_QTY - $pairQtyNow),
                'shipping' => ($guestAddress && $guestRows) ? $freshShippingPayload : null,
            ];
            if ($currentPricing && $currentQty > 0) {
                $response += [
                    'qty' => $currentQty,
                    'unit_price' => $currentPricing['unit_price'],
                    'discount_percent' => $currentPricing['discount_percent'],
                    'discount_source' => $currentPricing['discount_source'],
                    'line_total' => $currentPricing['line_total'],
                    'discount_amount' => $currentPricing['discount_amount'],
                    'customer_message' => $currentPricing['customer_message'],
                ];
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($response, JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: /cart');
        exit;
    }

    /* ─── تغییر تعداد / حذف (بدون تغییر) ─── */
    if ($do === 'update' || $do === 'remove') {
        if ($editOrderId > 0) {
            $itemId = (int)($_POST['item_id'] ?? 0);
            $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
            try {
                $db->beginTransaction();
                $lockOrder = $db->prepare("SELECT id, status FROM orders WHERE id=? AND user_id=? FOR UPDATE");
                $lockOrder->execute([$editOrderId, $userId]);
                $lockedOrder = $lockOrder->fetch(PDO::FETCH_ASSOC);
                if (!$lockedOrder || !in_array((string)$lockedOrder['status'], ['awaiting_payment', 'pending_review', ''], true)) {
                    throw new RuntimeException('سفارش دیگر قابل ویرایش نیست.');
                }
                $paymentActivity = $db->prepare("SELECT COUNT(*) FROM payment_submissions ps JOIN invoices i ON i.id=ps.invoice_id WHERE i.order_id=? AND ps.status IN ('pending','verified')");
                $paymentActivity->execute([$editOrderId]);
                if ((int)$paymentActivity->fetchColumn() > 0) throw new RuntimeException('برای این سفارش رسید پرداخت ثبت شده و تا تعیین تکلیف مالی قابل ویرایش نیست.');
                $q = $db->prepare("
                    SELECT oi.id, oi.product_id, oi.qty, oi.qty_reserved,
                           p.base_moq, p.is_active, p.base_price, p.name,
                           GREATEST(0, COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)+COALESCE(oi.qty_reserved,0)) AS available
                    FROM order_items oi
                    JOIN products p ON p.id=oi.product_id
                    LEFT JOIN inventory inv ON inv.product_id=oi.product_id
                    WHERE oi.id=? AND oi.order_id=? AND oi.qty_cancelled=0
                    FOR UPDATE
                ");
                $q->execute([$itemId, $editOrderId]);
                $oi = $q->fetch(PDO::FETCH_ASSOC);
                if (!$oi) throw new RuntimeException('قلم سفارش پیدا نشد.');
                $oldReserved = (int)$oi['qty_reserved'];
                $newQty = ($do === 'remove') ? 0 : (int)($_POST['qty'] ?? 0);
                if ($do === 'update' && $newQty > 0) {
                    $moq = max(1, (int)$oi['base_moq']);
                    if (!(int)$oi['is_active']) throw new RuntimeException('این محصول دیگر فعال نیست.');
                    if ($newQty < $moq) throw new RuntimeException('حداقل سفارش این محصول ' . number_format($moq) . ' عدد است.');
                    if ($newQty > (int)$oi['available']) throw new RuntimeException('موجودی کافی نیست؛ موجودی قابل استفاده برای این سفارش ' . number_format((int)$oi['available']) . ' عدد است.');
                }
                $delta = $newQty - $oldReserved;
                if ($delta > 0) {
                    $reserve = $db->prepare("UPDATE inventory SET reserved=reserved+? WHERE product_id=? AND (COALESCE(qty_physical,0)-COALESCE(reserved,0)-COALESCE(unsellable,0))>=?");
                    $reserve->execute([$delta, (int)$oi['product_id'], $delta]);
                    if ($reserve->rowCount() !== 1) throw new RuntimeException('موجودی همزمان توسط سفارش دیگری رزرو شد؛ دوباره تلاش کنید.');
                    $db->prepare("INSERT INTO stock_movements (product_id,movement_type,quantity,reference_type,reference_id,order_id,order_item_id,reason,created_by,ip) VALUES (?,'reserve',?,'order',?,?,?,'افزایش رزرو هنگام ویرایش سفارش',?,?)")
                        ->execute([(int)$oi['product_id'], $delta, $editOrderId, $editOrderId, $itemId, $userId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
                } elseif ($delta < 0) {
                    $release = abs($delta);
                    $db->prepare("UPDATE inventory SET reserved=GREATEST(0,COALESCE(reserved,0)-?) WHERE product_id=?")
                        ->execute([$release, (int)$oi['product_id']]);
                    $db->prepare("INSERT INTO stock_movements (product_id,movement_type,quantity,reference_type,reference_id,order_id,order_item_id,reason,created_by,ip) VALUES (?,'unreserve',?,'order',?,?,?,'کاهش رزرو هنگام ویرایش سفارش',?,?)")
                        ->execute([(int)$oi['product_id'], $release, $editOrderId, $editOrderId, $itemId, $userId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
                }
                if ($newQty === 0) {
                    $db->prepare("UPDATE order_items SET qty_cancelled=qty, qty_reserved=0 WHERE id=? AND order_id=?")
                        ->execute([$itemId, $editOrderId]);
                } else {
                    $db->prepare("UPDATE order_items SET qty=?, qty_reserved=? WHERE id=? AND order_id=?")
                        ->execute([$newQty, $newQty, $itemId, $editOrderId]);
                }
                $db->commit();
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    if ($newQty === 0) {
                        echo json_encode(['ok' => true, 'removed' => true], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                    $pricing = PricingService::calculate($db, (int)$oi['product_id'], $newQty, $userGroup);
                    echo json_encode(['ok' => true, 'qty' => $newQty, 'unit_price' => $pricing['unit_price'], 'discount_percent' => $pricing['discount_percent'], 'discount_source' => $pricing['discount_source'], 'line_total' => $pricing['line_total'], 'customer_message' => $pricing['customer_message']], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                header('Location: /cart?edit_order=' . $editOrderId);
                exit;
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $_SESSION['flash_error'] = $e->getMessage();
                header('Location: /cart?edit_order=' . $editOrderId);
                exit;
            }
        }
        // ... (کد قبلی بدون تغییر)
        // این بخش دست نخورده باقی می‌ماند
        $itemId = (int)($_POST['item_id'] ?? 0);
        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        if ($itemId <= 0) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'شناسه آیتم نامعتبر است.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $stmt = $db->prepare("
            SELECT ci.id AS cart_item_id, ci.cart_id, ci.qty AS cart_qty, ci.product_id,
                   p.base_moq, p.base_price, p.is_active,
                   (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
                   GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS stock
            FROM cart_items ci
            INNER JOIN carts c ON c.id = ci.cart_id
            INNER JOIN products p ON p.id = ci.product_id
            LEFT JOIN inventory inv ON inv.product_id = p.id
            WHERE ci.id = ? AND c.user_id = ? AND c.status = 'active'
              AND (p.is_active = 1 OR ? = 'remove')
            LIMIT 1
        ");
        $stmt->execute([$itemId, $userId, $do]);
        $cartItem = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$cartItem) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'آیتم سبد پیدا نشد.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $unitLabel = unit_label($cartItem['unit_code'] ?? 'جفتی');

        if ($do === 'remove') {
            $db->prepare("DELETE FROM cart_items WHERE id = ? AND cart_id = ?")
                ->execute([$itemId, $cartItem['cart_id']]);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'removed' => true], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $qty = (int)($_POST['qty'] ?? 0);

        if ($qty <= 0) {
            $db->prepare("DELETE FROM cart_items WHERE id = ? AND cart_id = ?")
                ->execute([$itemId, $cartItem['cart_id']]);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'removed' => true], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $moq   = max(1, (int)$cartItem['base_moq']);
        $stock = max(0, (int)$cartItem['stock']);
        $validation = validateCartQty($qty, $moq, $stock, $unitLabel);

        if (!$validation['ok']) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $validation['error'], 'min' => $moq, 'max' => $stock], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        if (!(int)$cartItem['is_active']) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'این محصول دیگر فعال نیست.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $db->prepare("UPDATE cart_items SET qty = ? WHERE id = ? AND cart_id = ?")
            ->execute([$qty, $itemId, $cartItem['cart_id']]);

        if ($isAjax) {
            $pricing = PricingService::calculate($db, (int)$cartItem['product_id'], $qty, $userGroup);
            $totalStmt = $db->prepare("SELECT COALESCE(SUM(ci.qty), 0) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ? AND c.status = 'active'");
            $totalStmt->execute([$userId]);
            $totalCartCount = (int)$totalStmt->fetchColumn();

            // محاسبه مجدد سبد کامل و هزینه ارسال با قواعد رسمی ShippingService
            $cartRowsStmt = $db->prepare("SELECT ci.product_id, ci.qty,
                COALESCE((SELECT ps.spec_value FROM product_specs ps WHERE ps.product_id=ci.product_id AND ps.spec_key='واحد سفارش' LIMIT 1),'جفتی') AS unit_code
                FROM cart_items ci WHERE ci.cart_id=? ORDER BY ci.id");
            $cartRowsStmt->execute([(int)$cartItem['cart_id']]);
            $freshCartRows = $cartRowsStmt->fetchAll(PDO::FETCH_ASSOC);
            $freshSubtotal = 0;
            $freshUnitCounts = [];
            foreach ($freshCartRows as $freshRow) {
                $freshPricing = PricingService::calculate($db, (int)$freshRow['product_id'], (int)$freshRow['qty'], $userGroup);
                $freshSubtotal += (int)$freshPricing['line_total'];
                $rawUnit = (string)($freshRow['unit_code'] ?? 'جفتی');
                $unitKey = str_contains($rawUnit, 'جین') ? 'جین' : (str_contains($rawUnit, 'بسته') ? 'بسته' : 'جفتی');
                $freshUnitCounts[$unitKey] = ($freshUnitCounts[$unitKey] ?? 0) + (int)$freshRow['qty'];
            }
            $freshWeight = ShippingService::calculateCartWeight($db, $freshCartRows);

            // محاسبه pair qty فعلی از دیتابیس
            $pairQtyStmt = $db->prepare("SELECT COALESCE(SUM(ci.qty), 0)
                FROM cart_items ci LEFT JOIN product_specs ps ON ps.product_id=ci.product_id AND ps.spec_key='واحد سفارش'
                WHERE ci.cart_id=? AND COALESCE(ps.spec_value,'جفتی')='جفتی'");
            $pairQtyStmt->execute([$cartItem['cart_id']]);
            $pairQtyNow = (int)$pairQtyStmt->fetchColumn();

            $freshShippingPayload = [
                'fee' => 0,
                'method' => '',
                'calc_mode' => '',
                'free' => false,
                'invalid' => false,
                'methods' => [],
                'subtotal' => $freshSubtotal,
                'free_remaining' => null,
                'free_threshold' => null
            ];
            $ajaxAddressId = (int)($_SESSION['checkout_address_id'] ?? 0);
            $ajaxAddress = $ajaxAddressId > 0 ? AddressService::get($userId, $ajaxAddressId) : null;
            if ($ajaxAddress && $freshCartRows) {
                $freshOptions = ShippingService::getOptions(
                    $db,
                    (string)$ajaxAddress['province'],
                    (string)($ajaxAddress['city'] ?? ''),
                    (int)$freshWeight['pairs'],
                    (int)$freshWeight['grams'],
                    $freshSubtotal,
                    $freshUnitCounts
                );
                $freshMethods = $freshOptions['methods'] ?? [];
                $preferredMethod = trim((string)($_SESSION['checkout_shipping']['method'] ?? ''));
                if ($preferredMethod === '' || !isset($freshMethods[$preferredMethod]))
                    $preferredMethod = isset($freshMethods['post']) ? 'post' : (string)array_key_first($freshMethods);
                if ($preferredMethod !== '' && isset($freshMethods[$preferredMethod])) {
                    $chosen = $freshMethods[$preferredMethod];
                    $chosenCalc = $chosen['calc'] ?? [];
                    $chosenFee = max(0, (int)($chosen['fee'] ?? 0));
                    $chosenMode = strtolower((string)($chosenCalc['calc_mode'] ?? ''));
                    $_SESSION['checkout_shipping'] = [
                        'method' => $preferredMethod,
                        'slot' => (string)($_SESSION['checkout_shipping']['slot'] ?? ''),
                        'fee' => $chosenFee
                    ];
                    $freshShippingPayload = [
                        'fee' => $chosenFee,
                        'method' => $preferredMethod,
                        'calc_mode' => $chosenMode,
                        'free' => ($chosenMode === 'free'),
                        'invalid' => false,
                        'methods' => [],
                        'subtotal' => $freshSubtotal,
                        'free_remaining' => null,
                        'free_threshold' => null
                    ];
                    foreach ($freshMethods as $methodKey => $methodData) {
                        $mode = strtolower((string)($methodData['calc']['calc_mode'] ?? ''));
                        $freshShippingPayload['methods'][$methodKey] = [
                            'fee' => max(0, (int)($methodData['fee'] ?? 0)),
                            'calc_mode' => $mode,
                            'free' => ($mode === 'free')
                        ];
                    }
                    // نزدیک‌ترین قانون مبلغی فعال برای روش انتخابی؛ آستانه از تنظیمات واقعی خوانده می‌شود.
                    if ($chosenMode !== 'free') {
                        try {
                            $rulesStmt = $db->query("SELECT threshold, methods_json FROM shipping_free_rules WHERE is_active=1 AND rule_type='amount' ORDER BY threshold ASC, sort_order ASC");
                            foreach ($rulesStmt->fetchAll(PDO::FETCH_ASSOC) as $rule) {
                                $ruleMethods = json_decode((string)($rule['methods_json'] ?? '["all"]'), true);
                                if (!is_array($ruleMethods)) $ruleMethods = ['all'];
                                $threshold = max(0, (int)$rule['threshold']);
                                if ($threshold > $freshSubtotal && (in_array('all', $ruleMethods, true) || in_array($preferredMethod, $ruleMethods, true))) {
                                    $freshShippingPayload['free_threshold'] = $threshold;
                                    $freshShippingPayload['free_remaining'] = $threshold - $freshSubtotal;
                                    break;
                                }
                            }
                        } catch (Throwable $ignored) { /* نبود جدول قوانین نباید تغییر تعداد را مختل کند */
                        }
                    }
                }
            }

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => true,
                'qty' => $qty,
                'count' => $totalCartCount,
                'unit_price' => $pricing['unit_price'],
                'discount_percent' => $pricing['discount_percent'],
                'discount_source' => $pricing['discount_source'],
                'line_total' => $pricing['line_total'],
                'customer_message' => $pricing['customer_message'],
                'pair_qty' => $pairQtyNow,
                'pair_min' => PricingService::CART_MIN_PAIR_QTY,
                'pair_violated' => PricingService::violatesPairMinimum($pairQtyNow),
                'pair_needed' => max(0, PricingService::CART_MIN_PAIR_QTY - $pairQtyNow),
                'shipping' => (!empty($ajaxAddress) ? $freshShippingPayload : null),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Location: /cart');
        exit;
    }

    /* ─── افزودن آدرس جدید ─── */ elseif ($do === 'add_address') {
        $province = trim((string)($_POST['province'] ?? ''));
        $city     = trim((string)($_POST['city'] ?? ''));

        try {
            if (!isset($provincesList[$province])) throw new RuntimeException('استان معتبر نیست.');
            if (!in_array($city, $provincesList[$province], true)) throw new RuntimeException('شهر با استان همخوانی ندارد.');

            $receiverMobile = strtr(trim((string)($_POST['receiver_mobile'] ?? '')), ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
            if (!preg_match('/^09\\d{9}$/', $receiverMobile)) {
                throw new RuntimeException('موبایل گیرنده معتبر نیست.');
            }
            $addressText = trim((string)($_POST['address'] ?? ''));
            $postalCode = $addressDigits($_POST['postal_code'] ?? '');
            if (mb_strlen($addressText) < 10) throw new RuntimeException('نشانی کامل را وارد کنید.');
            if (!preg_match('/^[0-9]{10}$/D', $postalCode)) {
                throw new RuntimeException('کد پستی باید ۱۰ رقم باشد.');
            }
            $plateNo = trim((string)($_POST['plate_no'] ?? ''));
            $unitNo = trim((string)($_POST['unit_no'] ?? ''));
            $addressData = [
                'id'              => 0,
                'label'           => trim((string)($_POST['label'] ?? 'آدرس ارسال')),
                'province'        => $province,
                'city'            => $city,
                'address'         => $addressText,
                'postal_code'     => $postalCode,
                'plate_no'        => $plateNo,
                'unit_no'         => $unitNo,
                'receiver_name'   => trim((string)($_POST['receiver_name'] ?? $_POST['label'] ?? '')),
                'receiver_mobile' => $receiverMobile,
                'is_default'      => isset($_POST['is_default']),
            ];

            $addressValidation = $validateDeliveryAddress($addressData);
            if ($addressValidation !== '') throw new RuntimeException($addressValidation);
            if (!$isGuestCheckout) {
                $addressId = AddressService::create($userId, $addressData);
                $addressData = AddressService::get($userId, $addressId) ?: $addressData;
            } else {
                /* آدرس مهمان فقط در نشست و snapshot سفارش نگهداری می‌شود، نه دفترچه آدرس حساب. */
                $_SESSION['guest_checkout_address'] = $addressData;
                $addressId = 0;
            }
            $_SESSION['checkout_address_id'] = $addressId;
            unset($_SESSION[$addressPendingKey]);
            unset($_SESSION['checkout_verified_mobile'], $_SESSION['checkout_verified_at']);
            if ($editOrderId > 0) $_SESSION['edit_order_address_changed'] = $editOrderId;
            unset($_SESSION['checkout_shipping']);
            header('Location: ' . ($editOrderId > 0 ? '/cart?edit_order=' . $editOrderId . '#shipping' : '/cart#shipping'));
            exit;
        } catch (RuntimeException $e) {
            $_SESSION[$addressPendingKey] = true;
            $error = $e->getMessage();
        }
    }

    /* ─── انتخاب آدرس موجود ─── */ elseif ($do === 'pick_address') {
        $addressId = (int)($_POST['address_id'] ?? 0);
        if (AddressService::get($userId, $addressId)) {
            unset($_SESSION[$addressPendingKey]);
            $_SESSION['checkout_address_id'] = $addressId;
            if ($editOrderId > 0) $_SESSION['edit_order_address_changed'] = $editOrderId;
            unset($_SESSION['checkout_shipping']);
        }
        header('Location: ' . ($editOrderId > 0 ? '/cart?edit_order=' . $editOrderId . '#shipping' : '/cart#shipping'));
        exit;
    }

    /* ─── ذخیره انتخاب روش ارسال (AJAX) ─── */ elseif ($do === 'save_shipping') {
        $method = trim((string)($_POST['method'] ?? ''));
        $slot   = trim((string)($_POST['slot'] ?? ''));
        $fee    = (int)($_POST['fee'] ?? 0);

        if ($method !== '') {
            $_SESSION['checkout_shipping'] = [
                'method' => $method,
                'slot'   => $slot,
                'fee'    => $fee,
            ];
        }

        if (
            !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
            strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
        ) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'method' => $method, 'fee' => $fee], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Location: ' . ($editOrderId > 0 ? '/cart?edit_order=' . $editOrderId . '#summary' : '/cart#summary'));
        exit;
    }

    /* ذخیره تغییرات در همان سفارش و همان فاکتور */ elseif ($do === 'save_edit_order') {
        if ($editOrderId <= 0) {
            header('Location: /cart');
            exit;
        }
        try {
            $db->beginTransaction();
            $lock = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=? FOR UPDATE");
            $lock->execute([$editOrderId, $userId]);
            $order = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$order || !in_array((string)$order['status'], ['awaiting_payment', 'pending_review', ''], true)) throw new RuntimeException('سفارش دیگر قابل ویرایش نیست.');
            $invLock = $db->prepare("SELECT * FROM invoices WHERE order_id=? AND user_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $invLock->execute([$editOrderId, $userId]);
            $invoice = $invLock->fetch(PDO::FETCH_ASSOC);
            if (!$invoice || (int)$invoice['paid_total'] > 0 || !in_array((string)$invoice['status'], ['unpaid', ''], true)) throw new RuntimeException('فاکتور پرداخت‌شده یا نامعتبر است و قابل ویرایش نیست.');
            $pending = $db->prepare("SELECT COUNT(*) FROM payment_submissions WHERE invoice_id=? AND status IN ('pending','verified')");
            $pending->execute([(int)$invoice['id']]);
            if ((int)$pending->fetchColumn() > 0) throw new RuntimeException('برای این سفارش درخواست پرداخت ثبت شده؛ ابتدا باید واحد مالی آن را تعیین تکلیف کند.');

            $q = $db->prepare("SELECT oi.id,oi.product_id,oi.qty,oi.qty_reserved,p.code,p.name,p.is_active,p.base_moq,
                (SELECT spec_value FROM product_specs WHERE product_id=p.id AND spec_key='واحد سفارش' LIMIT 1) AS unit_code
                FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? AND oi.qty_cancelled=0 FOR UPDATE");
            $q->execute([$editOrderId]);
            $editItems = $q->fetchAll(PDO::FETCH_ASSOC);
            if (!$editItems) throw new RuntimeException('همه اقلام حذف شده‌اند. برای ثبت سفارش باید حداقل یک قلم باقی بماند.');

            $subtotal = 0;
            $discountTotal = 0;
            $updateItem = $db->prepare("UPDATE order_items SET base_unit_price=?,group_discount_percent=?,tier_discount_percent=?,discount_percent=?,discount_source=?,discount_amount=?,unit_price=?,line_total=?,qty_reserved=qty WHERE id=? AND order_id=?");
            foreach ($editItems as $it) {
                $qty = (int)$it['qty'];
                if (!(int)$it['is_active']) throw new RuntimeException('محصول «' . $it['name'] . '» دیگر فعال نیست.');
                if ($qty < max(1, (int)$it['base_moq'])) throw new RuntimeException('تعداد سفارش «' . $it['name'] . '» کمتر از حداقل مجاز است.');
                if ((int)$it['qty_reserved'] !== $qty) throw new RuntimeException('رزرو موجودی یکی از اقلام با تعداد سفارش هماهنگ نیست؛ صفحه را تازه‌سازی کنید.');
                $pricing = PricingService::calculate($db, (int)$it['product_id'], $qty, $userGroup);
                $groupDiscount = $pricing['discount_source'] === 'group' ? $pricing['discount_percent'] : 0;
                $tierDiscount = $pricing['discount_source'] === 'tier' ? $pricing['discount_percent'] : 0;
                $updateItem->execute([$pricing['base_price'], $groupDiscount, $tierDiscount, $pricing['discount_percent'], $pricing['discount_source'], $pricing['discount_amount'], $pricing['unit_price'], $pricing['line_total'], (int)$it['id'], $editOrderId]);
                $subtotal += (int)$pricing['base_line_total'];
                $discountTotal += (int)$pricing['discount_amount'];
            }
            // Resolve the destination first, then calculate shipping from the current order lines.
            $addressId = (int)($_POST['address_id'] ?? $_SESSION['checkout_address_id'] ?? 0);
            $address = $addressId > 0 ? AddressService::get($userId, $addressId) : null;
            if ($addressId > 0 && !$address) throw new RuntimeException('آدرس انتخاب‌شده معتبر نیست.');
            if ($address) {
                $shippingSnapshot = [
                    (string)($address['receiver_name'] ?? $order['shipping_name'] ?? ''),
                    (string)($address['receiver_mobile'] ?? $order['shipping_mobile'] ?? ''),
                    (string)$address['province'],
                    (string)$address['city'],
                    (string)$address['address'],
                    (string)($address['postal_code'] ?? ''),
                ];
                $_SESSION['checkout_address_id'] = $addressId;
            } else {
                $shippingSnapshot = [
                    (string)($order['shipping_name'] ?? ''),
                    (string)($order['shipping_mobile'] ?? ''),
                    (string)($order['shipping_province'] ?? ''),
                    (string)($order['shipping_city'] ?? ''),
                    (string)($order['shipping_address'] ?? ''),
                    (string)($order['shipping_postal'] ?? ''),
                ];
            }

            if (!empty($_SESSION[$addressPendingKey])) throw new RuntimeException('ابتدا اطلاعات ارسال را اصلاح و ذخیره کنید.');
            $addressValidation = $validateDeliveryAddress(array_combine(['receiver_name', 'receiver_mobile', 'province', 'city', 'address', 'postal_code'], $shippingSnapshot));
            if ($addressValidation !== '') throw new RuntimeException($addressValidation);
            $weightInfo = ShippingService::calculateCartWeight($db, $editItems);
            $unitCountsNorm = [];
            foreach ($editItems as $line) {
                $rawUnit = (string)($line['unit_code'] ?? 'جفتی');
                $unitKey = str_contains($rawUnit, 'جین') ? 'جین' : (str_contains($rawUnit, 'بسته') ? 'بسته' : 'جفتی');
                $unitCountsNorm[$unitKey] = ($unitCountsNorm[$unitKey] ?? 0) + (int)$line['qty'];
            }
            $freshShipping = ShippingService::getOptions(
                $db,
                $shippingSnapshot[2],
                $shippingSnapshot[3],
                (int)$weightInfo['pairs'],
                (int)$weightInfo['grams'],
                max(0, $subtotal - $discountTotal),
                $unitCountsNorm
            );
            $methods = $freshShipping['methods'] ?? [];
            if (!$methods) throw new RuntimeException('برای آدرس انتخاب‌شده روش ارسال فعالی تعریف نشده است.');
            $shippingMethod = trim((string)($_POST['shipping_method'] ?? $_SESSION['checkout_shipping']['method'] ?? $order['shipping_method'] ?? ''));
            if ($shippingMethod === '' || !isset($methods[$shippingMethod])) {
                $shippingMethod = isset($methods['post']) ? 'post' : (string)array_key_first($methods);
            }
            $freshMethod = $methods[$shippingMethod];
            $shippingFee = max(0, (int)($freshMethod['fee'] ?? 0)); // تعرفه محاسبه‌شده از تنظیمات دیتابیس
            // فقط پست پیش‌پرداخت است؛ پیک، تیپاکس و باربری پس‌کرایه‌اند.
            $shippingFeeDueNow = ($shippingMethod === 'post') ? $shippingFee : 0;
            $total = max(0, $subtotal - $discountTotal) + $shippingFeeDueNow;

            $db->prepare("UPDATE orders SET subtotal=?,discount_total=?,shipping_method=?,shipping_fee=?,total=?,shipping_name=?,shipping_mobile=?,shipping_province=?,shipping_city=?,shipping_address=?,shipping_postal=?,status='awaiting_payment',payment_expires_at=COALESCE(payment_expires_at,DATE_ADD(NOW(),INTERVAL 2 HOUR)),updated_at=NOW() WHERE id=? AND user_id=?")
                ->execute([$subtotal, $discountTotal, $shippingMethod, $shippingFeeDueNow, $total, ...$shippingSnapshot, $editOrderId, $userId]);
            // Keep the shipment record in sync with the recalculated fee and address snapshot.
            $calc = $freshMethod['calc'] ?? [];
            $db->prepare("UPDATE order_shipments SET method=?,fee=?,ship_name=?,ship_mobile=?,ship_province=?,ship_city=?,ship_address=?,ship_postal=?,calc_mode=?,calc_base_amount=?,calc_tier_min=?,calc_tier_max=?,calc_free_rule_id=? WHERE order_id=?")
                ->execute([$shippingMethod, $shippingFee, $shippingSnapshot[0], $shippingSnapshot[1], $shippingSnapshot[2], $shippingSnapshot[3], $shippingSnapshot[4], $shippingSnapshot[5], $calc['calc_mode'] ?? null, $calc['calc_base_amount'] ?? null, $calc['calc_tier_min'] ?? null, $calc['calc_tier_max'] ?? null, $calc['calc_free_rule_id'] ?? null, $editOrderId]);
            $db->prepare("UPDATE invoices SET total=?,status='unpaid' WHERE id=? AND order_id=?")
                ->execute([$total, (int)$invoice['id'], $editOrderId]);
            $db->prepare("INSERT INTO audit_logs (user_id,action,entity,entity_id,ip) VALUES (?,'order.edited','order',?,?)")
                ->execute([$userId, $editOrderId, $_SERVER['REMOTE_ADDR'] ?? null]);
            $db->commit();
            unset($_SESSION['edit_order_address_changed']);
            header('Location: /payment?order=' . rawurlencode((string)$order['order_number']));
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $error = $e->getMessage();
        }
    }

    /* ─── ثبت نهایی سفارش جدید (اصلاح‌شده) ─── */ elseif ($do === 'place_order') {
        $addressId      = (int)($_POST['address_id'] ?? 0);
        $shippingMethod = trim((string)($_POST['shipping_method'] ?? ''));
        $shippingSlot   = trim((string)($_POST['shipping_slot'] ?? ''));
        $receiverName   = trim((string)($_POST['receiver_name'] ?? ''));
        $receiverMobile = strtr(trim((string)($_POST['receiver_mobile'] ?? '')), ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);

        if ($receiverName !== '' && mb_strlen($receiverName) < 3) {
            $error = 'نام گیرنده را کامل وارد کنید.';
        }
        if (!$error && $receiverMobile !== '' && !preg_match('/^09\d{9}$/', $receiverMobile)) {
            $error = 'موبایل گیرنده معتبر نیست.';
        }
        $hasGuestAddress = !empty($_SESSION['guest_checkout_address'])
            && is_array($_SESSION['guest_checkout_address']);
        if (!$error && (($addressId <= 0 && !$hasGuestAddress) || $shippingMethod === '')) {
            $error = 'لطفاً اطلاعات ارسال و روش ارسال را تکمیل کنید.';
        }

        if (!$error && !empty($_SESSION[$addressPendingKey])) $error = 'ابتدا اطلاعات ارسال را اصلاح و ذخیره کنید.';
        if (!$error) {
            $transactionStarted = false;
            try {
                $db->beginTransaction();
                $transactionStarted = true;

                /* 
                 * ✅ اصلاح ۱: قفل سبد + قفل inventory 
                 * کوئری قبلی فقط سبد را قفل می‌کرد. الان با join و FOR UPDATE
                 * روی inventory هم قفل می‌گیریم تا race condition رخ ندهد.
                 * ترتیب قفل: اول carts، بعد cart_items، بعد inventory
                 */
                $stmt = $db->prepare("
                    SELECT ci.qty, p.id AS product_id, p.code, p.name, p.base_moq, p.is_active, p.base_price,
                           (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
                           COALESCE(inv.qty_physical, 0) AS qty_physical,
                           COALESCE(inv.reserved, 0) AS qty_reserved_inv,
                           COALESCE(inv.unsellable, 0) AS qty_unsellable,
                           GREATEST(0, COALESCE(inv.qty_physical,0) - COALESCE(inv.reserved,0) - COALESCE(inv.unsellable,0)) AS available_for_sale
                    FROM cart_items ci
                    JOIN carts c    ON c.id = ci.cart_id
                    JOIN products p ON p.id = ci.product_id
                    LEFT JOIN inventory inv ON inv.product_id = p.id
                    WHERE c.user_id = ? AND c.status = 'active'
                    FOR UPDATE
                ");
                $stmt->execute([$userId]);
                $items = $stmt->fetchAll();

                if (!$items) throw new RuntimeException('سبد شما خالی است.');

                /* 
                 * ✅ اصلاح ۲: بررسی موجودی قبل از هر تغییری
                 * اینجا با available_for_sale که با قفل خوانده شده، چک می‌کنیم.
                 * اگر qty > available، خطا می‌دهیم (نه اینکه silently رزرو کنیم).
                 * اما برای محصولاتی که «تولید» دارند (qty_to_produce)، امکان ادامه
                 * وجود دارد — به شرطی که وضعیت سفارش اجازه دهد. برای سادگی و امنیت،
                 * فعلاً فقط رزرو واقعی را مجاز می‌دانیم و مابقی را تولیدی می‌گذاریم،
                 * ولی بررسی می‌کنیم که مجموع درخواست رزرو از available بیشتر نشود.
                 */
                $unitCountsNorm = [];
                foreach ($items as $__it) {
                    $__q = (int)$__it['qty'];
                    if ($__q <= 0) continue;
                    $__raw = (string)($__it['unit_code'] ?? 'جفتی');
                    $__k = str_contains($__raw, 'جین') ? 'جین' : (str_contains($__raw, 'بسته') ? 'بسته' : 'جفتی');
                    $unitCountsNorm[$__k] = ($unitCountsNorm[$__k] ?? 0) + $__q;
                }

                $subtotal = 0;
                $discountTotal = 0;
                foreach ($items as &$it) {
                    $qty = (int)$it['qty'];
                    if ($qty <= 0) continue;

                    if (!(int)$it['is_active']) throw new RuntimeException('محصول «' . $it['name'] . '» دیگر فعال نیست.');
                    $moq = max(1, (int)$it['base_moq']);
                    if ($qty < $moq) throw new RuntimeException('حداقل سفارش «' . $it['name'] . '» ' . number_format($moq) . ' عدد است.');

                    $pricing = PricingService::calculate($db, (int)$it['product_id'], $qty, $userGroup);
                    if ($pricing['base_price'] <= 0) throw new RuntimeException('قیمت «' . $it['name'] . '» مشخص نشده است.');

                    $it['base_unit_price']        = $pricing['base_price'];
                    $it['unit_price']             = $pricing['unit_price'];
                    $it['discount_percent']       = $pricing['discount_percent'];
                    $it['discount_amount']        = $pricing['discount_amount'];
                    $it['base_line_total']        = $pricing['base_line_total'];
                    $it['line_total']             = $pricing['line_total'];
                    $it['discount_source']        = $pricing['discount_source'];
                    $it['group_discount_percent'] = $pricing['discount_source'] === 'group' ? $pricing['discount_percent'] : 0;
                    $it['tier_discount_percent']  = $pricing['discount_source'] === 'tier'  ? $pricing['discount_percent'] : 0;

                    $qtyAvailable = (int)$it['available_for_sale'];

                    /*
                     * ✅ اصلاح ۳: اگر qty > available_for_sale، خطا می‌دهیم.
                     * قبلاً به اشتباه min(qty, available) رزرو می‌شد و باقی تولیدی.
                     * این باعث overselling می‌شد. الان قاطعانه خطا می‌دهیم.
                     */
                    if ($qty > $qtyAvailable) {
                        throw new RuntimeException(
                            'موجودی «' . $it['name'] . '» کافی نیست. موجودی قابل فروش: ' .
                                number_format($qtyAvailable) . ' عدد. لطفاً سبد را اصلاح کنید.'
                        );
                    }

                    $it['qty_reserved']   = $qty;
                    $it['qty_to_produce'] = 0;

                    $subtotal      += $pricing['base_line_total'];
                    $discountTotal += $pricing['discount_amount'];
                }
                unset($it);

                $finalSubtotal = max(0, $subtotal - $discountTotal);

                /* آدرس */

                $finalSubtotal = max(0, $subtotal - $discountTotal);

                /* آدرس */
                $addr = $addressId > 0 ? AddressService::get($userId, $addressId) : null;
                if (!$addr && !empty($_SESSION['guest_checkout_address']) && is_array($_SESSION['guest_checkout_address'])) {
                    $addr = $_SESSION['guest_checkout_address'];
                }
                if (!$addr) throw new RuntimeException('آدرس ارسال معتبر نیست.');
                $addressValidation = $validateDeliveryAddress($addr);
                if ($addressValidation !== '') throw new RuntimeException($addressValidation);

                /* وزن و گزینه‌های ارسال (محاسبه تازه) */
                $weightInfo   = ShippingService::calculateCartWeight($db, $items);
                $pairQtyTotal = (int)$weightInfo['pairs'];
                $weightGrams  = (int)$weightInfo['grams'];

                $freshOptions = ShippingService::getOptions(
                    $db,
                    (string)$addr['province'],
                    (string)($addr['city'] ?? ''),
                    $pairQtyTotal,
                    $weightGrams,
                    (int)$finalSubtotal,
                    $unitCountsNorm
                );

                if (!isset($freshOptions['methods'][$shippingMethod])) {
                    throw new RuntimeException('روش ارسال انتخاب‌شده دیگر قابل استفاده نیست. لطفاً دوباره انتخاب کنید.');
                }

                $freshMethod       = $freshOptions['methods'][$shippingMethod];
                $freshRequiresSlot = !empty($freshMethod['days']);

                /* Slot */
                if ($freshRequiresSlot) {
                    if ($shippingSlot === '') throw new RuntimeException('تاریخ و زمان ارسال انتخاب نشده است.');
                    $validSlot = false;
                    foreach ($freshMethod['days'] as $day) {
                        foreach ($day['slots'] as $slot) {
                            if ($slot['id'] === $shippingSlot && !empty($slot['available'])) {
                                $validSlot = true;
                                break 2;
                            }
                        }
                    }
                    if (!$validSlot) throw new RuntimeException('بازه ارسال انتخاب‌شده دیگر موجود نیست.');
                    [$slotDate, $slotLabel] = array_pad(explode('|', $shippingSlot, 2), 2, '');
                    $ship = ['method' => $shippingMethod, 'date' => $slotDate, 'label' => $slotLabel, 'fee' => (int)$freshMethod['fee']];
                } else {
                    $noSlotLabel = trim((string)($freshMethod['estimate'] ?? ''));
                    if ($noSlotLabel === '') $noSlotLabel = trim((string)($freshMethod['label'] ?? 'بدون نیاز به انتخاب تاریخ و ساعت'));
                    $ship = ['method' => $shippingMethod, 'date' => date('Y-m-d'), 'label' => $noSlotLabel, 'fee' => (int)$freshMethod['fee']];
                }

                $deliveryDate = trim((string)($ship['date'] ?? ''));
                if ($deliveryDate === '') $deliveryDate = date('Y-m-d');

                $orderUserId = $userId;
                $enteredByMarketerId = null;
                if ($marketerOrderMode) {
                    if ($marketerOrderCustomerId < 1 || (int)($_SESSION['marketer_order_customer_id'] ?? 0) !== $marketerOrderCustomerId) {
                        throw new RuntimeException('ابتدا شماره موبایل مشتری را با کد پیامکی تأیید کنید.');
                    }
                    $orderUserId = $marketerOrderCustomerId;
                    $enteredByMarketerId = (int)($_SESSION['marketer_order_context']['entered_by_marketer_id'] ?? $userId);
                    $marketerCheck = $db->prepare("SELECT referral_code FROM marketer_profiles WHERE user_id=? AND status='active' AND profile_type='marketer' LIMIT 1 FOR UPDATE");
                    $marketerCheck->execute([$marketerOrderSalesId]);
                    $assistedReferralCode = $marketerCheck->fetchColumn();
                    if (!$assistedReferralCode || $orderUserId === $enteredByMarketerId || $enteredByMarketerId !== $userId) {
                        throw new RuntimeException('بازاریاب اصلی، دستیار یا مشتری سفارش معتبر نیست.');
                    }
                }

                /* شرکت مشتری سفارش */
                $stmt = $db->prepare("SELECT company_id FROM company_users WHERE user_id = ? LIMIT 1");
                $stmt->execute([$orderUserId]);
                $companyId = $stmt->fetchColumn();
                $companyId = $companyId !== false ? (int)$companyId : null;

                /* گیرنده */
                $finalReceiverName = $receiverName !== ''
                    ? $receiverName
                    : (!empty($addr['receiver_name']) ? $addr['receiver_name'] : $addr['label']);
                $finalReceiverMobile = $receiverMobile !== ''
                    ? $receiverMobile
                    : (!empty($addr['receiver_mobile']) ? $addr['receiver_mobile'] : (string)($_SESSION['customer_mobile'] ?? ''));

                $finalShippingAddress = trim((string)$addr['address']);
                if (!empty($addr['plate_no'])) $finalShippingAddress .= '، پلاک ' . trim((string)$addr['plate_no']);
                if (!empty($addr['unit_no'])) $finalShippingAddress .= '، واحد ' . trim((string)$addr['unit_no']);

                if (($orderUserId ?? $userId) < 1) {
                    throw new RuntimeException('حساب مشتری برای ثبت سفارش معتبر نیست.');
                }
                if ($requiresCheckoutOtp) {
                    if (
                        !$checkoutOtpVerified
                        || !hash_equals($finalReceiverMobile, $checkoutVerifiedMobile)
                    ) {
                        throw new RuntimeException('برای ادامه سفارش مهمان، ابتدا شماره موبایل را با کد پیامکی تأیید کنید.');
                    }
                } elseif (!$isCustomer || $userId < 1) {
                    throw new RuntimeException('برای ثبت سفارش، ابتدا وارد حساب خود شوید یا خرید مهمان را با تأیید موبایل ادامه دهید.');
                }

                // Resolve attribution from server-side marketer state; never trust a posted marketer ID.
                $salesMarketerId = null;
                $salesReferralCode = null;
                $commissionPlanId = null;
                if ($marketerOrderMode) {
                    $salesMarketerId = $marketerOrderSalesId;
                    $salesReferralCode = (string)$assistedReferralCode;
                    $planStmt = $db->query("SELECT id FROM commission_plans WHERE status='active' ORDER BY version_no DESC LIMIT 1 FOR UPDATE");
                    $activePlanId = $planStmt->fetchColumn();
                    if ($activePlanId !== false) $commissionPlanId = (int)$activePlanId;
                }
                $sessionMarketerId = (int)($_SESSION['sales_referral_marketer_id'] ?? 0);
                $sessionReferralCode = strtoupper(trim((string)($_SESSION['sales_referral_code'] ?? '')));
                $referralAt = (int)($_SESSION['sales_referral_at'] ?? 0);
                if (
                    $sessionMarketerId > 0 && $sessionReferralCode !== ''
                    && preg_match('/^[A-Z0-9]{6,24}$/', $sessionReferralCode)
                    && $referralAt >= time() - (30 * 86400)
                    && $sessionMarketerId !== ($orderUserId ?? $userId) && !$marketerOrderMode
                ) {
                    $refStmt = $db->prepare("SELECT user_id, referral_code FROM marketer_profiles WHERE user_id=? AND referral_code=? AND status='active' FOR UPDATE");
                    $refStmt->execute([$sessionMarketerId, $sessionReferralCode]);
                    $validReferral = $refStmt->fetch(PDO::FETCH_ASSOC);
                    if ($validReferral) {
                        $salesMarketerId = (int)$validReferral['user_id'];
                        $salesReferralCode = (string)$validReferral['referral_code'];
                        $planStmt = $db->query("SELECT id FROM commission_plans WHERE status='active' ORDER BY version_no DESC LIMIT 1 FOR UPDATE");
                        $activePlanId = $planStmt->fetchColumn();
                        if ($activePlanId !== false) $commissionPlanId = (int)$activePlanId;
                    }
                }

                $assistedPaymentToken = null;
                $orderNumber = generate_unique_number($db, 'ORD', 'orders', 'order_number');
                $shippingFee = max(0, (int)($ship['fee'] ?? 0)); // تعرفه محاسبه‌شده بر اساس قوانین دیتابیس
                // پست در مبلغ درگاه محاسبه می‌شود؛ سایر روش‌های حمل پس‌کرایه‌اند.
                $shippingFeeDueNow = ($shippingMethod === 'post') ? $shippingFee : 0;
                $total = $finalSubtotal + $shippingFeeDueNow;

                /*
                 * ✅ اصلاح ۴: وضعیت اولیه سفارش = awaiting_payment
                 * قبلاً pending_review بود که یعنی «پرداخت ثبت شده، منتظر تایید مالی».
                 * الان ابتدا awaiting_payment ثبت می‌شود و پس از ثبت پرداخت توسط مشتری،
                 * سیستم پرداخت آن را به pending_review تغییر می‌دهد.
                 */
                $insOrder = $db->prepare("
                    INSERT INTO orders
                    (order_number, user_id, company_id, status, payment_expires_at, shipping_method,
                     subtotal, discount_total, shipping_fee, total,
                     shipping_name, shipping_mobile, shipping_province,
                     shipping_city, shipping_address, shipping_postal,
                     sales_marketer_id, entered_by_marketer_id, referral_code_snapshot, commission_plan_id)
                    VALUES (?,?,?,?,DATE_ADD(NOW(), INTERVAL 2 HOUR),?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                ");
                $insOrder->execute([
                    $orderNumber,
                    $orderUserId,
                    $companyId,
                    'awaiting_payment',   // ← تغییر کلیدی
                    $shippingMethod,
                    $subtotal,
                    $discountTotal,
                    $shippingFeeDueNow,
                    $total,
                    $finalReceiverName,
                    $finalReceiverMobile,
                    $addr['province'],
                    $addr['city'],
                    $finalShippingAddress,
                    $addr['postal_code'],
                    $salesMarketerId,
                    $enteredByMarketerId,
                    $salesReferralCode,
                    $commissionPlanId,
                ]);

                $orderId = (int)$db->lastInsertId();
                if ($salesMarketerId !== null) {
                    // Preserve the order-time owner/upline snapshot even while commission policy is not active.
                    SalesCommissionService::snapshotOrderChain($db, $orderId, (int)$salesMarketerId);
                }

                /* سفارش‌های پرداخت‌نشده قبلی مستقل می‌مانند؛ ثبت سفارش جدید نباید آن‌ها را لغو کند. */

                /* اقلام سفارش */
                $insItem = $db->prepare("
                    INSERT INTO order_items
                    (order_id, product_id, product_code, product_name, qty,
                     qty_reserved, qty_to_produce, base_unit_price,
                     group_discount_percent, tier_discount_percent,
                     discount_percent, discount_source, discount_amount,
                     unit_price, line_total)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                ");
                foreach ($items as $it) {
                    $insItem->execute([
                        $orderId,
                        (int)$it['product_id'],
                        $it['code'],
                        $it['name'],
                        (int)$it['qty'],
                        (int)$it['qty_reserved'],
                        (int)$it['qty_to_produce'],
                        (int)$it['base_unit_price'],
                        (float)$it['group_discount_percent'],
                        (float)$it['tier_discount_percent'],
                        (float)$it['discount_percent'],
                        (string)$it['discount_source'],
                        (int)$it['discount_amount'],
                        (int)$it['unit_price'],
                        (int)$it['line_total'],
                    ]);
                }

                /* 
                 * ✅ اصلاح ۵: رزرو موجودی با UPDATE شرطی امن
                 * به جای UPDATE ساده، شرط می‌گذاریم که available کافی باشد.
                 * اگر rowCount !== 1 یعنی کسی دیگر موجودی را گرفت → rollback.
                 */
                $reserveStock = $db->prepare("
                    UPDATE inventory
                    SET reserved = reserved + ?
                    WHERE product_id = ?
                      AND (COALESCE(qty_physical,0) - COALESCE(reserved,0) - COALESCE(unsellable,0)) >= ?
                ");
                $logMovement = $db->prepare("
                    INSERT INTO stock_movements
                    (product_id, movement_type, quantity, reference_type, reference_id,
                     order_id, order_item_id, reason, created_by, ip)
                    VALUES (?, 'reserve', ?, 'order', ?, ?, ?, ?, ?, ?)
                ");
                foreach ($items as $it) {
                    $qtyReserved = (int)$it['qty_reserved'];
                    $productId   = (int)$it['product_id'];
                    if ($qtyReserved > 0) {
                        $reserveStock->execute([$qtyReserved, $productId, $qtyReserved]);
                        if ($reserveStock->rowCount() !== 1) {
                            throw new RuntimeException(
                                'موجودی «' . $it['name'] . '» همزمان توسط سفارش دیگری گرفته شد. لطفاً سبد را بازبینی کنید.'
                            );
                        }
                        $logMovement->execute([
                            $productId,
                            $qtyReserved,
                            null,
                            $orderId,
                            null,
                            'رزرو برای سفارش جدید',
                            $userId,
                            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                        ]);
                    }
                }

                /* Snapshot ارسال + calc_* */
                $shipmentLabel = trim((string)($ship['label'] ?? ''));
                if ($shipmentLabel === '') {
                    $shipmentLabel = trim((string)($freshMethod['estimate'] ?? $freshMethod['label'] ?? 'روش ارسال'));
                }

                $calc = $freshMethod['calc'] ?? [];

                $shipmentBaseCols = [
                    'order_id',
                    'method',
                    'fee',
                    'delivery_date',
                    'slot_label',
                    'slot_key',
                    'ship_name',
                    'ship_mobile',
                    'ship_province',
                    'ship_city',
                    'ship_address',
                    'ship_postal'
                ];
                $shipmentBaseVals = [
                    $orderId,
                    $ship['method'],
                    $shippingFee,
                    $deliveryDate,
                    $shipmentLabel,
                    $shippingSlot,
                    $finalReceiverName,
                    $finalReceiverMobile,
                    $addr['province'],
                    $addr['city'],
                    $finalShippingAddress,
                    $addr['postal_code'],
                ];
                try {
                    $db->prepare(
                        "INSERT INTO order_shipments (" . implode(',', $shipmentBaseCols) . ",
                        calc_mode, calc_base_amount, calc_tier_min, calc_tier_max, calc_free_rule_id)
                        VALUES (" . implode(',', array_fill(0, 17, '?')) . ")"
                    )->execute(array_merge($shipmentBaseVals, [
                        $calc['calc_mode']         ?? null,
                        $calc['calc_base_amount']  ?? null,
                        $calc['calc_tier_min']     ?? null,
                        $calc['calc_tier_max']     ?? null,
                        $calc['calc_free_rule_id'] ?? null,
                    ]));
                } catch (PDOException $e) {
                    // ستون‌های calc_* موجود نیستند — با ستون‌های پایه ثبت می‌کنیم
                    $db->prepare(
                        "INSERT INTO order_shipments (" . implode(',', $shipmentBaseCols) . ")
                        VALUES (" . implode(',', array_fill(0, count($shipmentBaseCols), '?')) . ")"
                    )->execute($shipmentBaseVals);
                }

                /* تبدیل سبد */
                $db->prepare("UPDATE carts SET status = 'converted' WHERE user_id = ? AND status = 'active'")->execute([$userId]);
                $db->prepare("DELETE ci FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ?")->execute([$userId]);

                /* فاکتور */
                $invNum = generate_unique_number($db, 'INV', 'invoices', 'invoice_number');
                $db->prepare("INSERT INTO invoices (invoice_number, order_id, user_id, total) VALUES (?,?,?,?)")
                    ->execute([$invNum, $orderId, $orderUserId, $total]);
                $invoiceId = (int)$db->lastInsertId();
                InvoiceSnapshotService::capture($db, $invoiceId);

                if ($marketerOrderMode) {
                    $assistedPaymentToken = bin2hex(random_bytes(32));
                    $db->prepare("INSERT INTO order_customer_access_tokens (order_id,token_hash,created_by_marketer_id,expires_at) VALUES (?,?,?,DATE_ADD(NOW(), INTERVAL 2 HOUR))")
                        ->execute([$orderId, hash('sha256', $assistedPaymentToken), (int)$enteredByMarketerId]);
                }

                /* Audit */
                $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip) VALUES (?, 'order.create', 'order', ?, ?)")
                    ->execute([$userId, $orderId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);

                $db->commit();
                $transactionStarted = false;

                /* ارتقای سطح (بعد از commit) */
                try {
                    if ($companyId !== null && $companyId > 0) {
                        OrderService::maybeUpgradeCompanyGroup($db, $companyId);
                    }
                    OrderService::maybeUpgradeCustomerGroup($db, $orderUserId);
                } catch (Throwable $e) {
                    error_log('AUTO UPGRADE: ' . $e->getMessage());
                }

                unset(
                    $_SESSION['checkout_address_id'],
                    $_SESSION['checkout_shipping'],
                    $_SESSION['guest_checkout_address'],
                    $_SESSION['checkout_verified_mobile'],
                    $_SESSION['checkout_verified_at'],
                    $_SESSION['sales_referral_marketer_id'],
                    $_SESSION['sales_referral_code'],
                    $_SESSION['sales_referral_at'],
                    $_SESSION['marketer_order_context'],
                    $_SESSION['marketer_order_customer_id'],
                    $_SESSION['marketer_order_mobile']
                );

                $paymentUrl = '/payment?order=' . urlencode($orderNumber);
                if (is_string($assistedPaymentToken) && $assistedPaymentToken !== '') {
                    $paymentUrl .= '&access=' . rawurlencode($assistedPaymentToken);
                }
                header('Location: ' . $paymentUrl);
                exit;
            } catch (RuntimeException $e) {
                if ($transactionStarted && $db->inTransaction()) $db->rollBack();
                $error = $e->getMessage();
            } catch (Throwable $e) {
                if ($transactionStarted && $db->inTransaction()) $db->rollBack();
                error_log('CHECKOUT COMMIT ERROR: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
                $error = 'خطایی در ثبت سفارش رخ داد. لطفاً دوباره تلاش کنید.';
            }
        }
    }
}

/* ═══════════════════════════════════════════════════════════
 * داده‌های سبد
 * ═══════════════════════════════════════════════════════════ */
// همیشه آرایه تعریف‌شده داشته باشیم؛ مخصوصاً هنگام بازگشت از پرداخت به ویرایش سفارش.
$items = [];
if ($editOrderId > 0) {
    $stmt = $db->prepare("
        SELECT oi.id, oi.qty, p.id AS product_id, p.code, p.name, p.slug,
               p.base_moq, p.base_price, p.is_active,
               (SELECT spec_value FROM product_specs WHERE product_id=p.id AND spec_key='واحد سفارش' LIMIT 1) AS unit_code,
               GREATEST(0,COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)+COALESCE(oi.qty_reserved,0)) AS stock,
               (SELECT image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_main DESC,pi.sort_order ASC LIMIT 1) AS img
        FROM order_items oi JOIN products p ON p.id=oi.product_id
        LEFT JOIN inventory inv ON inv.product_id=p.id
        WHERE oi.order_id=? AND oi.qty_cancelled=0 ORDER BY oi.id ASC
    ");
    $stmt->execute([$editOrderId]);
    // در مسیر ویرایش سفارش، برخلاف سبد عادی، نتیجه کوئری قبلاً fetch نمی‌شد.
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($userId > 0) {
    $stmt = $db->prepare("
        SELECT ci.id, ci.qty, p.id AS product_id, p.code, p.name, p.slug,
               p.base_moq, p.base_price, p.is_active,
               (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
               GREATEST(0, COALESCE(inv.qty_physical,0) - COALESCE(inv.reserved,0) - COALESCE(inv.unsellable,0)) AS stock,
               (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_main DESC, pi.sort_order ASC LIMIT 1) AS img
        FROM cart_items ci JOIN carts c ON c.id=ci.cart_id JOIN products p ON p.id=ci.product_id
        LEFT JOIN inventory inv ON inv.product_id=p.id
        WHERE c.user_id=? AND c.status='active' ORDER BY ci.added_at DESC
    ");
    $stmt->execute([$userId]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $guestCart = $_SESSION['guest_cart'] ?? [];
    if (!is_array($guestCart)) $guestCart = [];
    $guestCart = array_filter($guestCart, static fn($qty) => (int)$qty > 0);
    if ($guestCart) {
        $productIds = array_map('intval', array_keys($guestCart));
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));
        $stmt = $db->prepare("
            SELECT p.id, p.id AS product_id, p.code, p.name, p.slug,
                   p.base_moq, p.base_price, p.is_active,
                   (SELECT spec_value FROM product_specs WHERE product_id=p.id AND spec_key='واحد سفارش' LIMIT 1) AS unit_code,
                   GREATEST(0,COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)) AS stock,
                   (SELECT image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_main DESC,pi.sort_order ASC LIMIT 1) AS img
            FROM products p
            LEFT JOIN inventory inv ON inv.product_id=p.id
            WHERE p.id IN ($placeholders)
            ORDER BY p.id DESC
        ");
        $stmt->execute($productIds);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items as &$guestItem) {
            $guestItem['qty'] = (int)($guestCart[(string)$guestItem['product_id']] ?? $guestCart[(int)$guestItem['product_id']] ?? 0);
        }
        unset($guestItem);
    } else {
        $items = [];
    }
}

/* ─── محاسبه قیمت + تعریف همه فیلدهای مشتق ─── */
$totalBase = 0;
$totalFinal = 0;
$totalDiscount = 0;
$unitCounts = [];

foreach ($items as &$it) {
    $qty = (int)$it['qty'];
    $pricing = PricingService::calculate($db, (int)$it['product_id'], $qty, $userGroup);

    $it['base_price']       = $pricing['base_price'];
    $it['unit_price']       = $pricing['unit_price'];
    $it['discount_amount']  = $pricing['discount_amount'];
    $it['discount_percent'] = $pricing['discount_percent'];
    $it['discount_source']  = $pricing['discount_source'];
    $it['customer_message'] = $pricing['customer_message'];
    $it['unit_label']       = unit_label($it['unit_code'] ?? 'جفتی');
    $it['line_total']       = $pricing['line_total'];
    $it['line_discount']    = $pricing['discount_amount'];
    $it['next_tier']        = null;

    if ($pricing['discount_source'] !== 'group') {
        $tiers = PricingService::getTiers($db, (int)$it['product_id']);
        foreach ($tiers as $t) {
            if ($t['min_qty'] > $qty) {
                $it['next_tier'] = [
                    'min_qty'          => $t['min_qty'],
                    'discount_percent' => $t['discount_percent'],
                    'price'            => PricingService::roundPrice((int)round($pricing['base_price'] * (1 - $t['discount_percent'] / 100)))
                ];
                break;
            }
        }
    }

    $unitCounts[$it['unit_label']] = ($unitCounts[$it['unit_label']] ?? 0) + $qty;
    $totalBase     += $pricing['base_line_total'];
    $totalFinal    += $pricing['line_total'];
    $totalDiscount += $pricing['discount_amount'];
}
unset($it);

$totalQtyText = [];
foreach ($unitCounts as $u => $c) $totalQtyText[] = $numFa($c) . ' ' . $u;
$totalQtyDisplay = $totalQtyText ? implode(' + ', $totalQtyText) : '۰';

/* ─── بررسی issue ─── */
$hasIssue = false;
foreach ($items as &$it) {
    $qty   = (int)$it['qty'];
    $moq   = max(1, (int)$it['base_moq']);
    $stock = (int)$it['stock'];
    $unit  = $it['unit_label'];
    $it['issue'] = null;

    if (!(int)$it['is_active']) {
        $it['issue'] = 'این محصول دیگر فعال نیست.';
        $hasIssue = true;
    } elseif ($it['unit_price'] <= 0) {
        $it['issue'] = 'قیمت این محصول مشخص نشده است.';
        $hasIssue = true;
    } elseif ($qty < $moq) {
        $it['issue'] = 'حداقل سفارش ' . $numFa($moq) . ' ' . $unit . ' است.';
        $hasIssue = true;
    } elseif ($stock < $qty) {
        $it['issue'] = 'موجودی فقط ' . $numFa($stock) . ' ' . $unit . ' است.';
        $hasIssue = true;
    }
}
unset($it);

if ($userId > 0) {
    $pairQty = PricingService::getPairQtyByUser($db, $userId);
} else {
    $pairQty = 0;
    foreach ($items as $pairItem) {
        $rawUnit = (string)($pairItem['unit_code'] ?? 'جفتی');
        if (!str_contains($rawUnit, 'جین') && !str_contains($rawUnit, 'بسته')) {
            $pairQty += (int)$pairItem['qty'];
        }
    }
}
$pairViolated = PricingService::violatesPairMinimum($pairQty);
$cartMinimumIssue = null;
if ($pairViolated) {
    $minPairs = PricingService::CART_MIN_PAIR_QTY;
    $needed   = $minPairs - $pairQty;
    $cartMinimumIssue = 'حداقل خرید محصولات جفتی ' . $numFa($minPairs) . ' جفت است. فقط ' . $numFa($needed) . ' جفت دیگر اضافه کنید.';
    $hasIssue = true;
}

/* ═══════════════════════════════════════════════════════════
 * آدرس + گزینه‌های ارسال
 * ═══════════════════════════════════════════════════════════ */
$addresses = $isGuestCheckout ? [] : AddressService::list($userId);
$selectedAddressId = (int)($_SESSION['checkout_address_id'] ?? 0);
$selectedAddress   = $selectedAddressId > 0 && !$isGuestCheckout ? AddressService::get($userId, $selectedAddressId) : null;
if (!$selectedAddress && !empty($_SESSION['guest_checkout_address']) && is_array($_SESSION['guest_checkout_address'])) {
    $selectedAddress = $_SESSION['guest_checkout_address'];
    $selectedAddressId = 0;
}

// On the first visit to edit mode, show the address snapshot saved on this order,
// not an unrelated address left in the customer's checkout session.
if ($editOrderId > 0 && $editOrder && (int)($_SESSION['edit_order_address_changed'] ?? 0) !== $editOrderId) {
    $selectedAddress = null;
    $selectedAddressId = 0;
    foreach ($addresses as $candidate) {
        if (
            (string)$candidate['province'] === (string)$editOrder['shipping_province']
            && (string)$candidate['city'] === (string)$editOrder['shipping_city']
            && trim((string)$candidate['address']) === trim((string)$editOrder['shipping_address'])
        ) {
            $selectedAddress = $candidate;
            $selectedAddressId = (int)$candidate['id'];
            $_SESSION['checkout_address_id'] = $selectedAddressId;
            break;
        }
    }
    if (!$selectedAddress && trim((string)($editOrder['shipping_address'] ?? '')) !== '') {
        $selectedAddress = [
            'id' => 0,
            'label' => 'آدرس ثبت‌شده سفارش',
            'province' => (string)$editOrder['shipping_province'],
            'city' => (string)$editOrder['shipping_city'],
            'address' => (string)$editOrder['shipping_address'],
            'postal_code' => (string)($editOrder['shipping_postal'] ?? ''),
            'receiver_name' => (string)($editOrder['shipping_name'] ?? ''),
            'receiver_mobile' => (string)($editOrder['shipping_mobile'] ?? ''),
        ];
    }
}

if (!$selectedAddress && !empty($addresses)) {
    foreach ($addresses as $a) {
        if (!empty($a['is_default'])) {
            $selectedAddress = $a;
            $selectedAddressId = (int)$a['id'];
            break;
        }
    }
    if (!$selectedAddress) {
        $selectedAddress = $addresses[0];
        $selectedAddressId = (int)$addresses[0]['id'];
    }
    $_SESSION['checkout_address_id'] = $selectedAddressId;
}

/* Keep the submitted address draft separate from the validated shipping address. */
$addressFormFailed = $_SERVER['REQUEST_METHOD'] === 'POST' && $do === 'add_address' && $error !== '';
$addressFormProvince = $addressFormFailed
    ? (is_string($_POST['province'] ?? null) ? trim($_POST['province']) : '')
    : (string)($selectedAddress['province'] ?? '');
$addressFormCity = $addressFormFailed
    ? (is_string($_POST['city'] ?? null) ? trim($_POST['city']) : '')
    : (string)($selectedAddress['city'] ?? '');
$addressFormCities = $provincesList[$addressFormProvince] ?? [];
if (!in_array($addressFormCity, $addressFormCities, true)) {
    $addressFormCity = '';
}

$addressReady = !$addressFormFailed && empty($_SESSION[$addressPendingKey]) && $selectedAddress
    && $validateDeliveryAddress($selectedAddress) === '';
$shippingOptions = [];
$selectedMethod  = $_SESSION['checkout_shipping']['method'] ?? '';
$selectedSlot    = $_SESSION['checkout_shipping']['slot']   ?? '';
$shippingFee     = (int)($_SESSION['checkout_shipping']['fee'] ?? 0);
$shippingFeeInvalid = false;
if ($editOrderId > 0 && $editOrder) {
    $shippingFee = max(0, (int)($editOrder['shipment_fee_estimate'] ?? 0));
    $selectedMethod = (string)$editOrder['shipping_method'];
}

if ($addressReady && !$hasIssue && $items) {
    $weightInfo = ShippingService::calculateCartWeight($db, $items);
    $unitCountsNorm = [];
    foreach ($items as $item) {
        $raw = (string)($item['unit_code'] ?? 'جفتی');
        $key = str_contains($raw, 'جین') ? 'جین' : (str_contains($raw, 'بسته') ? 'بسته' : 'جفتی');
        $unitCountsNorm[$key] = ($unitCountsNorm[$key] ?? 0) + (int)$item['qty'];
    }
    $shippingOptions = ShippingService::getOptions(
        $db,
        (string)$selectedAddress['province'],
        (string)($selectedAddress['city'] ?? ''),
        (int)$weightInfo['pairs'],
        (int)$weightInfo['grams'],
        (int)$totalFinal,
        $unitCountsNorm
    );

    if (!empty($shippingOptions['methods'])) {
        // Keep the previous method only if it is still valid for the new destination;
        // always use its freshly calculated fee, never the old order/session fee.
        if ($selectedMethod === '' || !isset($shippingOptions['methods'][$selectedMethod])) {
            $selectedMethod = isset($shippingOptions['methods']['post']) ? 'post' : (string)array_key_first($shippingOptions['methods']);
        }
        $selectedShippingOption = $shippingOptions['methods'][$selectedMethod];
        $shippingFee = max(0, (int)($selectedShippingOption['fee'] ?? 0));
        $selectedCalcMode = strtolower(trim((string)($selectedShippingOption['calc']['calc_mode'] ?? '')));
        $shippingFeeInvalid = false; // هزینه حمل در مقصد تسویه می‌شود؛ نبود برآورد مانع ثبت سفارش نیست.
    }
}

$grandTotal = $totalFinal + (($addressReady && $selectedMethod === 'post') ? $shippingFee : 0); // پست پیش‌پرداخت؛ سایر روش‌ها پس‌کرایه
$freeShippingProgress = null;
if ($selectedAddress && $selectedMethod !== '' && strtolower((string)($selectedShippingOption['calc']['calc_mode'] ?? '')) !== 'free') {
    try {
        $progressStmt = $db->query("SELECT threshold, methods_json FROM shipping_free_rules WHERE is_active=1 AND rule_type='amount' ORDER BY threshold ASC, sort_order ASC");
        foreach ($progressStmt->fetchAll(PDO::FETCH_ASSOC) as $rule) {
            $ruleMethods = json_decode((string)($rule['methods_json'] ?? '["all"]'), true);
            if (!is_array($ruleMethods)) $ruleMethods = ['all'];
            $threshold = max(0, (int)$rule['threshold']);
            if ($threshold > $totalFinal && (in_array('all', $ruleMethods, true) || in_array($selectedMethod, $ruleMethods, true))) {
                $freeShippingProgress = [
                    'threshold' => $threshold,
                    'remaining' => $threshold - $totalFinal,
                    'percent' => $threshold > 0 ? min(100, (int)floor(($totalFinal / $threshold) * 100)) : 0
                ];
                break;
            }
        }
    } catch (Throwable $ignored) {
        $freeShippingProgress = null;
    }
}

$pageTitle = $editOrderId > 0 ? 'ویرایش سفارش | رابطی' : 'سبد سفارش و پرداخت | رابطی';
ob_start();
?>

<?php if (isset($_GET['expired_order']) && $_GET['expired_order'] === '1'): ?>
    <div class="form-alert success" style="display:block; margin:16px; background:#ecfdf5; padding:12px; border-radius:8px; color:#065f46;">
        مهلت پرداخت سفارش قبلی تمام شده است؛ اقلام فعال آن به سبد خرید بازگردانده شده‌اند. موجودی باید دوباره بررسی شود.
    </div>
<?php endif; ?>

<?php if (isset($_GET['order_cancelled']) && $_GET['order_cancelled'] === '1'): ?>
    <div class="form-alert success" style="display:block; margin:16px; background:#ecfdf5; padding:12px; border-radius:8px; color:#065f46;">
        سفارش لغو شد و رزرو موجودی آزاد گردید. اقلام سفارش به سبد خرید بازنگشته‌اند.
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="form-alert error" style="display:block; margin:16px; background:#fee2e2; padding:12px; border-radius:8px; color:#991b1b;">
        ⚠️ <?= $h($error) ?>
    </div>
<?php endif; ?>

<?php if (!empty($_SESSION['cart_bulk_error'])): ?>
    <div class="form-alert error cart-bulk-feedback-error" role="alert">
        ⚠️ <?= $h($_SESSION['cart_bulk_error']) ?>
    </div>
    <?php unset($_SESSION['cart_bulk_error']); ?>
<?php endif; ?>

<?php if (isset($_GET['cart_updated']) && is_string($_GET['cart_updated']) && in_array($_GET['cart_updated'], ['selected', 'all'], true)): ?>
    <div class="form-alert success cart-bulk-feedback" role="status">
        <?php if ($editOrderId > 0): ?>
            <?= $_GET['cart_updated'] === 'all'
                ? 'همه اقلام سفارش حذف شدند؛ خود سفارش و فاکتور قبلی حفظ شده‌اند.'
                : 'اقلام انتخاب‌شده از سفارش حذف شدند و رزرو موجودی آن‌ها آزاد شد.' ?>
        <?php else: ?>
            <?= $_GET['cart_updated'] === 'all'
                ? 'سبد خرید با موفقیت خالی شد.'
                : 'محصولات انتخاب‌شده از سبد خرید حذف شدند.' ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (!$items): ?>
    <div class="empty-state" style="text-align:center; padding:80px 20px;">
        <div style="font-size:56px;">🛒</div>
        <?php if ($editOrderId > 0): ?>
            <h2>اقلام این سفارش حذف شده‌اند</h2>
            <p class="muted" style="color:#6b7280;">برای حفظ سفارش و فاکتور قبلی، از این صفحه سفارش جدید ساخته نمی‌شود.</p>
            <a href="/account-orders" class="btn btn-primary" style="margin-top:16px;">بازگشت به سفارش‌ها</a>
        <?php else: ?>
            <h2>سبد سفارش شما خالی است</h2>
            <p class="muted" style="color:#6b7280;">از محصولات ما دیدن کنید.</p>
            <a href="/products" class="btn btn-primary" style="margin-top:16px;">مشاهده محصولات</a>
        <?php endif; ?>
    </div>
<?php else: ?>

    <nav class="checkout-progress-nav" aria-label="مراحل ثبت سفارش">
        <a class="checkout-progress-nav__step" href="#cart-review">
            <span class="checkout-progress-nav__number" aria-hidden="true">۱</span>
            <span>بررسی کالاها</span>
        </a>
        <span class="checkout-progress-nav__connector" aria-hidden="true"></span>
        <a class="checkout-progress-nav__step" href="#shipping">
            <span class="checkout-progress-nav__number" aria-hidden="true">۲</span>
            <span>آدرس و ارسال</span>
        </a>
        <span class="checkout-progress-nav__connector" aria-hidden="true"></span>
        <a class="checkout-progress-nav__step" href="#summary">
            <span class="checkout-progress-nav__number" aria-hidden="true">۳</span>
            <span>جمع‌بندی و ثبت</span>
        </a>
    </nav>

    <div class="cart-merged-container">

        <!-- ═══════ ستون راست ═══════ -->
        <div class="cart-merged-main">

            <div class="cart-section-header" id="cart-review">
                <div class="cart-section-heading">
                    <h2><?= $editOrderId > 0 ? 'ویرایش سفارش شماره ' . $h($editOrder['order_number']) : 'سبد سفارش' ?></h2>
                    <span class="cart-qty-badge" id="cart-qty-badge"><?= $h($totalQtyDisplay) ?></span>
                </div>

                <form method="post" action="/cart" class="cart-bulk-actions" id="cartBulkActionsForm"
                    data-clear-message="<?= $h($editOrderId > 0 ? 'تمام اقلام این سفارش حذف شوند؟ خود سفارش و فاکتور قبلی حذف نخواهند شد.' : 'تمام محصولات از سبد خرید حذف شوند؟') ?>">
                    <?= csrf_field() ?>
                    <?php if ($editOrderId > 0): ?><input type="hidden" name="edit_order_id" value="<?= $editOrderId ?>"><?php endif; ?>
                    <label class="cart-select-all" for="cartSelectAll">
                        <input type="checkbox" id="cartSelectAll" aria-label="انتخاب همه محصولات">
                        <span>انتخاب همه</span>
                    </label>
                    <span class="cart-selected-count" id="cart-selected-count" aria-live="polite">۰ انتخاب شده</span>
                    <button type="submit" name="do" value="remove_selected" class="cart-bulk-delete" disabled>
                        🗑 حذف انتخاب‌شده‌ها
                    </button>
                    <button type="submit" name="do" value="clear_cart" class="cart-clear-all">
                        <?= $editOrderId > 0 ? 'حذف همه اقلام' : 'خالی کردن سبد' ?>
                    </button>
                </form>
            </div>

            <!-- ─── اقلام سبد ─── -->
            <?php foreach ($items as $it): ?>
                <?php
                $qty             = (int)$it['qty'];
                $moq             = max(1, (int)$it['base_moq']);
                $stock           = (int)$it['stock'];
                $unit            = $it['unit_label'];
                $unitPrice       = $it['unit_price'];
                $basePrice       = $it['base_price'];
                $lineTotal       = (float)$it['line_total'];
                $lineDiscount    = (float)$it['line_discount'];
                $nextTier        = $it['next_tier'];
                $hasNextTier     = is_array($nextTier) && isset($nextTier['min_qty']);
                $remainingToNext = $hasNextTier ? max(0, (int)$nextTier['min_qty'] - $qty) : 0;
                ?>
                <article class="cart-item" data-cart-item="<?= (int)$it['id'] ?>"
                    data-qty="<?= $qty ?>"
                    data-unit-label="<?= $h($unit) ?>"
                    data-line-total="<?= (float)$lineTotal ?>"
                    data-line-discount="<?= (float)$lineDiscount ?>"
                    data-unit-price="<?= (float)$unitPrice ?>"
                    data-base-unit-price="<?= (float)$basePrice ?>"
                    data-discount-percent="<?= (float)$it['discount_percent'] ?>"
                    data-discount-source="<?= $h((string)$it['discount_source']) ?>">
                    <a href="/product/<?= $h($it['slug']) ?>" class="cart-item-img">
                        <?php if (!empty($it['img'])): ?>
                            <img src="<?= $h($it['img']) ?>" alt="<?= $h($it['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <span>🧦</span>
                        <?php endif; ?>
                    </a>

                    <div class="cart-item-info">
                        <h3><a href="/product/<?= $h($it['slug']) ?>"><?= $h($it['name']) ?></a></h3>

                        <span class="card-attr">
                            کد <?= $h($it['code']) ?> · حداقل <?= $numFa($moq) ?> <?= $h($unit) ?>
                        </span>

                        <div class="cart-item-price">
                            <?php if ($unitPrice > 0): ?>
                                <b data-unit-price-display><?= $moneyFa((float)$unitPrice) ?></b>
                                <?php if ($it['discount_percent'] > 0): ?>
                                    <small style="display:block;margin-top:4px;color:#27ae60;">
                                        <?= $numFa((float)$it['discount_percent']) ?>٪
                                        <?= $it['discount_source'] === 'group' ? 'تخفیف سطح' : 'تخفیف پلکانی' ?>
                                        اعمال شد
                                    </small>
                                <?php else: ?>
                                    <small>قیمت همکاری</small>
                                <?php endif; ?>
                            <?php else: ?>
                                <b class="cart-no-price">قیمت نیاز به استعلام دارد</b>
                            <?php endif; ?>
                        </div>

                        <?php if ($basePrice > 0 && $unitPrice > 0 && $unitPrice < $basePrice): ?>
                            <div style="font-size:.78rem;margin-top:4px;opacity:.75;">
                                قیمت پایه: <span style="text-decoration:line-through;"><?= $moneyFa((float)$basePrice) ?></span>
                            </div>
                        <?php endif; ?>

                        <span class="stock <?= $stock >= $qty ? 'in' : 'out' ?>">
                            <?= $stock >= $qty ? '● موجود در انبار' : '⚠ موجودی انبار فقط ' . $numFa($stock) . ' ' . $h($unit) ?>
                        </span>

                        <?php if ($hasNextTier && $remainingToNext > 0 && $it['discount_source'] !== 'group'): ?>
                            <div class="cart-tier-hint" style="margin-top:8px;font-size:.78rem;line-height:1.8;">
                                فقط <strong><?= $numFa($remainingToNext) ?></strong> <?= $h($unit) ?> دیگر اضافه کنید تا
                                قیمت هر <?= $h($unit) ?> به <strong><?= $moneyFa((float)$nextTier['price']) ?></strong> برسد.
                            </div>
                        <?php elseif ($it['discount_percent'] > 0): ?>
                            <div class="cart-tier-hint" style="margin-top:8px;font-size:.78rem;">
                                🎉 تخفیف <strong><?= $numFa((float)$it['discount_percent']) ?>٪</strong>
                                برای این تعداد فعال است.
                            </div>
                        <?php endif; ?>

                        <?php if ($it['issue']): ?>
                            <div class="cart-item-warn" style="display:block;">⚠️ <?= $h($it['issue']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="cart-item-side">
                        <div class="cart-item-controls">
                            <div class="stepper"
                                data-item="<?= (int)$it['id'] ?>"
                                data-min="<?= $moq ?>"
                                data-max="<?= $editOrderId > 0 ? $stock : max($stock, $moq) ?>"
                                data-unit="<?= $h($unit) ?>">
                                <button type="button" class="step plus" aria-label="افزایش تعداد">+</button>
                                <input type="text" inputmode="numeric" class="step-num step-input" value="<?= $numFa($qty) ?>" aria-label="تعداد">
                                <button type="button" class="step minus" aria-label="کاهش تعداد">−</button>
                            </div>

                            <form method="post" class="cart-remove-form" onsubmit="return confirm('این قلم حذف شود؟');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="do" value="remove">
                                <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                                <?php if ($editOrderId > 0): ?><input type="hidden" name="edit_order_id" value="<?= $editOrderId ?>"><?php endif; ?>
                                <button type="submit" class="cart-remove">🗑 حذف</button>
                            </form>

                            <label class="cart-item-select" title="انتخاب برای حذف گروهی">
                                <input type="checkbox" class="cart-select-item" form="cartBulkActionsForm"
                                    name="selected_item_ids[]" value="<?= (int)$it['id'] ?>"
                                    aria-label="انتخاب <?= $h($it['name']) ?> برای حذف گروهی">
                            </label>
                        </div>

                        <div class="cart-line-total">
                            <small>جمع</small>
                            <b data-line-total-display><?= $moneyFa($lineTotal) ?></b>
                            <small data-line-discount-display style="display:block;visibility:<?= $lineDiscount > 0 ? 'visible' : 'hidden' ?>;min-height:16px;margin-top:3px;">
                                <?= $lineDiscount > 0 ? $moneyFa($lineDiscount) . ' صرفه‌جویی' : '۰' ?>
                            </small>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>

            <!-- ─── اطلاعات ارسال ─── -->
            <div class="cart-section-box" id="shipping">
                <h3 class="cart-section-title">اطلاعات ارسال</h3>
                <?php if ($editOrderId > 0): ?><p class="muted">با تغییر آدرس یا اقلام، هزینه ارسال بر اساس مقصد و وزن سفارش دوباره محاسبه می‌شود.</p><?php endif; ?>

                <?php if ($selectedAddress): ?>
                    <div class="selected-address-display address-current-card">
                        <div class="address-current-icon" aria-hidden="true">📍</div>
                        <div class="address-current-content">
                            <div class="address-current-heading">
                                <strong><?= $h($selectedAddress['label']) ?></strong>
                                <span class="address-current-badge">آدرس انتخاب‌شده</span>
                            </div>
                            <p><?= $h($selectedAddress['province']) ?>، <?= $h($selectedAddress['city']) ?> — <?= $h($selectedAddress['address']) ?></p>
                            <?php if (!empty($selectedAddress['postal_code'])): ?><small>کد پستی: <?= $h($selectedAddress['postal_code']) ?></small><?php endif; ?>
                        </div>
                        <button type="button" class="address-change-button" data-address-dialog-open>
                            <span aria-hidden="true">⌖</span> تغییر آدرس
                        </button>
                    </div>

                    <dialog class="address-picker-dialog" id="addressPickerDialog" aria-labelledby="addressPickerTitle">
                        <div class="address-picker-head">
                            <div>
                                <span class="address-picker-eyebrow">RABETI · DELIVERY</span>
                                <h3 id="addressPickerTitle">انتخاب آدرس ارسال</h3>
                                <p>آدرسی را که سفارش باید به آن ارسال شود انتخاب کنید.</p>
                            </div>
                            <button type="button" class="address-picker-close" data-address-dialog-close aria-label="بستن">×</button>
                        </div>
                        <div class="address-picker-list">
                            <?php foreach ($addresses as $a): ?>
                                <form method="post" class="address-picker-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="do" value="pick_address">
                                    <?php if ($editOrderId > 0): ?><input type="hidden" name="edit_order_id" value="<?= $editOrderId ?>"><?php endif; ?>
                                    <input type="hidden" name="address_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="address-picker-option <?= (int)$a['id'] === (int)$selectedAddressId ? 'is-selected' : '' ?>">
                                        <span class="address-picker-pin" aria-hidden="true">⌖</span>
                                        <span class="address-picker-copy">
                                            <strong><?= $h($a['label']) ?></strong>
                                            <span><?= $h($a['province']) ?>، <?= $h($a['city']) ?></span>
                                            <small><?= $h($a['address']) ?></small>
                                        </span>
                                        <span class="address-picker-check" aria-hidden="true"><?= (int)$a['id'] === (int)$selectedAddressId ? '✓' : '' ?></span>
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                        <div class="address-picker-footer">
                            <button type="button" class="address-picker-add" data-address-add>＋ افزودن آدرس جدید</button>
                            <button type="button" class="address-picker-cancel" data-address-dialog-close>بازگشت</button>
                        </div>
                    </dialog>
                <?php endif; ?>

                <details id="new-address" <?= (!$addressReady) ? 'open' : '' ?> class="addr-new-details">
                    <summary><?= $selectedAddress ? ($isGuestCheckout ? 'ویرایش اطلاعات ارسال' : '+ افزودن آدرس جدید') : 'ثبت اطلاعات ارسال' ?></summary>
                    <form method="post" class="co-form" id="addrForm" style="margin-top:12px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="do" value="add_address">
                        <?php if ($editOrderId > 0): ?><input type="hidden" name="edit_order_id" value="<?= $editOrderId ?>"><?php endif; ?>

                        <div class="form-row">
                            <div class="form-field">
                                <label>نام / فروشگاه *</label>
                                <input type="text" name="label" required value="<?= $h($_POST['label'] ?? ($selectedAddress['label'] ?? '')) ?>">
                            </div>
                            <div class="form-field">
                                <label>موبایل گیرنده *</label>
                                <input type="tel" name="receiver_mobile" dir="ltr" required inputmode="tel" placeholder="09xxxxxxxxx" value="<?= $h($_POST['receiver_mobile'] ?? ($selectedAddress['receiver_mobile'] ?? '')) ?>">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-field">
                                <label>استان *</label>
                                <select name="province" id="provinceSelect" required>
                                    <option value="">— انتخاب —</option>
                                    <?php foreach ($provincesList as $pn => $cities): ?>
                                        <option value="<?= $h($pn) ?>" data-cities="<?= $h(implode('|', $cities)) ?>" <?= $addressFormProvince === (string)$pn ? 'selected' : '' ?>><?= $h($pn) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-field">
                                <label>شهر *</label>
                                <select name="city" id="citySelect" required <?= $addressFormCities ? '' : 'disabled' ?>>
                                    <option value=""><?= $addressFormCities ? '— انتخاب —' : '— ابتدا استان —' ?></option>
                                    <?php foreach ($addressFormCities as $cityOption): ?>
                                        <option value="<?= $h($cityOption) ?>" <?= $addressFormCity === $cityOption ? 'selected' : '' ?>><?= $h($cityOption) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-field">
                                <label>نشانی کامل *</label>
                                <textarea name="address" rows="2" required placeholder="خیابان، کوچه، پلاک..."><?= $h($_POST['address'] ?? ($selectedAddress['address'] ?? '')) ?></textarea>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-field">
                                <label>کد پستی *</label>
                                <input type="text" name="postal_code" dir="ltr" required inputmode="numeric" maxlength="10" placeholder="۱۰ رقم" value="<?= $h($_POST['postal_code'] ?? ($selectedAddress['postal_code'] ?? '')) ?>">
                            </div>
                            <div class="form-field">
                                <label>پلاک / واحد</label>
                                <div style="display:flex; gap:6px;">
                                    <input type="text" name="plate_no" dir="ltr" placeholder="پلاک" value="<?= $h($_POST['plate_no'] ?? ($selectedAddress['plate_no'] ?? '')) ?>">
                                    <input type="text" name="unit_no" dir="ltr" placeholder="واحد" value="<?= $h($_POST['unit_no'] ?? ($selectedAddress['unit_no'] ?? '')) ?>">
                                </div>
                            </div>
                        </div>

                        <div class="address-form-actions" style="display:flex;align-items:center;justify-content:center;gap:16px;flex-wrap:wrap;">
                            <label class="address-default-option"><input type="checkbox" name="is_default" <?= (!$addressFormFailed || isset($_POST['is_default'])) ? 'checked' : '' ?>> پیش‌فرض</label>
                            <button type="submit" class="btn btn-primary"><?= $isGuestCheckout ? 'ثبت اطلاعات ارسال' : 'ذخیره آدرس' ?></button>
                        </div>
                    </form>
                </details>
            </div>

            <!-- ─── روش پرداخت / ارسال ─── -->
            <?php if ($addressReady && !empty($shippingOptions['methods'])): ?>
                <div class="cart-section-box">
                    <h3 class="cart-section-title">روش دریافت و هزینه حمل</h3>
                    <div class="payment-options">
                        <?php foreach ($shippingOptions['methods'] as $mKey => $m):
                            $isActive    = ($selectedMethod === $mKey);
                            $feeAmount   = (int)$m['fee'];
                            $isFreeReal  = ((int)$m['fee'] === 0 && strtolower((string)($m['calc']['calc_mode'] ?? '')) === 'free');
                            $isPost = ($mKey === 'post'); // پست طبق جدول پلکانی، پیش‌پرداخت می‌شود.
                            $isPickup = ($mKey === 'in_person' || strtolower((string)($m['calc']['calc_mode'] ?? '')) === 'pickup');
                        ?>
                            <label class="payment-card <?= $isActive ? 'active' : '' ?>">
                                <input type="radio" name="shipping_method_ui" value="<?= $h($mKey) ?>"
                                    data-fee="<?= (int)$m['fee'] ?>"
                                    data-calc-mode="<?= $h((string)($m['calc']['calc_mode'] ?? '')) ?>"
                                    data-has-days="<?= !empty($m['days']) ? '1' : '0' ?>"
                                    <?= $isActive ? 'checked' : '' ?>>
                                <div class="payment-info">
                                    <strong>
                                        <?= $h($m['label']) ?>
                                        <span data-fee-label>
                                            <?php if ($isFreeReal): ?>
                                                <span style="color:#166534;">— رایگان 🎁</span>
                                            <?php elseif ($isPickup): ?>
                                                <span style="color:#64748b;">— بدون هزینه حمل</span>
                                            <?php elseif ($isPost): ?>
                                                <span>— <?= $moneyFa($feeAmount) ?> · پرداخت آنلاین</span>
                                            <?php elseif ($feeAmount > 0): ?>
                                                <span class="pay-on-delivery-badge">پس‌کرایه · برآورد <?= $moneyFa($feeAmount) ?></span>
                                            <?php else: ?>
                                                <span class="pay-on-delivery-badge">پس‌کرایه · طبق تعرفه شرکت حمل</span>
                                            <?php endif; ?>
                                        </span>
                                    </strong>
                                    <span><?= !empty($m['days']) ? 'انتخاب تاریخ و بازه' : $h($m['estimate'] ?? '—') ?></span>
                                </div>
                            </label>

                            <?php if (!empty($m['days'])): ?>
                                <div class="ship-days-box" data-method="<?= $h($mKey) ?>" style="display:<?= $isActive ? 'block' : 'none' ?>; margin:12px 0 16px;">
                                    <div class="days-grid">
                                        <?php foreach ($m['days'] as $dayIdx => $day): ?>
                                            <div class="day-col" data-day-idx="<?= $dayIdx ?>">
                                                <div class="day-title"><?= $h($day['label']) ?></div>
                                                <div class="day-slots">
                                                    <?php foreach ($day['slots'] as $slot): ?>
                                                        <label class="slot-chip <?= !$slot['available'] ? 'is-full' : '' ?>">
                                                            <input type="radio" name="shipping_slot_ui" value="<?= $h($slot['id']) ?>"
                                                                <?= !$slot['available'] ? 'disabled' : '' ?>
                                                                <?= ($selectedSlot === $slot['id']) ? 'checked' : '' ?>>
                                                            <span><?= $h($slot['label']) ?></span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

        </div>

        <!-- ═══════ ستون چپ (Sticky) ═══════ -->
        <div class="cart-merged-sidebar" id="summary">
            <div class="summary-card">
                <h3>خلاصه سفارش</h3>

                <div class="summary-row">
                    <span>جمع کالاها</span>
                    <span id="summary-total-items"><?= $moneyFa($totalFinal) ?></span>
                </div>

                <div class="summary-row" id="summary-discount-row"
                    style="color:#16a34a;display:flex;visibility:<?= $totalDiscount > 0 ? 'visible' : 'hidden' ?>;min-height:24px;">
                    <span>تخفیف شما</span>
                    <span id="summary-total-discount"><?= $moneyFa($totalDiscount) ?></span>
                </div>

                <div class="summary-row">
                    <span>هزینه حمل</span>
                    <span id="shipping-fee-display">
                        <?php if (!$addressReady): ?>
                            پس از ثبت نشانی مشخص می‌شود
                        <?php elseif ($selectedMethod === ''): ?>
                            روش دریافت را انتخاب کنید
                        <?php elseif (strtolower((string)($selectedShippingOption['calc']['calc_mode'] ?? '')) === 'free'): ?>
                            <span style="color:#166534;">رایگان</span>
                        <?php elseif ($selectedMethod === 'in_person'): ?>
                            بدون هزینه حمل
                        <?php elseif ($selectedMethod === 'post'): ?>
                            <?= $moneyFa($shippingFee) ?> · پرداخت آنلاین
                        <?php elseif ($shippingFee > 0): ?>
                            <span class="pay-on-delivery-badge">پس‌کرایه؛ برآورد <?= $moneyFa($shippingFee) ?>، پرداخت هنگام دریافت مرسوله</span>
                        <?php else: ?>
                            <span class="pay-on-delivery-badge">پس‌کرایه؛ مبلغ نهایی طبق تعرفه شرکت حمل</span>
                        <?php endif; ?>
                    </span>
                </div>

                <div class="free-shipping-progress" id="free-shipping-progress" style="display:block;visibility:<?= $freeShippingProgress ? 'visible' : 'hidden' ?>;min-height:32px;">
                    <div class="free-shipping-progress__text" id="free-shipping-progress-text"><?php if ($freeShippingProgress): ?>فقط <strong><?= $moneyFa($freeShippingProgress['remaining']) ?></strong> تا فعال‌شدن ارسال رایگان<?php endif; ?></div>
                    <div class="free-shipping-progress__track"><span id="free-shipping-progress-bar" style="width:<?= (int)($freeShippingProgress['percent'] ?? 0) ?>%"></span></div>
                </div>

                <div class="summary-divider"></div>

                <div class="summary-total">
                    <span>مبلغ قابل پرداخت</span>
                    <strong id="grand-total-display"><?= $moneyFa($grandTotal) ?></strong>
                </div>

                <?php
                $itemIssue = false;
                foreach ($items as $_it) {
                    if (!empty($_it['issue'])) {
                        $itemIssue = true;
                        break;
                    }
                }
                $hasNonPairIssue = $itemIssue || $shippingFeeInvalid;

                $alertMessage = '';
                $alertIsError = false;
                if ($shippingFeeInvalid) {
                    $alertMessage = 'تعرفه ارسال پستی برای این آدرس مشخص نیست. تنظیمات روش ارسال را بررسی کنید.';
                    $alertIsError = true;
                } elseif ($pairViolated) {
                    $alertMessage = $cartMinimumIssue;
                    $alertIsError = true;
                } elseif ($itemIssue) {
                    $alertMessage = 'برخی اقلام نیاز به اصلاح دارند.';
                    $alertIsError = true;
                }
                ?>

                <div class="form-alert error" id="cart-issue-alert"
                    data-has-non-pair-issue="<?= $hasNonPairIssue ? '1' : '0' ?>"
                    style="display:<?= $alertIsError ? 'block' : 'none' ?>; font-size:12px; margin-top:8px;">
                    ⚠️ <?= $h($alertMessage) ?>
                </div>

                <p id="address-checkout-warning" role="status" style="color:#991b1b;display:<?= $addressReady ? 'none' : 'block' ?>;">ابتدا اطلاعات ارسال را کامل، اصلاح و ذخیره کنید.</p>
                <form method="post" id="placeOrderForm" data-address-ready="<?= $addressReady ? '1' : '0' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="<?= $editOrderId > 0 ? 'save_edit_order' : 'place_order' ?>">
                    <?php if ($editOrderId > 0): ?><input type="hidden" name="edit_order_id" value="<?= $editOrderId ?>"><?php endif; ?>
                    <input type="hidden" name="address_id" id="input-address-id" value="<?= $selectedAddressId ?>">
                    <input type="hidden" name="shipping_method" id="input-shipping-method" value="<?= $h($selectedMethod) ?>">
                    <input type="hidden" name="shipping_slot" id="input-shipping-slot" value="<?= $h($selectedSlot) ?>">
                    <input type="hidden" name="shipping_fee" id="input-shipping-fee" value="<?= $shippingFee ?>">
                    <input type="hidden" name="receiver_name" value="<?= $h(!empty($selectedAddress['receiver_name']) ? $selectedAddress['receiver_name'] : ($selectedAddress['label'] ?? '')) ?>">
                    <input type="hidden" name="receiver_mobile" value="<?= $h($selectedAddress['receiver_mobile'] ?? '') ?>">
                    <button type="submit" class="checkout-btn" id="checkout-btn"
                        <?= ($alertIsError || !$addressReady || empty($shippingOptions['methods'])) ? 'disabled' : '' ?>>
                        <?= $editOrderId > 0 ? 'ثبت تغییرات همین سفارش' : 'ثبت نهایی سفارش' ?>
                    </button>
                </form>

                <?php if ($editOrderId === 0 && $requiresCheckoutOtp && !$checkoutOtpVerified): ?>
                    <dialog class="checkout-otp-dialog" id="checkoutOtpDialog" aria-labelledby="checkoutOtpTitle">
                        <div class="checkout-otp-card">
                            <button type="button" class="checkout-otp-close" id="checkoutOtpClose" aria-label="بستن">×</button>
                            <div class="checkout-otp-icon" aria-hidden="true">✓</div>
                            <h3 id="checkoutOtpTitle">تأیید شماره موبایل</h3>
                            <p class="checkout-otp-copy" id="checkoutOtpStatus">برای ادامه سفارش، شماره موبایل گیرنده را تأیید کنید.</p>
                            <strong class="checkout-otp-mobile" id="checkoutOtpMobile"></strong>
                            <label class="checkout-otp-label" for="checkoutOtpCode">کد تأیید پیامک‌شده</label>
                            <input id="checkoutOtpCode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="کد ۶ رقمی" dir="ltr">
                            <button type="button" class="checkout-otp-submit" id="checkoutOtpVerify">تأیید و ادامه به پرداخت</button>
                            <button type="button" class="checkout-otp-resend" id="checkoutOtpResend">ارسال مجدد کد</button>
                            <button type="button" class="checkout-otp-change" id="checkoutOtpChange">تغییر شماره موبایل</button>
                        </div>
                    </dialog>
                <?php endif; ?>

            </div>
        </div>

    </div>

    <script>
        /* ⭐ baseTotal و toFa در scope سراسری تا recomputeSummary به آن‌ها دسترسی داشته باشد */
        let baseTotal = <?= (int)$totalFinal ?>;
        window.toFa = n => Number(n).toLocaleString('fa-IR');

        (function() {
            'use strict';

            /* ─── انتخاب‌گر حرفه‌ای آدرس ─── */
            const addressDialog = document.getElementById('addressPickerDialog');
            const addressOpen = document.querySelector('[data-address-dialog-open]');
            if (addressDialog && addressOpen && typeof addressDialog.showModal === 'function') {
                addressOpen.addEventListener('click', () => addressDialog.showModal());
                addressDialog.querySelectorAll('[data-address-dialog-close]').forEach(button => {
                    button.addEventListener('click', () => addressDialog.close());
                });
                addressDialog.addEventListener('click', event => {
                    if (event.target === addressDialog) addressDialog.close();
                });
                const addAddressButton = addressDialog.querySelector('[data-address-add]');
                addAddressButton?.addEventListener('click', () => {
                    addressDialog.close();
                    const newAddress = document.getElementById('new-address');
                    if (newAddress) {
                        newAddress.open = true;
                        newAddress.scrollIntoView({
                            behavior: 'smooth',
                            block: 'center'
                        });
                    }
                });
            }

            /* ─── استان/شهر: حفظ انتخاب هنگام بازگشت از خطا ─── */
            const provSel = document.getElementById('provinceSelect');
            const citySel = document.getElementById('citySelect');
            if (provSel && citySel) {
                function populateAddressCities(selectedCity = '') {
                    const cities = (provSel.selectedOptions[0]?.dataset.cities || '').split('|').filter(Boolean);
                    citySel.replaceChildren(new Option(cities.length ? '— انتخاب —' : '— ابتدا استان —', ''));
                    cities.forEach(c => citySel.add(new Option(c, c)));
                    citySel.disabled = !cities.length;
                    citySel.value = cities.includes(selectedCity) ? selectedCity : '';
                }
                // Restore the server-rendered city, including after validation errors.
                populateAddressCities(citySel.value);
                // Only an actual province change clears the old city.
                provSel.addEventListener('change', () => populateAddressCities());
            }

            // Keep the address draft separate from the confirmed shipping address.
            const addrForm = document.getElementById('addrForm');
            const checkoutForm = document.getElementById('placeOrderForm');
            const checkoutButton = document.getElementById('checkout-btn');
            const addressWarning = document.getElementById('address-checkout-warning');
            const addressInitiallyReady = checkoutForm?.dataset.addressReady === '1';
            const addressSnapshot = () => addrForm ? JSON.stringify(Array.from(new FormData(addrForm).entries()).filter(([k]) => ['label', 'receiver_mobile', 'province', 'city', 'address', 'postal_code', 'plate_no', 'unit_no', 'is_default'].includes(k))) : '';
            const initialAddressSnapshot = addressSnapshot();
            window.checkoutAddressReady = () => addressInitiallyReady && addressSnapshot() === initialAddressSnapshot;

            function syncAddressGate() {
                const ready = window.checkoutAddressReady();
                if (addressWarning) addressWarning.style.display = ready ? 'none' : 'block';
                if (checkoutButton) {
                    const issue = document.getElementById('cart-issue-alert');
                    checkoutButton.disabled = !ready || !document.querySelector('input[name="shipping_method_ui"]:checked') || (issue && issue.style.display !== 'none') || checkoutButton.dataset.shippingInvalid === '1';
                }
            }
            if (addrForm) {
                const digits = v => String(v).trim().replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
                const mobile = addrForm.elements.receiver_mobile;
                const postal = addrForm.elements.postal_code;

                function validateFields() {
                    mobile.setCustomValidity(/^09[0-9]{9}$/.test(digits(mobile.value)) ? '' : 'شماره موبایل باید ۱۱ رقم و با 09 شروع شود.');
                    postal.setCustomValidity(/^[0-9]{10}$/.test(digits(postal.value)) ? '' : 'کد پستی باید ۱۰ رقم باشد.');
                    addrForm.elements.label.setCustomValidity(addrForm.elements.label.value.trim().length >= 3 ? '' : 'نام گیرنده یا فروشگاه را کامل وارد کنید.');
                    addrForm.elements.address.setCustomValidity(addrForm.elements.address.value.trim().length >= 10 ? '' : 'نشانی کامل را وارد کنید.');
                }
                const addressChanged = () => {
                    validateFields();
                    syncAddressGate();
                };
                addrForm.addEventListener('input', addressChanged);
                addrForm.addEventListener('change', addressChanged);
                addrForm.addEventListener('submit', event => {
                    validateFields();
                    if (!addrForm.reportValidity()) event.preventDefault();
                });
                validateFields();
            }
            syncAddressGate();

            /* ─── هزینه ارسال داینامیک ─── */
            const feeDisplay = document.getElementById('shipping-fee-display');
            const totalDisplay = document.getElementById('grand-total-display');
            const inputFee = document.getElementById('input-shipping-fee');
            const inputMethod = document.getElementById('input-shipping-method');
            const inputSlot = document.getElementById('input-shipping-slot');

            let shippingSaveSequence = 0;

            function saveShipping(method, slot, fee) {
                const sequence = ++shippingSaveSequence;
                const fd = new FormData();
                fd.append('do', 'save_shipping');
                fd.append('method', method);
                fd.append('slot', slot);
                fd.append('fee', fee);
                fetch('/cart', {
                    method: 'POST',
                    body: fd,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': (document.querySelector('meta[name="csrf-token"]') || {}).content || ''
                    }
                }).then(response => response.json().catch(() => null)).then(data => {
                    if (sequence !== shippingSaveSequence) return;
                    if (!data || data.ok === false) {
                        console.warn('save_shipping rejected:', data?.error || 'invalid response');
                    }
                }).catch(err => console.warn('save_shipping failed:', err));
            }

            function updateFeeUI(method, fee, hasDays) {
                // روزها
                document.querySelectorAll('.ship-days-box').forEach(box => {
                    box.style.display = box.dataset.method === method ? 'block' : 'none';
                });
                // نمایش هزینه
                const selectedMethodRadio = document.querySelector('input[name="shipping_method_ui"]:checked');
                const isFreeMethod = selectedMethodRadio && selectedMethodRadio.dataset.calcMode === 'free';
                if (isFreeMethod) {
                    feeDisplay.textContent = 'رایگان 🎁';
                } else if (method === 'in_person') {
                    feeDisplay.textContent = 'بدون هزینه حمل';
                } else if (method === 'post') {
                    feeDisplay.textContent = window.toFa(fee) + ' تومان · پرداخت آنلاین';
                } else if (fee > 0) {
                    feeDisplay.innerHTML = '<span class="pay-on-delivery-badge">پس‌کرایه · برآورد ' + window.toFa(fee) + ' تومان؛ پرداخت هنگام دریافت مرسوله</span>';
                } else {
                    feeDisplay.innerHTML = '<span class="pay-on-delivery-badge">پس‌کرایه؛ مبلغ نهایی طبق تعرفه شرکت حمل</span>';
                }
                const shippingDueNow = (method === 'post' && !isFreeMethod) ? fee : 0;
                totalDisplay.textContent = window.toFa(baseTotal + shippingDueNow) + ' تومان';
                inputFee.value = fee;
                inputMethod.value = method;

                if (!hasDays) {
                    inputSlot.value = '';
                    document.querySelectorAll('input[name="shipping_slot_ui"]').forEach(s => s.checked = false);
                }
            }

            document.querySelectorAll('input[name="shipping_method_ui"]').forEach(r => {
                r.addEventListener('change', function() {
                    const fee = parseInt(this.dataset.fee) || 0;
                    const method = this.value;
                    const hasDays = this.dataset.hasDays === '1';

                    updateFeeUI(method, fee, hasDays);

                    document.querySelectorAll('.payment-card').forEach(c => c.classList.remove('active'));
                    this.closest('.payment-card').classList.add('active');

                    saveShipping(method, inputSlot.value, fee);
                });
            });

            document.querySelectorAll('input[name="shipping_slot_ui"]').forEach(s => {
                s.addEventListener('change', function() {
                    inputSlot.value = this.value;
                    saveShipping(inputMethod.value, this.value, parseInt(inputFee.value) || 0);
                });
            });

            /* ─── اعتبارسنجی قبل از ثبت ─── */
            const form = document.getElementById('placeOrderForm');
            if (form) {
                const otpDialog = document.getElementById('checkoutOtpDialog');
                const otpStatus = document.getElementById('checkoutOtpStatus');
                const otpMobile = document.getElementById('checkoutOtpMobile');
                const otpCode = document.getElementById('checkoutOtpCode');
                const otpVerify = document.getElementById('checkoutOtpVerify');
                const otpResend = document.getElementById('checkoutOtpResend');
                const otpClose = document.getElementById('checkoutOtpClose');
                const otpChange = document.getElementById('checkoutOtpChange');
                let otpBusy = false;

                async function checkoutOtpRequest(action, code = '') {
                    const mobileField = form.querySelector('input[name="receiver_mobile"]');
                    const nameField = form.querySelector('input[name="receiver_name"]');
                    const csrfField = form.querySelector('input[name="csrf_token"]');
                    const mobile = String(mobileField?.value || '').replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
                    const fullName = String(nameField?.value || '');
                    if (!/^09\d{9}$/.test(mobile)) {
                        if (otpStatus) otpStatus.textContent = 'شماره موبایل گیرنده معتبر نیست. برای اصلاح، گزینه تغییر شماره موبایل را بزنید.';
                        return false;
                    }
                    const fd = new FormData();
                    fd.append('action', action);
                    fd.append('mobile', mobile);
                    fd.append('full_name', fullName);
                    fd.append('csrf_token', String(csrfField?.value || ''));
                    if (code) fd.append('code', code);

                    if (otpBusy) return false;
                    otpBusy = true;
                    if (otpStatus) otpStatus.textContent = action === 'send' ? 'در حال ارسال کد تأیید…' : 'در حال بررسی کد…';
                    try {
                        const response = await fetch('/api/checkout-verification.php', {
                            method: 'POST',
                            body: fd,
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        });
                        const data = await response.json().catch(() => null);
                        if (!response.ok || !data?.ok) {
                            if (otpStatus) otpStatus.textContent = data?.error || 'درخواست انجام نشد. دوباره تلاش کنید.';
                            return false;
                        }
                        if (action === 'send') {
                            if (otpStatus) otpStatus.textContent = 'کد تأیید به شماره موبایل اعلام‌شده پیامک شد. لطفاً کد را وارد کنید.';
                            if (otpMobile) otpMobile.textContent = mobile;
                            if (otpCode) {
                                otpCode.value = '';
                                otpCode.focus();
                            }
                        }
                        return true;
                    } catch (error) {
                        if (otpStatus) otpStatus.textContent = 'ارتباط با سرور برقرار نشد. دوباره تلاش کنید.';
                        return false;
                    } finally {
                        otpBusy = false;
                    }
                }

                if (otpVerify) {
                    otpVerify.addEventListener('click', async () => {
                        const code = String(otpCode?.value || '')
                            .replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
                            .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
                            .replace(/\D/g, '');
                        if (!/^\d{6}$/.test(code)) {
                            if (otpStatus) otpStatus.textContent = 'کد تأیید را به‌صورت ۶ رقم وارد کنید.';
                            return;
                        }
                        if (!window.checkoutAddressReady()) {
                            otpDialog?.close();
                            syncAddressGate();
                            return;
                        }
                        const ok = await checkoutOtpRequest('verify', code);
                        if (ok) {
                            if (otpStatus) otpStatus.textContent = 'شماره موبایل تأیید شد؛ در حال انتقال به پرداخت…';
                            otpVerify.disabled = true;
                            if (window.checkoutAddressReady()) form.submit();
                            else {
                                otpDialog?.close();
                                syncAddressGate();
                            }
                        }
                    });
                }

                if (otpResend) otpResend.addEventListener('click', () => checkoutOtpRequest('send'));
                if (otpClose) otpClose.addEventListener('click', () => otpDialog?.close());
                if (otpChange) {
                    otpChange.addEventListener('click', () => {
                        otpDialog?.close();
                        const addressDetails = document.getElementById('new-address');
                        if (addressDetails) {
                            addressDetails.open = true;
                            addressDetails.scrollIntoView({
                                behavior: 'smooth',
                                block: 'center'
                            });
                            addressDetails.querySelector('input[name="receiver_mobile"]')?.focus();
                        }
                    });
                }

                form.addEventListener('submit', async function(e) {
                    if (!window.checkoutAddressReady()) {
                        e.preventDefault();
                        syncAddressGate();
                        const details = document.getElementById('new-address');
                        if (details) {
                            details.open = true;
                            details.scrollIntoView({
                                block: 'center'
                            });
                        }
                        return;
                    }
                    const method = inputMethod.value;
                    const selectedRadio = document.querySelector('input[name="shipping_method_ui"]:checked');
                    if (!method) {
                        e.preventDefault();
                        alert('لطفاً روش ارسال را انتخاب کنید.');
                        return;
                    }
                    if (selectedRadio && selectedRadio.dataset.hasDays === '1' && !inputSlot.value) {
                        e.preventDefault();
                        alert('لطفاً تاریخ و بازه ارسال را انتخاب کنید.');
                        return;
                    }
                    <?php if ($editOrderId === 0 && $requiresCheckoutOtp && !$checkoutOtpVerified): ?>
                        e.preventDefault();
                        if (!otpDialog) return;
                        if (otpMobile) otpMobile.textContent = String(form.querySelector('input[name="receiver_mobile"]')?.value || '');
                        if (typeof otpDialog.showModal === 'function') otpDialog.showModal();
                        await checkoutOtpRequest('send');
                    <?php endif; ?>
                });
            }

            /* ─── Stepper (بدون تغییر) ─── */
            function faToEn(value) {
                return String(value).replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
                    .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[^\d]/g, '');
            }

            function enToFa(value) {
                return String(value).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹' [d]);
            }

            function readQty(input) {
                return parseInt(faToEn(input.value), 10) || 0;
            }

            function writeQty(input, val) {
                input.value = enToFa(val);
            }

            function updateFreeShippingProgress(shipping) {
                const wrap = document.getElementById('free-shipping-progress');
                const text = document.getElementById('free-shipping-progress-text');
                const bar = document.getElementById('free-shipping-progress-bar');
                if (!wrap || !text || !bar || !shipping) return;
                if (shipping.free) {
                    wrap.style.visibility = 'visible';
                    text.textContent = '🎉 ارسال این روش برای سفارش شما رایگان شد.';
                    bar.style.width = '100%';
                    return;
                }
                if (shipping.free_remaining !== null && Number(shipping.free_remaining) > 0) {
                    const remaining = Number(shipping.free_remaining),
                        threshold = Number(shipping.free_threshold) || (baseTotal + remaining);
                    text.textContent = 'فقط ' + window.toFa(remaining) + ' تومان تا فعال‌شدن ارسال رایگان';
                    bar.style.width = (threshold > 0 ? Math.min(100, Math.floor((baseTotal / threshold) * 100)) : 0) + '%';
                    wrap.style.visibility = 'visible';
                } else wrap.style.visibility = 'hidden';
            }

            function applyShippingUpdate(shipping) {
                if (!shipping) return;
                const method = shipping.method || inputMethod.value;
                document.querySelectorAll('input[name="shipping_method_ui"]').forEach(radio => {
                    const option = shipping.methods && shipping.methods[radio.value];
                    if (!option) return;
                    radio.dataset.fee = String(option.fee);
                    radio.dataset.calcMode = option.calc_mode || '';
                    const label = radio.closest('.payment-card')?.querySelector('[data-fee-label]');
                    if (!label) return;
                    if (option.free) label.innerHTML = '<span style="color:#166534;">— رایگان 🎁</span>';
                    else if (radio.value === 'in_person' || option.calc_mode === 'pickup') label.textContent = '— بدون هزینه حمل';
                    else if (radio.value === 'post') label.textContent = '— ' + window.toFa(option.fee) + ' تومان · پرداخت آنلاین';
                    else if (option.fee > 0) label.innerHTML = '<span class="pay-on-delivery-badge">پس‌کرایه · برآورد ' + window.toFa(option.fee) + ' تومان</span>';
                    else label.innerHTML = '<span class="pay-on-delivery-badge">پس‌کرایه · طبق تعرفه شرکت حمل</span>';
                });
                const selected = Array.from(document.querySelectorAll('input[name="shipping_method_ui"]')).find(r => r.value === method);
                if (selected) {
                    selected.checked = true;
                    document.querySelectorAll('.payment-card').forEach(card => card.classList.toggle('active', card.contains(selected)));
                    updateFeeUI(method, Number(shipping.fee) || 0, selected.dataset.hasDays === '1');
                }
                if (shipping.invalid) {
                    feeDisplay.textContent = 'تعرفه ارسال محاسبه نشده';
                    const btn = document.getElementById('checkout-btn');
                    if (btn) {
                        btn.dataset.shippingInvalid = '1';
                        btn.disabled = true;
                    }
                } else if (document.getElementById('checkout-btn')) {
                    document.getElementById('checkout-btn').dataset.shippingInvalid = '0';
                }
                syncAddressGate();
                updateFreeShippingProgress(shipping);
            }

            const pendingQuantities = new Map();
            const queuedSteppers = [];
            let queueRunning = false;

            function saveItem(stepper, qty) {
                const itemId = stepper.dataset.item;
                if (!itemId) return;
                const min = parseInt(stepper.dataset.min || '1', 10) || 1;
                const max = parseInt(stepper.dataset.max || '999999999', 10) || 999999999;
                qty = Math.max(min, Math.min(max, qty));
                const input = stepper.querySelector('.step-input');
                if (input) writeQty(input, qty);

                pendingQuantities.set(stepper, qty);
                if (!queuedSteppers.includes(stepper)) queuedSteppers.push(stepper);
                processCartQueue();
            }

            async function processCartQueue() {
                if (queueRunning) return;
                queueRunning = true;

                try {
                    while (queuedSteppers.length) {
                        const stepper = queuedSteppers.shift();
                        if (!stepper || !stepper.isConnected) {
                            pendingQuantities.delete(stepper);
                            continue;
                        }

                        const card = stepper.closest('.cart-item');
                        const input = stepper.querySelector('.step-input');
                        if (!card) {
                            pendingQuantities.delete(stepper);
                            continue;
                        }

                        stepper.classList.add('is-saving');
                        try {
                            while (pendingQuantities.has(stepper) && stepper.isConnected) {
                                const targetQty = Number(pendingQuantities.get(stepper)) || 0;
                                pendingQuantities.delete(stepper);
                                const committedQty = Number(card.dataset.qty || 0);
                                if (targetQty === committedQty) continue;
                                if (input) writeQty(input, targetQty);

                                const fd = new FormData();
                                fd.append('do', 'update');
                                fd.append('item_id', stepper.dataset.item);
                                fd.append('qty', String(targetQty));
                                <?php if ($editOrderId > 0): ?>fd.append('edit_order_id', '<?= $editOrderId ?>');
                            <?php endif; ?>

                            const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
                            const timeout = controller ? window.setTimeout(() => controller.abort(), 20000) : null;
                            let response;
                            try {
                                response = await fetch('/cart', {
                                    method: 'POST',
                                    body: fd,
                                    credentials: 'same-origin',
                                    cache: 'no-store',
                                    signal: controller ? controller.signal : undefined,
                                    headers: {
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-CSRF-Token': (document.querySelector('meta[name="csrf-token"]') || {}).content || ''
                                    }
                                });
                            } finally {
                                if (timeout) window.clearTimeout(timeout);
                            }

                            const data = await response.json().catch(() => ({
                                ok: false,
                                error: 'پاسخ نامعتبر از سرور دریافت شد.'
                            }));
                            if (!response.ok || !data || !data.ok) {
                                throw new Error(data && data.error ? data.error : 'تغییر تعداد انجام نشد.');
                            }

                            if (data.removed) {
                                card.remove();
                                if (window.updateCartBadges && data.count !== undefined) {
                                    window.updateCartBadges(data.count);
                                }
                                recomputeSummary();
                                applyShippingUpdate(data.shipping || null);
                                if (!document.querySelector('.cart-item')) {
                                    window.location.href = '/cart';
                                }
                                pendingQuantities.delete(stepper);
                                break;
                            }

                            applyItemUpdate(card, data);
                            applyShippingUpdate(data.shipping || null);
                            if (window.updateCartBadges && data.count !== undefined) {
                                window.updateCartBadges(data.count);
                            }

                            // اگر هنگام پاسخ سرور دوباره + یا − زده شده باشد،
                            // مقدار آخر را بدون رفرش و پس از پاسخ فعلی ذخیره می‌کنیم.
                            if (pendingQuantities.has(stepper) && input) {
                                writeQty(input, Number(pendingQuantities.get(stepper)) || 0);
                            }
                            }
                        } catch (error) {
                            pendingQuantities.delete(stepper);
                            const committedQty = Number(card.dataset.qty || 0);
                            if (input) writeQty(input, committedQty);
                            alert(error && error.name === 'AbortError' ?
                                'پاسخ سرور طول کشید. تعداد قبلی حفظ شد؛ دوباره تلاش کنید.' :
                                (error && error.message ? error.message : 'ارتباط با سرور برقرار نشد.'));
                            console.error('CART_UPDATE_ERROR:', error);
                        } finally {
                            stepper.classList.remove('is-saving');
                        }
                    }
                } finally {
                    queueRunning = false;
                    if (queuedSteppers.length) processCartQueue();
                }
            }

            document.addEventListener('click', function(event) {
                const t = event.target;
                if (!(t instanceof Element)) return;
                const button = t.closest('.cart-item .step.plus, .cart-item .step.minus');
                if (!button) return;
                const stepper = button.closest('.stepper');
                if (!stepper) return;
                const input = stepper.querySelector('.step-input');
                if (!input) return;
                const min = parseInt(stepper.dataset.min || '1', 10) || 1;
                const max = parseInt(stepper.dataset.max || '999999999', 10) || 999999999;
                let qty = readQty(input);
                if (qty < min) qty = min;
                if (button.classList.contains('plus')) {
                    if (qty < max) qty++;
                } else {
                    if (qty > min) qty--;
                }
                writeQty(input, qty);
                saveItem(stepper, qty);
            });

            document.addEventListener('change', function(event) {
                const t = event.target;
                if (!(t instanceof Element)) return;
                const input = t.closest('.cart-item .step-input');
                if (!input) return;
                const stepper = input.closest('.stepper');
                if (!stepper) return;
                saveItem(stepper, readQty(input));
            });

            document.addEventListener('keydown', function(event) {
                if (event.key !== 'Enter') return;
                const t = event.target;
                if (!(t instanceof Element)) return;
                const input = t.closest('.cart-item .step-input');
                if (!input) return;
                event.preventDefault();
                const stepper = input.closest('.stepper');
                if (!stepper) return;
                saveItem(stepper, readQty(input));
            });
        })();

        function applyItemUpdate(card, data) {
            if (!card) return;
            const qty = Number(data.qty) || 0;
            const unitPrice = Number(data.unit_price) || 0;
            const lineTotal = Number(data.line_total) || 0;
            const basePrice = Number(card.dataset.baseUnitPrice || 0);
            const lineDiscount = Math.max(0, (basePrice - unitPrice) * qty);

            card.dataset.qty = qty;
            const qtyInput = card.querySelector('.step-input');
            if (qtyInput) qtyInput.value = window.toFa(qty);
            card.dataset.lineTotal = lineTotal;
            card.dataset.lineDiscount = lineDiscount;
            card.dataset.unitPrice = unitPrice;
            card.dataset.discountPercent = Number(data.discount_percent) || 0;
            card.dataset.discountSource = data.discount_source || 'none';

            const ltEl = card.querySelector('[data-line-total-display]');
            if (ltEl) ltEl.textContent = window.toFa(lineTotal) + ' تومان';

            const ltdEl = card.querySelector('[data-line-discount-display]');
            if (ltdEl) {
                if (lineDiscount > 0) {
                    ltdEl.textContent = window.toFa(lineDiscount) + ' صرفه‌جویی';
                    ltdEl.style.visibility = 'visible';
                } else {
                    ltdEl.style.visibility = 'hidden';
                }
            }

            const upEl = card.querySelector('[data-unit-price-display]');
            if (upEl && unitPrice > 0) upEl.textContent = window.toFa(unitPrice) + ' تومان';

            recomputeSummary();
        }

        function recomputeSummary() {
            let totalFinal = 0,
                totalDiscount = 0;
            document.querySelectorAll('.cart-item').forEach(card => {
                totalFinal += Number(card.dataset.lineTotal || 0);
                totalDiscount += Number(card.dataset.lineDiscount || 0);
            });

            const sumItems = document.getElementById('summary-total-items');
            if (sumItems) sumItems.textContent = window.toFa(totalFinal) + ' تومان';

            const discountRow = document.getElementById('summary-discount-row');
            const sumDiscount = document.getElementById('summary-total-discount');
            if (discountRow && sumDiscount) {
                if (totalDiscount > 0) {
                    sumDiscount.textContent = window.toFa(totalDiscount) + ' تومان';
                    discountRow.style.visibility = 'visible';
                } else {
                    discountRow.style.visibility = 'hidden';
                }
            }

            const shipFee = parseInt((document.getElementById('input-shipping-fee') || {
                value: '0'
            }).value || 0, 10) || 0;
            const grand = document.getElementById('grand-total-display');
            if (grand) grand.textContent = window.toFa(totalFinal + (window.checkoutAddressReady?.() && document.getElementById('input-shipping-method')?.value === 'post' ? shipFee : 0)) + ' تومان';

            baseTotal = totalFinal;

            /* ⭐ بروزرسانی badge تعداد و هشدار حداقل جفت */
            recomputeQtyBadge();
            recalcPairMinFromDOM();
        }

        /* ⭐ بروزرسانی «۱۲ جین + ۵ جفت» در هدر سبد */
        function recomputeQtyBadge() {
            const unitCounts = {};
            document.querySelectorAll('.cart-item').forEach(card => {
                const qty = Number(card.dataset.qty) || 0;
                const unit = card.dataset.unitLabel || 'عدد';
                if (qty > 0) {
                    unitCounts[unit] = (unitCounts[unit] || 0) + qty;
                }
            });

            const parts = [];
            Object.entries(unitCounts).forEach(([unit, count]) => {
                if (count > 0) parts.push(window.toFa(count) + ' ' + unit);
            });

            const badge = document.getElementById('cart-qty-badge');
            if (badge) badge.textContent = parts.length > 0 ? parts.join(' + ') : '۰';
        }

        /* ⭐ محاسبه‌ی مجدد pair qty از DOM */
        function recalcPairMinFromDOM() {
            let pairQty = 0;
            document.querySelectorAll('.cart-item').forEach(card => {
                const unit = (card.dataset.unitLabel || '').trim();
                const qty = Number(card.dataset.qty) || 0;
                // unit_label برای «جفتی» → «جفت»
                if (unit === 'جفت') {
                    pairQty += qty;
                }
            });
            const pairMin = <?= (int)PricingService::CART_MIN_PAIR_QTY ?>;
            const violated = pairQty > 0 && pairQty < pairMin;
            const needed = Math.max(0, pairMin - pairQty);
            updatePairWarning(pairQty, pairMin, violated, needed);
        }

        /* ⭐ نمایش/مخفی‌کردن هشدار و disable/enable دکمه */
        function updatePairWarning(pairQty, pairMin, violated, needed) {
            const alertBox = document.getElementById('cart-issue-alert');
            const btn = document.getElementById('checkout-btn');
            if (!alertBox || !btn) return;

            const hasNonPairIssue = alertBox.dataset.hasNonPairIssue === '1';

            if (violated) {
                alertBox.innerHTML = '⚠️ حداقل خرید محصولات جفتی ' + window.toFa(pairMin) +
                    ' جفت است. فقط ' + window.toFa(needed) + ' جفت دیگر اضافه کنید.';
                alertBox.style.display = 'block';
                btn.disabled = true;
            } else if (!hasNonPairIssue) {
                alertBox.style.display = 'none';
                btn.disabled = !window.checkoutAddressReady?.() || !document.querySelector('input[name="shipping_method_ui"]:checked') || btn.dataset.shippingInvalid === '1';
            }
            /* اگر hasNonPairIssue=true و pair violated نیست → هشدار غیر-جفت باقی می‌ماند */
        }
    </script>

    <script>
        (function() {
            'use strict';
            const form = document.getElementById('cartBulkActionsForm');
            if (!form) return;

            const selectAll = document.getElementById('cartSelectAll');
            const countLabel = document.getElementById('cart-selected-count');
            const removeSelectedButton = form.querySelector('[name="do"][value="remove_selected"]');

            function getItemChecks() {
                return Array.from(document.querySelectorAll('.cart-select-item'));
            }

            function updateSelectionUI() {
                const checks = getItemChecks();
                const selected = checks.filter(check => check.checked);
                const selectedCount = selected.length;

                if (removeSelectedButton) removeSelectedButton.disabled = selectedCount === 0;
                if (countLabel) {
                    const number = typeof window.toFa === 'function' ? window.toFa(selectedCount) : String(selectedCount);
                    countLabel.textContent = number + ' انتخاب شده';
                }
                if (selectAll) {
                    selectAll.checked = checks.length > 0 && selectedCount === checks.length;
                    selectAll.indeterminate = selectedCount > 0 && selectedCount < checks.length;
                }
                checks.forEach(check => {
                    const card = check.closest('.cart-item');
                    if (card) card.classList.toggle('is-selected', check.checked);
                });
            }

            if (selectAll) {
                selectAll.addEventListener('change', function() {
                    getItemChecks().forEach(check => {
                        check.checked = selectAll.checked;
                    });
                    updateSelectionUI();
                });
            }

            document.addEventListener('change', function(event) {
                if (event.target instanceof Element && event.target.matches('.cart-select-item')) {
                    updateSelectionUI();
                }
            });

            form.addEventListener('submit', function(event) {
                const submitter = event.submitter;
                const action = submitter ? submitter.value : '';

                if (action === 'remove_selected') {
                    const selectedCount = getItemChecks().filter(check => check.checked).length;
                    if (selectedCount < 1) {
                        event.preventDefault();
                        alert('ابتدا محصول یا محصولات موردنظر را انتخاب کنید.');
                        return;
                    }
                    const number = typeof window.toFa === 'function' ? window.toFa(selectedCount) : String(selectedCount);
                    if (!window.confirm(number + ' محصول انتخاب‌شده از سبد حذف شوند؟')) event.preventDefault();
                    return;
                }

                if (action === 'clear_cart') {
                    const message = form.getAttribute('data-clear-message') || 'تمام اقلام حذف شوند؟';
                    if (!window.confirm(message)) event.preventDefault();
                }
            });

            updateSelectionUI();
        })();
    </script>

<?php endif; ?>

<?php
$content = ob_get_clean();
$pageCss = ['/assets/css/cart.css?v=12'];
$hideFooter = true;
require ROOT_PATH . '/views/layouts/main.php';
