<?php
/* [FILE] public/account-orders.php — Customer my-orders */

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
require_once ROOT_PATH . '/app/services/OrderExpiryService.php';
require_once ROOT_PATH . '/app/services/OrderLifecycleService.php';
require_once ROOT_PATH . '/app/services/RefundRequestService.php';

if (!is_customer_logged_in()) {
    if (is_admin_logged_in()) {
        header('Location: /admin');
        exit;
    }

    /* دسترسی مهمان به سوابق سفارش: ورود با موبایل و OTP، بدون رمز ثابت یا ثبت‌نام. */
    $pageTitle = 'پیگیری سفارش‌های مهمان | رابطی';
    $pageDescription = 'ورود امن به سوابق خرید مهمان با شماره موبایل و کد یکبارمصرف.';
    $pageRobots = 'noindex,nofollow';
    ob_start();
?>
    <section class="guest-order-access" dir="rtl" aria-labelledby="guest-order-access-title">
        <div class="guest-order-access-card">
            <div class="guest-order-access-mark" aria-hidden="true">✓</div>
            <h1 id="guest-order-access-title">پیگیری سفارش‌های من</h1>
            <p class="guest-order-access-intro">
                شماره موبایلی را که هنگام خرید وارد کرده‌اید بنویسید. کد ورود یکبارمصرف برایتان پیامک می‌شود.
            </p>
            <p class="guest-order-access-hint">
                شماره موبایل، شناسه سوابق خرید شماست؛ برای امنیت، در هر ورود کد تازه دریافت می‌کنید و نیازی به رمز ثابت یا ثبت‌نام مجدد نیست.
            </p>
            <form id="guestOrderAccessForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <label for="guestOrderMobile">شماره موبایل</label>
                <input id="guestOrderMobile" name="mobile" type="tel" inputmode="numeric"
                    autocomplete="tel-national" maxlength="11" placeholder="۰۹۱۲۱۲۳۴۵۶۷" dir="ltr" required>
                <div id="guestOrderCodeWrap" hidden>
                    <label for="guestOrderCode">کد یکبارمصرف پیامک‌شده</label>
                    <input id="guestOrderCode" name="code" type="text" inputmode="numeric"
                        autocomplete="one-time-code" maxlength="6" placeholder="کد ۶ رقمی" dir="ltr">
                </div>
                <p id="guestOrderAccessStatus" class="guest-order-access-status" role="status" aria-live="polite"></p>
                <button type="button" id="guestOrderSend" class="guest-order-access-primary">دریافت کد ورود</button>
                <button type="button" id="guestOrderVerify" class="guest-order-access-secondary" hidden>ورود و مشاهده سفارش‌ها</button>
            </form>
            <p class="guest-order-access-account-note">اگر از قبل حساب کاربری و رمز عبور دارید:</p>
            <button type="button" class="guest-order-access-login auth-trigger" data-auth-open="login">ورود به حساب کاربری</button>
            <a class="guest-order-access-back" href="/products">بازگشت به فروشگاه</a>
        </div>
    </section>
    <style>
        .guest-order-access {
            min-height: 58vh;
            display: grid;
            place-items: center;
            padding: 30px 14px
        }

        .guest-order-access-card {
            width: min(100%, 460px);
            padding: 28px 24px;
            border: 1px solid #e7edf0;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 16px 44px rgba(20, 42, 55, .08)
        }

        .guest-order-access-mark {
            width: 48px;
            height: 48px;
            display: grid;
            place-items: center;
            margin: 0 auto 14px;
            border-radius: 15px;
            background: #edf7f3;
            color: #23704d;
            font-size: 25px;
            font-weight: 800
        }

        .guest-order-access h1 {
            margin: 0;
            text-align: center;
            color: #1f3441;
            font-size: 22px
        }

        .guest-order-access-intro {
            margin: 12px 0 8px;
            text-align: center;
            color: #586b75;
            font-size: 13px;
            line-height: 2
        }

        .guest-order-access-hint {
            margin: 0 0 22px;
            padding: 10px 12px;
            border-radius: 11px;
            background: #f7f9fa;
            color: #687780;
            font-size: 11px;
            line-height: 1.9
        }

        .guest-order-access label {
            display: block;
            margin: 13px 0 7px;
            color: #344b57;
            font-size: 12px;
            font-weight: 700
        }

        .guest-order-access input {
            width: 100%;
            height: 48px;
            padding: 0 13px;
            border: 1px solid #dce5e9;
            border-radius: 11px;
            background: #fff;
            color: #20333b;
            font: inherit;
            font-size: 16px;
            box-sizing: border-box
        }

        .guest-order-access input:focus {
            outline: 3px solid rgba(31, 111, 113, .13);
            border-color: #398789
        }

        .guest-order-access-primary,
        .guest-order-access-secondary {
            width: 100%;
            min-height: 47px;
            margin-top: 14px;
            border: 0;
            border-radius: 11px;
            font: inherit;
            font-weight: 700;
            cursor: pointer
        }

        .guest-order-access-primary {
            background: #203b49;
            color: #fff
        }

        .guest-order-access-secondary {
            background: #eaf3f2;
            color: #1d5e5c
        }

        .guest-order-access button:disabled {
            opacity: .55;
            cursor: wait
        }

        .guest-order-access-status {
            min-height: 22px;
            margin: 12px 0 0;
            color: #52666e;
            font-size: 11.5px;
            line-height: 1.8
        }

        .guest-order-access-account-note {
            margin: 19px 0 0;
            text-align: center;
            color: #7a8790;
            font-size: 11px
        }

        .guest-order-access-login {
            display: block;
            width: 100%;
            min-height: 43px;
            margin-top: 8px;
            border: 1px solid #dce5e9;
            border-radius: 11px;
            background: #fff;
            color: #344b57;
            font: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer
        }

        .guest-order-access-back {
            display: block;
            margin-top: 19px;
            text-align: center;
            color: #7a694b;
            font-size: 12px;
            text-decoration: none
        }

        @media(max-width:480px) {
            .guest-order-access-card {
                padding: 24px 18px
            }

            .guest-order-access h1 {
                font-size: 20px
            }
        }
    </style>
    <script>
        (() => {
            const form = document.getElementById('guestOrderAccessForm');
            if (!form) return;
            const mobile = document.getElementById('guestOrderMobile');
            const code = document.getElementById('guestOrderCode');
            const codeWrap = document.getElementById('guestOrderCodeWrap');
            const sendButton = document.getElementById('guestOrderSend');
            const verifyButton = document.getElementById('guestOrderVerify');
            const status = document.getElementById('guestOrderAccessStatus');
            const csrf = form.querySelector('input[name="csrf_token"]');
            let busy = false;

            const digits = value => String(value || '')
                .replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
                .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
                .replace(/\D/g, '');

            async function request(action) {
                if (busy) return;
                const phone = digits(mobile.value);
                if (!/^09\d{9}$/.test(phone)) {
                    status.textContent = 'شماره موبایل را به‌صورت ۱۱ رقم و با ۰۹ وارد کنید.';
                    mobile.focus();
                    return;
                }
                const fd = new FormData();
                fd.append('action', action);
                fd.append('mobile', phone);
                fd.append('csrf_token', csrf?.value || '');
                if (action === 'verify') fd.append('code', digits(code.value));
                if (action === 'verify' && !/^\d{6}$/.test(digits(code.value))) {
                    status.textContent = 'کد ورود باید ۶ رقم باشد.';
                    code.focus();
                    return;
                }
                busy = true;
                sendButton.disabled = true;
                verifyButton.disabled = true;
                status.textContent = action === 'send' ? 'در حال ارسال کد…' : 'در حال بررسی کد…';
                try {
                    const response = await fetch('/api/guest-order-access.php', {
                        method: 'POST',
                        body: fd,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await response.json().catch(() => null);
                    if (!response.ok || !data?.ok) {
                        status.textContent = data?.error || 'درخواست انجام نشد؛ دوباره تلاش کنید.';
                        return;
                    }
                    if (action === 'send') {
                        codeWrap.hidden = false;
                        verifyButton.hidden = false;
                        sendButton.textContent = 'ارسال مجدد کد';
                        status.textContent = data.message || 'اگر با این شماره خرید مهمان ثبت شده باشد، کد ورود برایتان پیامک می‌شود.';
                        code.value = '';
                        code.focus();
                    } else {
                        status.textContent = 'ورود موفق بود؛ در حال نمایش سوابق سفارش‌ها…';
                        window.location.assign(data.redirect || '/account-orders');
                    }
                } catch (error) {
                    status.textContent = 'ارتباط با سرور برقرار نشد. دوباره تلاش کنید.';
                } finally {
                    busy = false;
                    sendButton.disabled = false;
                    verifyButton.disabled = false;
                }
            }

            sendButton.addEventListener('click', () => request('send'));
            verifyButton.addEventListener('click', () => request('verify'));
            mobile.addEventListener('input', () => {
                mobile.value = mobile.value.slice(0, 11);
            });
            code.addEventListener('input', () => {
                code.value = digits(code.value).slice(0, 6);
            });
        })();
    </script>
<?php
    $content = ob_get_clean();
    require ROOT_PATH . '/views/layouts/main.php';
    exit;
}

/* ═══════════════════════════════════════════════════════════  
   مدیریت درخواست لغو سفارش + ویرایش سفارش (POST در همین فایل)  
   ═══════════════════════════════════════════════════════════ */
$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error']   ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_refund') {
    verify_csrf($_POST['csrf_token'] ?? null);

    $orderId = (int)($_POST['order_id'] ?? 0);
    $userId = (int)($_SESSION['customer_id'] ?? 0);
    $db = db();
    $backQuery = (string)($_POST['back_query'] ?? '');
    $backUrl = '/account-orders' . ($backQuery !== '' ? ('?' . $backQuery) : '');

    // The declaration is generated by the server; never accept edited legal text from POST.
    $declarationVersion = '1.1';
    $refundMethod = (string)($_POST['refund_method'] ?? 'sheba');
    $refundMethodLabel = [
        'sheba' => 'واریز به شبا',
        'card_to_card' => 'کارت به کارت',
        'cash' => 'دریافت نقدی حضوری',
    ][$refundMethod] ?? 'روش نامشخص';
    $declarationText = "اقرارنامه و درخواست کتبی لغو سفارش و استرداد وجه — نسخه ۱.۱\n"
        . "اینجانب خریدار سفارش، با اراده شخصی درخواست استرداد وجه سفارش لغوشده را دارم. "
        . "مبلغ قابل استرداد پس از تطبیق پرداخت‌های تأییدشده و استردادهای قبلی توسط واحد مالی تعیین می‌شود. "
        . "روش دریافت انتخابی من: " . $refundMethodLabel . ". "
        . "در صورت انتخاب روش بانکی، اطلاعات کارت یا حساب اعلام‌شده متعلق به همان حسابی است که پرداخت خرید با آن انجام شده است. "
        . "در صورت پرداخت نقدی، گزینه دریافت نقدی حضوری را انتخاب کرده‌ام. "
        . "می‌پذیرم ثبت این درخواست به‌تنهایی به معنای انتقال وجه نیست و تسویه فقط پس از انجام و تأیید مالی قطعی خواهد بود. "
        . "اسناد مالی و مالیاتی مرتبط مطابق مقررات در سوابق فروشنده ثبت و نگهداری می‌شود.";

    try {
        if (($_POST['declaration_accept'] ?? '') !== '1') {
            throw new RuntimeException('برای ثبت درخواست، تأیید اقرارنامه الزامی است.');
        }
        $result = RefundRequestService::createForCancelledOrder(
            $db,
            $orderId,
            $userId,
            (string)($_POST['reason'] ?? 'درخواست مشتری برای استرداد وجه سفارش لغوشده'),
            (string)($_POST['iban'] ?? ''),
            (string)($_POST['account_holder'] ?? ''),
            (string)($_POST['account_number'] ?? ''),
            (string)($_POST['bank_name'] ?? ''),
            $declarationVersion,
            $declarationText,
            (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            $refundMethod,
            (string)($_POST['card_number'] ?? '')
        );
        $_SESSION['flash_success'] = 'درخواست استرداد شما با شماره ' . $result['request_number']
            . ' ثبت شد. مبلغ نهایی پس از بررسی واحد مالی اعلام می‌شود.';
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = $e->getMessage();
    }

    header('Location: ' . $backUrl);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_order') {
    verify_csrf($_POST['csrf_token'] ?? null);

    $orderId   = (int)($_POST['order_id'] ?? 0);
    $userId    = (int)($_SESSION['customer_id'] ?? 0);
    $db        = db();
    $backQuery = (string)($_POST['back_query'] ?? '');
    $backUrl   = '/account-orders' . ($backQuery !== '' ? ('?' . $backQuery) : '');

    try {
        /* لغو منطقی؛ سوابق سفارش/فاکتور/پرداخت برای حسابداری حفظ می‌شوند. */
        OrderExpiryService::purgeUnpaidOrder($db, $orderId, $userId);
        $_SESSION['flash_success'] = 'سفارش لغو شد و رزرو موجودی آزاد گردید؛ سوابق آن برای پیگیری مالی حفظ شده است.';
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = $e->getMessage();
    }

    header('Location: ' . $backUrl);
    exit;
}

/* ویرایش سفارش: ورود به صفحه ویرایش؛ سفارش و فاکتور قبلی لغو یا بازسازی نمی‌شوند. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_order') {
    verify_csrf($_POST['csrf_token'] ?? null);
    $orderId = (int)($_POST['order_id'] ?? 0);
    $userId  = (int)($_SESSION['customer_id'] ?? 0);
    $db      = db();

    $stmt = $db->prepare("
        SELECT o.id, o.status, i.status AS invoice_status, i.paid_total
        FROM orders o
        LEFT JOIN invoices i ON i.order_id = o.id
        WHERE o.id = ? AND o.user_id = ?
        ORDER BY i.id DESC
        LIMIT 1
    ");
    $stmt->execute([$orderId, $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$row || !in_array((string)$row['status'], ['awaiting_payment', ''], true)
        || (int)($row['paid_total'] ?? 0) > 0
        || !in_array((string)($row['invoice_status'] ?? 'unpaid'), ['unpaid', ''], true)
    ) {
        $_SESSION['flash_error'] = 'این سفارش دیگر قابل ویرایش نیست.';
        header('Location: /account-orders');
        exit;
    }

    $pending = $db->prepare("
        SELECT COUNT(*)
        FROM payment_submissions ps
        JOIN invoices i ON i.id = ps.invoice_id
        WHERE i.order_id = ? AND ps.status IN ('pending','verified')
    ");
    $pending->execute([$orderId]);
    if ((int)$pending->fetchColumn() > 0) {
        $_SESSION['flash_error'] = 'برای این سفارش درخواست پرداخت ثبت شده و امکان ویرایش وجود ندارد.';
        header('Location: /account-orders');
        exit;
    }

    header('Location: /cart?edit_order=' . $orderId);
    exit;
}

/* ═══════════════════════════════════════════════════════════  
   داده‌های صفحه + فیلترها  
   ═══════════════════════════════════════════════════════════ */
$moneyFa = static function ($amount): string {
    $formatted = number_format((int)$amount);
    $formatted = strtr($formatted, [
        '0' => '۰',
        '1' => '۱',
        '2' => '۲',
        '3' => '۳',
        '4' => '۴',
        '5' => '۵',
        '6' => '۶',
        '7' => '۷',
        '8' => '۸',
        '9' => '۹',
        ',' => '٬',
    ]);
    return $formatted . ' تومان';
};

$h = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$jalali = static function (?string $mysqlDate, bool $withTime = false): string {
    if (!$mysqlDate) return '—';
    $ts = strtotime($mysqlDate);
    if ($ts === false) return '—';
    $gy = (int)date('Y', $ts);
    $gm = (int)date('n', $ts);
    $gd = (int)date('j', $ts);
    $g = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $jy = ($gy <= 1600) ? 0 : 979;
    $gy -= ($gy <= 1600) ? 621 : 1600;
    $gy2 = ($gm > 2) ? $gy + 1 : $gy;
    $d = (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) - 80 + $gd + $g[$gm - 1];
    $jy += 33 * intdiv($d, 12053);
    $d %= 12053;
    $jy += 4 * intdiv($d, 1461);
    $d %= 1461;
    if ($d > 365) {
        $jy += intdiv($d - 1, 365);
        $d = ($d - 1) % 365;
    }
    $jm = ($d < 186) ? 1 + intdiv($d, 31) : 7 + intdiv($d - 186, 30);
    $jd = 1 + (($d < 186) ? $d % 31 : ($d - 186) % 30);
    $out = $jy . '/' . str_pad((string)$jm, 2, '0', STR_PAD_LEFT) . '/' . str_pad((string)$jd, 2, '0', STR_PAD_LEFT);
    return $withTime ? $out . ' — ' . date('H:i', $ts) : $out;
};

$userId = (int)($_SESSION['customer_id'] ?? 0);
$db = db();
OrderExpiryService::expireDue($db);

/* ✅ برچسب‌ها (بدون expired — چون حذف می‌شود) */
$statusLabels = [
    'awaiting_payment' => 'در انتظار پرداخت',
    'expired'          => 'سفارش منقضی شده',
    'pending_review'   => 'در انتظار تائید واحد مالی',
    'processing'       => 'ارسال درخواست به انبار',
    'packed'           => 'بسته بندی و آماده تحویل',
    'shipped-pik'      => 'تحویل پیک جهت ارسال',
    'shipped-post'     => 'تحویل پست جهت ارسال',
    'shipped-barbari'  => 'تحویل باربری جهت ارسال',
    'shipped-tipax'    => 'تحویل تیپاکس جهت ارسال',
    'shipped'          => 'ارسال شد',
    'delivered'        => 'تحویل شد',
    'cancelled'        => 'لغو شده',
];

/* ─── فیلترها (بدون expired) ─── */
$filterGroups = [
    'all'          => ['label' => 'همه', 'statuses' => []],
    'pending'      => ['label' => 'در انتظار پرداخت / تأیید مالی', 'statuses' => ['awaiting_payment', 'pending_review']],
    'processing'   => ['label' => 'در حال پردازش', 'statuses' => ['processing', 'packed']],
    'shipped'      => ['label' => 'ارسال‌شده', 'statuses' => ['shipped-pik', 'shipped-post', 'shipped-barbari', 'shipped-tipax', 'shipped']],
    'delivered'    => ['label' => 'تحویل‌شده', 'statuses' => ['delivered']],
    'cancelled'    => ['label' => 'لغوشده', 'statuses' => ['cancelled']],
    'expired'      => ['label' => 'منقضی‌شده', 'statuses' => ['expired']],
];

$activeFilter = $_GET['status'] ?? 'all';
if (!isset($filterGroups[$activeFilter])) {
    $activeFilter = 'all';
}

$searchQ = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($searchQ) > 60) {
    $searchQ = mb_substr($searchQ, 0, 60);
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$where  = ['o.user_id = ?'];
$params = [$userId];

if (!empty($filterGroups[$activeFilter]['statuses'])) {
    $ph = implode(',', array_fill(0, count($filterGroups[$activeFilter]['statuses']), '?'));
    if ($activeFilter === 'pending') {
        $where[] = "(o.status IN ($ph) OR ((o.status IS NULL OR TRIM(o.status)='')
            AND EXISTS (SELECT 1 FROM invoices ix WHERE ix.order_id=o.id AND ix.status='unpaid' AND COALESCE(ix.paid_total,0)=0)
            AND NOT EXISTS (SELECT 1 FROM payment_submissions ps JOIN invoices ip ON ip.id=ps.invoice_id WHERE ip.order_id=o.id AND ps.status IN ('pending','verified'))))";
    } else {
        $where[] = "o.status IN ($ph)";
    }
    foreach ($filterGroups[$activeFilter]['statuses'] as $s) {
        $params[] = $s;
    }
}

if ($searchQ !== '') {
    $where[]  = "o.order_number LIKE ?";
    $params[] = '%' . $searchQ . '%';
}

$whereSql = implode(' AND ', $where);

$countStmt = $db->prepare("SELECT COUNT(*) FROM orders o WHERE $whereSql");
$countStmt->execute($params);
$totalCount = (int)$countStmt->fetchColumn();

$totalPages = max(1, (int)ceil($totalCount / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$sql = "
    SELECT o.*,
           CASE
             WHEN (o.status IS NULL OR TRIM(o.status) = '')
              AND EXISTS (SELECT 1 FROM invoices ix WHERE ix.order_id=o.id AND ix.status='unpaid' AND COALESCE(ix.paid_total,0)=0)
              AND NOT EXISTS (SELECT 1 FROM payment_submissions ps JOIN invoices ip ON ip.id=ps.invoice_id WHERE ip.order_id=o.id AND ps.status IN ('pending','verified'))
             THEN 'awaiting_payment'
             ELSE o.status
           END AS status_effective,
           (SELECT i.invoice_number
            FROM invoices i
            WHERE i.order_id = o.id
            ORDER BY i.id DESC
            LIMIT 1) AS invoice_number,
           (SELECT s.fee FROM order_shipments s WHERE s.order_id=o.id ORDER BY s.id DESC LIMIT 1) AS carrier_fee_estimate,
           (SELECT s.calc_mode FROM order_shipments s WHERE s.order_id=o.id ORDER BY s.id DESC LIMIT 1) AS shipping_calc_mode
    FROM orders o
    WHERE $whereSql
    ORDER BY o.id DESC
    LIMIT ? OFFSET ?
";
$stmt = $db->prepare($sql);
foreach ($params as $index => $value) {
    $stmt->bindValue($index + 1, $value);
}
$stmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
$stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$stmt->execute();
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($orders as &$orderRow) {
    if (array_key_exists('status_effective', $orderRow)) {
        $orderRow['status'] = $orderRow['status_effective'];
    }
}
unset($orderRow);

$orderFinancials = [];
$orderIds = array_map(
    static function ($order) {
        return (int)$order['id'];
    },
    $orders
);
if ($orderIds) {
    $inPlaceholders = implode(',', array_fill(0, count($orderIds), '?'));
    $financialSql = "
        SELECT i.order_id,
               COALESCE(SUM(payment_totals.paid), 0) AS paid,
               COALESCE(SUM(payment_totals.pending), 0) AS pending
        FROM invoices i
        LEFT JOIN (
            SELECT ps.invoice_id,
                   SUM(CASE WHEN ps.status = 'verified'
                            THEN COALESCE(verification_totals.verified_amount, 0)
                            ELSE 0 END) AS paid,
                   SUM(CASE WHEN ps.status = 'pending'
                            THEN COALESCE(ps.claimed_amount, 0)
                            ELSE 0 END) AS pending
            FROM payment_submissions ps
            LEFT JOIN (
                SELECT payment_submission_id,
                       SUM(verified_amount) AS verified_amount
                FROM payment_verifications
                GROUP BY payment_submission_id
            ) verification_totals
              ON verification_totals.payment_submission_id = ps.id
            GROUP BY ps.invoice_id
        ) payment_totals ON payment_totals.invoice_id = i.id
        WHERE i.order_id IN ($inPlaceholders)
        GROUP BY i.order_id
    ";
    $financialStmt = $db->prepare($financialSql);
    $financialStmt->execute($orderIds);
    foreach ($financialStmt->fetchAll(PDO::FETCH_ASSOC) as $fin) {
        $orderFinancials[(int)$fin['order_id']] = [
            'paid' => (int)$fin['paid'],
            'pending' => (int)$fin['pending'],
            'has_pending' => (int)$fin['pending'] > 0,
        ];
    }
}

$refundRequestsByOrder = [];
if ($orderIds) {
    $inPlaceholders = implode(',', array_fill(0, count($orderIds), '?'));
    $refundStmt = $db->prepare("
        SELECT rr.id, rr.order_id, rr.request_number, rr.refund_amount, rr.paid_total,
               rr.status, rr.created_at, rr.refund_reference
        FROM refund_requests rr
        WHERE rr.order_id IN ($inPlaceholders)
        ORDER BY rr.id DESC
    ");
    $refundStmt->execute($orderIds);
    foreach ($refundStmt->fetchAll(PDO::FETCH_ASSOC) as $refundRow) {
        $oid = (int)$refundRow['order_id'];
        if (!isset($refundRequestsByOrder[$oid])) {
            $refundRequestsByOrder[$oid] = $refundRow;
        }
    }
}

foreach ($orders as $order) {
    $id = (int)$order['id'];
    $paid = $orderFinancials[$id]['paid'] ?? 0;
    $pending = $orderFinancials[$id]['pending'] ?? 0;
    $orderFinancials[$id] = [
        'paid' => $paid,
        'pending' => $pending,
        'remaining' => (int)$order['total'] - $paid,
        'has_pending' => $pending > 0,
    ];
}

$qsParts = [];
if ($activeFilter !== 'all') $qsParts[] = 'status=' . urlencode($activeFilter);
if ($searchQ !== '')          $qsParts[] = 'q=' . urlencode($searchQ);
if ($page > 1)                $qsParts[] = 'page=' . $page;
$backQuery = implode('&', $qsParts);

/* ─── مراحل پیگیری سفارش ─── */
$statusSteps = ['awaiting_payment', 'pending_review', 'processing', 'packed', 'shipped', 'delivered'];
$statusStepIndex = static function (string $status) use ($statusSteps): int {
    switch ($status) {
        case 'awaiting_payment':
            return 0;
        case 'pending_review':
            return 1;
        case 'processing':
            return 2;
        case 'packed':
            return 3;
        case 'shipped':
        case 'shipped-pik':
        case 'shipped-post':
        case 'shipped-barbari':
        case 'shipped-tipax':
            return 4;
        case 'delivered':
            return 5;
        default:
            return -1;
    }
};

/* پیشنهاد شارژ مجدد بر اساس الگوی واقعی سفارش‌های تحویل‌شده مشتری */
$restockSuggestions = [];
try {
    $restockStmt = $db->prepare("
        SELECT p.id, p.name, p.slug, p.code, p.unit,
               COUNT(DISTINCT o.id) AS order_count,
               SUM(oi.qty) AS total_qty,
               MIN(o.created_at) AS first_order_at,
               MAX(o.created_at) AS last_order_at,
               MAX(p.base_moq) AS base_moq,
               COALESCE(MAX(inv.qty_available), 0) AS qty_available
        FROM orders o
        INNER JOIN order_items oi ON oi.order_id = o.id
        INNER JOIN products p ON p.id = oi.product_id
        LEFT JOIN inventory inv ON inv.product_id = p.id
        WHERE o.user_id = ?
          AND o.status = 'delivered'
          AND o.created_at >= DATE_SUB(NOW(), INTERVAL 365 DAY)
          AND oi.product_id IS NOT NULL
          AND p.is_active = 1
          AND p.status = 'active'
        GROUP BY p.id, p.name, p.slug, p.code, p.unit
        HAVING COUNT(DISTINCT o.id) >= 2
        ORDER BY MAX(o.created_at) DESC
        LIMIT 12
    ");
    $restockStmt->execute([$userId]);
    $today = new DateTimeImmutable('today');
    foreach ($restockStmt->fetchAll(PDO::FETCH_ASSOC) as $candidate) {
        $first = new DateTimeImmutable((string)$candidate['first_order_at']);
        $last = new DateTimeImmutable((string)$candidate['last_order_at']);
        $orderCount = (int)$candidate['order_count'];
        $intervalDays = (int)floor(($last->getTimestamp() - $first->getTimestamp()) / 86400 / max(1, $orderCount - 1));
        $elapsedDays = (int)$last->diff($today)->format('%a');
        $moq = max(1, (int)$candidate['base_moq']);
        $available = max(0, (int)$candidate['qty_available']);
        if ($intervalDays < 7 || $available < $moq) {
            continue;
        }
        $averageQty = (int)ceil((int)$candidate['total_qty'] / $orderCount);
        $suggestedQty = min($available, max($moq, $averageQty));
        $candidate['interval_days'] = $intervalDays;
        $candidate['elapsed_days'] = $elapsedDays;
        $candidate['suggested_qty'] = $suggestedQty;
        $candidate['timing'] = $elapsedDays >= (int)floor($intervalDays * 0.8)
            ? 'احتمالاً زمان بررسی شارژ مجدد است'
            : 'برای سفارش بعدی زیر نظر داشته باشید';
        $restockSuggestions[] = $candidate;
    }
} catch (Throwable $e) {
    // عدم دسترسی به داده‌های تحلیلی نباید صفحه سفارش‌ها را از کار بیندازد.
    error_log('Customer restock suggestions unavailable: ' . $e->getMessage());
}


$pageTitle = 'سفارش‌های من | رابطی';
ob_start();
?>

<div class="rbt-orders" dir="rtl">

    <!-- ================= HEADER ================= -->
    <header class="rbt-ord-head">
        <div>
            <nav class="rbt-breadcrumb">
                <a href="/">خانه</a>
                <span class="rbt-bc-sep">/</span>
                <span>سفارش‌های من</span>
            </nav>
            <h1>سفارش‌های من</h1>
            <p class="rbt-ord-sub">
                <?= strtr((string)$totalCount, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']) ?> سفارش
                <?php if ($activeFilter !== 'all'): ?>
                    · <?= $h($filterGroups[$activeFilter]['label']) ?>
                <?php endif; ?>
                <?php if ($searchQ !== ''): ?>
                    · جستجو: «<?= $h($searchQ) ?>»
                <?php endif; ?>
            </p>
        </div>
        <!-- <a href="/marketer" class="rbt-btn rbt-btn-gold">دعوت به همکاری</a> -->
        <span class="rbt-ord-index" aria-hidden="true">RABETI / ORDERS</span>
    </header>

    <!-- ================= FLASH ================= -->
    <?php if ($flashSuccess): ?>
        <div class="rbt-flash rbt-flash-ok" role="status">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="m5 12 4 4L19 6" />
                <circle cx="12" cy="12" r="10" />
            </svg>
            <?= $h($flashSuccess) ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($_SESSION['reorder_report'])): $reorderNotice = $_SESSION['reorder_report'];
        unset($_SESSION['reorder_report']); ?>
        <div class="form-alert <?= !empty($reorderNotice['error']) ? 'error' : 'success' ?>" style="display:block;margin:12px 0;padding:12px;border-radius:8px;">
            <?php if (!empty($reorderNotice['error'])): ?>
                <?= $h($reorderNotice['message'] ?? 'تکرار سفارش انجام نشد.') ?>
            <?php else: ?>
                تکرار سفارش انجام شد؛ <?= number_format((int)($reorderNotice['added'] ?? 0)) ?> قلم به سبد اضافه شد.
                <?php if (!empty($reorderNotice['skipped_oos'])): ?> <?= number_format((int)$reorderNotice['skipped_oos']) ?> قلم به‌دلیل موجودی یا حداقل سفارش اضافه نشد.<?php endif; ?>
                <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($flashError): ?>
        <div class="rbt-flash rbt-flash-err" role="alert">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <circle cx="12" cy="12" r="10" />
                <path d="M12 8v5M12 16h.01" />
            </svg>
            <?= $h($flashError) ?>
        </div>
    <?php endif; ?>

    <?php if ($restockSuggestions): ?>
        <section aria-labelledby="rbt-restock-title" style="margin:18px 0 24px;padding:18px;border:1px solid #e8dfce;border-radius:16px;background:linear-gradient(135deg,#fffdf8,#f8f3e8);">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
                <div>
                    <h2 id="rbt-restock-title" style="margin:0 0 5px;font-size:17px;color:#25343a;">پیشنهاد هوشمند شارژ مجدد</h2>
                    <p style="margin:0;font-size:11.5px;line-height:1.9;color:#7b766b;">بر اساس سفارش‌های تحویل‌شده ۱۲ ماه اخیر؛ فقط کالاهای فعال با موجودی کافی نمایش داده می‌شوند.</p>
                </div>
                <span style="font-size:10px;color:#9b7a42;border:1px solid #e4d3b1;border-radius:30px;padding:5px 10px;">پیشنهاد، نه سفارش خودکار</span>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));gap:10px;">
                <?php foreach ($restockSuggestions as $suggestion): ?>
                    <article style="min-width:0;padding:13px;border:1px solid #eee6d8;border-radius:12px;background:#fff;">
                        <div style="font-size:13px;font-weight:700;color:#26363d;margin-bottom:7px;"><?= $h($suggestion['name']) ?></div>
                        <div style="font-size:10.5px;line-height:2;color:#777;">
                            <?= number_format((int)$suggestion['order_count']) ?> سفارش تحویل‌شده
                            · میانگین فاصله <?= number_format((int)$suggestion['interval_days']) ?> روز
                        </div>
                        <div style="font-size:11px;font-weight:700;color:#8b6a35;margin:5px 0 9px;"><?= $h($suggestion['timing']) ?></div>
                        <div style="font-size:10.5px;color:#59656a;margin-bottom:10px;">
                            مقدار پیشنهادی برای بررسی: <?= number_format((int)$suggestion['suggested_qty']) ?> <?= $h($suggestion['unit'] ?? 'واحد') ?>
                            <span style="display:block;color:#929292;">موجودی قابل سفارش فعلی: <?= number_format((int)$suggestion['qty_available']) ?></span>
                        </div>
                        <a href="/product/<?= rawurlencode((string)$suggestion['slug']) ?>" style="display:inline-flex;align-items:center;justify-content:center;min-height:36px;padding:0 13px;border-radius:9px;background:#20333b;color:#f5dfb3;font-size:11px;font-weight:700;">مشاهده و بررسی کالا</a>
                    </article>
                <?php endforeach; ?>
            </div>
            <p style="margin:12px 0 0;font-size:10px;line-height:1.8;color:#8a857a;">این برآورد از فاصله سفارش‌های قبلی و موجودی فعلی ساخته شده و تضمین‌کننده زمان نیاز یا موجودی هنگام خرید نیست. قیمت و شرایط نهایی فقط در سبد خرید و هنگام ثبت سفارش محاسبه می‌شود.</p>
        </section>
    <?php endif; ?>

    <!-- ================= FILTERS + SEARCH ================= -->
    <div class="rbt-filter-bar">

        <div class="rbt-pills-scroll">
            <?php foreach ($filterGroups as $key => $g):
                $isActive = ($activeFilter === $key);
                $urlParts = [];
                if ($key !== 'all') $urlParts[] = 'status=' . urlencode($key);
                if ($searchQ !== '') $urlParts[] = 'q=' . urlencode($searchQ);
                $url = '/account-orders' . ($urlParts ? ('?' . implode('&', $urlParts)) : '');
            ?>
                <a href="<?= $h($url) ?>" class="rbt-pill <?= $isActive ? 'is-active' : '' ?>">
                    <?= $h($g['label']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="get" action="/account-orders" class="rbt-search">
            <?php if ($activeFilter !== 'all'): ?>
                <input type="hidden" name="status" value="<?= $h($activeFilter) ?>">
            <?php endif; ?>

            <input type="text" name="q" value="<?= $h($searchQ) ?>"
                placeholder="جستجوی شماره سفارش…" dir="ltr">

            <?php if ($searchQ !== ''): ?>
                <a href="/account-orders<?= $activeFilter !== 'all' ? ('?status=' . urlencode($activeFilter)) : '' ?>"
                    class="rbt-search-clear" title="پاک‌کردن" aria-label="پاک‌کردن جستجو">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M6 6l12 12M18 6 6 18" />
                    </svg>
                </a>
            <?php endif; ?>

            <button type="submit" class="rbt-search-btn" aria-label="جستجو">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <circle cx="11" cy="11" r="7" />
                    <path d="m20 20-3.5-3.5" />
                </svg>
                <span>جستجو</span>
            </button>
        </form>

    </div>

    <!-- ================= ORDERS LIST ================= -->
    <?php if ($orders): ?>
        <div class="rbt-order-list">

            <?php foreach ($orders as $o):
                $fin = $orderFinancials[(int)$o['id']];
                $remaining  = $fin['remaining'];
                $hasPending = $fin['has_pending'];
                $isCreditor = ($remaining < 0);
                $isCancelled = ($o['status'] === 'cancelled');
                $isExpired = ($o['status'] === 'expired');
                $isClosed = ($isCancelled || $isExpired);
                $isAwaitingPayment = ($o['status'] === 'awaiting_payment');
                $orderShippingMethod = (string)($o['shipping_method'] ?? '');
                $orderShippingCalcMode = strtolower(trim((string)($o['shipping_calc_mode'] ?? '')));
                $orderCarrierFeeEstimate = max(0, (int)($o['carrier_fee_estimate'] ?? 0));
                $isOrderFreightCollect = (int)($o['shipping_fee'] ?? 0) === 0
                    && in_array($orderShippingMethod, ['peyk', 'tipax', 'barbari'], true)
                    && $orderShippingCalcMode !== 'free';
                $stepIdx = $statusStepIndex($o['status']);

                $canCancel = (
                    $o['status'] === 'awaiting_payment'
                    && $fin['paid'] === 0
                    && !$hasPending
                );

                $refundRequest = $refundRequestsByOrder[(int)$o['id']] ?? null;
                $hasOpenRefundRequest = $refundRequest
                    && in_array((string)$refundRequest['status'], ['pending', 'approved', 'partially_paid'], true);
                $canRequestRefund = (
                    $isCancelled
                    && $fin['paid'] > 0
                    && !$hasOpenRefundRequest
                    && (!$refundRequest || !in_array((string)$refundRequest['status'], ['paid', 'refunded'], true))
                );

                $canEdit = ($o['status'] === 'awaiting_payment' && $fin['paid'] === 0 && !$hasPending);

                $canReorder = (
                    $fin['paid'] > 0
                    && $remaining <= 0
                    && in_array($o['status'], [
                        'processing',
                        'packed',
                        'shipped',
                        'shipped-pik',
                        'shipped-post',
                        'shipped-barbari',
                        'shipped-tipax',
                        'delivered'
                    ], true)
                );

                $badgeClass = [
                    'awaiting_payment' => 'rbt-st-awaiting',
                    'pending_review'   => 'rbt-st-pending',
                    'processing'       => 'rbt-st-processing',
                    'packed'           => 'rbt-st-processing',
                    'shipped'          => 'rbt-st-shipped',
                    'shipped-pik'      => 'rbt-st-shipped',
                    'shipped-post'     => 'rbt-st-shipped',
                    'shipped-barbari'  => 'rbt-st-shipped',
                    'shipped-tipax'    => 'rbt-st-shipped',
                    'delivered'        => 'rbt-st-delivered',
                    'cancelled'        => 'rbt-st-cancelled',
                    'expired'          => 'rbt-st-cancelled',
                ][$o['status']] ?? 'rbt-st-pending';
            ?>
                <article class="rbt-order-card <?= $isCancelled ? 'is-cancelled' : ($isExpired ? 'is-expired' : '') ?>">

                    <!-- head -->
                    <div class="rbt-oc-head">
                        <div class="rbt-oc-id">
                            <b dir="ltr"><?= $h($o['order_number']) ?></b>
                            <small><?= $jalali($o['created_at'], true) ?></small>
                        </div>
                        <span class="rbt-badge <?= $badgeClass ?>">
                            <span class="rbt-badge-dot"></span>
                            <?= $h($statusLabels[$o['status']] ?? 'وضعیت نامشخص: [' . $o['status'] . ']') ?>
                        </span>
                    </div>

                    <!-- progress tracker -->
                    <?php if (!$isClosed): ?>
                        <div class="rbt-track" aria-hidden="true">
                            <?php
                            $trackLabels = ['پرداخت', 'تأیید مالی', 'پردازش', 'بسته‌بندی', 'ارسال', 'تحویل'];
                            foreach ($trackLabels as $i => $tl):
                                $cls = $i < $stepIdx ? 'is-done' : ($i === $stepIdx ? 'is-current' : '');
                            ?>
                                <div class="rbt-track-step <?= $cls ?>">
                                    <span class="rbt-track-dot">
                                        <?php if ($i < $stepIdx): ?>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                                                <path d="m5 12 4 4L19 6" />
                                            </svg>
                                        <?php endif; ?>
                                    </span>
                                    <small><?= $tl ?></small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- financials -->
                    <?php if (!$isExpired): ?>
                        <div class="rbt-oc-body">
                            <div class="rbt-oc-row">
                                <span>مبلغ فاکتور</span>
                                <b><?= $moneyFa((float)$o['total']) ?></b>
                            </div>
                            <?php if ($isOrderFreightCollect): ?>
                                <div class="rbt-oc-row">
                                    <span>هزینه حمل (پس‌کرایه)</span>
                                    <b><?= $orderCarrierFeeEstimate > 0 ? 'برآورد ' . $moneyFa($orderCarrierFeeEstimate) : 'طبق تعرفه شرکت حمل' ?></b>
                                </div>
                            <?php elseif ($orderShippingMethod === 'post' && (int)($o['shipping_fee'] ?? 0) > 0): ?>
                                <div class="rbt-oc-row">
                                    <span>هزینه پست (پرداخت آنلاین)</span>
                                    <b><?= $moneyFa((int)$o['shipping_fee']) ?></b>
                                </div>
                            <?php endif; ?>
                            <div class="rbt-oc-row">
                                <span>پرداخت تأییدشده</span>
                                <b class="rbt-ok"><?= $moneyFa($fin['paid']) ?></b>
                            </div>
                            <?php if ($hasPending): ?>
                                <div class="rbt-oc-row">
                                    <span>در انتظار بررسی مالی</span>
                                    <b class="rbt-warn"><?= $moneyFa($fin['pending']) ?></b>
                                </div>
                            <?php endif; ?>
                            <div class="rbt-oc-row rbt-oc-total">
                                <span>مانده بدهی</span>
                                <?php if ($remaining > 0): ?>
                                    <b class="rbt-debt"><?= $moneyFa($remaining) ?></b>
                                <?php elseif ($isCreditor): ?>
                                    <b class="rbt-ok">بستانکار: <?= $moneyFa(abs($remaining)) ?></b>
                                <?php else: ?>
                                    <b class="rbt-ok">تسویه کامل ✓</b>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- actions -->
                    <div class="rbt-oc-actions">
                        <?php if ($isExpired): ?>
                            <span class="rbt-btn rbt-btn-disabled" role="status">مهلت پرداخت این سفارش به پایان رسیده و سفارش منقضی شده است.</span>
                        <?php elseif ($isCancelled): ?>
                            <span class="rbt-btn rbt-btn-disabled">این سفارش لغو شده است</span>
                            <?php if ($refundRequest): ?>
                                <div class="rbt-refund-status" style="flex-basis:100%;padding:12px 14px;border:1px solid #e6e9ef;border-radius:12px;background:#fafbfc;">
                                    <strong>درخواست استرداد: <?= $h($refundRequest['request_number']) ?></strong>
                                    <span style="display:block;margin-top:5px;font-size:13px;color:#596579;">
                                        وضعیت:
                                        <?= $h([
                                            'pending' => 'در انتظار بررسی حسابداری',
                                            'approved' => 'تأیید شده؛ در انتظار پرداخت',
                                            'partially_paid' => 'بخشی از مبلغ پرداخت شده',
                                            'paid' => 'پرداخت کامل انجام شده',
                                            'refunded' => 'استرداد تکمیل شده',
                                            'rejected' => 'درخواست رد شده',
                                            'cancelled_by_customer' => 'درخواست لغو شده',
                                        ][$refundRequest['status']] ?? $refundRequest['status']) ?>
                                        · مبلغ درخواست: <?= $moneyFa((int)$refundRequest['refund_amount']) ?>
                                        · پرداخت‌شده: <?= $moneyFa((int)$refundRequest['paid_total']) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            <?php if ($canRequestRefund): ?>
                                <details class="rbt-refund-request" style="flex-basis:100%;border:1px solid #e6e9ef;border-radius:14px;padding:14px;background:#fff;">
                                    <summary style="cursor:pointer;font-weight:700;color:#7a5415;">درخواست بازگشت وجه این سفارش</summary>
                                    <p style="font-size:13px;line-height:1.9;color:#64748b;margin:10px 0;">
                                        چون سفارش لغو شده و پرداخت تأییدشده دارد، می‌توانید درخواست بازگشت وجه ثبت کنید.
                                        مبلغ نهایی پس از تطبیق سوابق مالی توسط حسابداری مشخص می‌شود.
                                    </p>
                                    <form method="post" action="/account-orders" class="rbt-refund-form" data-refund-form style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="request_refund">
                                        <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                        <input type="hidden" name="back_query" value="<?= $h($backQuery) ?>">

                                        <div style="grid-column:1/-1;background:#fff8e8;border:1px solid #f0dfb8;border-radius:11px;padding:12px;font-size:12px;line-height:2;color:#70531e;">
                                            <strong>نکته مهم درباره مقصد بازگشت وجه</strong><br>
                                            اگر بازگشت وجه بانکی می‌خواهید، شماره کارت یا شبای <strong>همان حسابی</strong> را وارد کنید که خرید را با آن پرداخت کرده‌اید. اگر مبلغ خرید را نقدی پرداخت کرده‌اید و می‌خواهید حضوری دریافت کنید، گزینه «دریافت نقدی حضوری» را انتخاب کنید.
                                        </div>

                                        <div style="grid-column:1/-1;">
                                            <strong style="display:block;margin-bottom:8px;font-size:13px;">روش دریافت وجه را انتخاب کنید</strong>
                                            <div style="display:flex;flex-wrap:wrap;gap:8px;">
                                                <label class="rbt-refund-method-option" style="display:flex;align-items:center;gap:7px;padding:9px 12px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;font-size:12px;cursor:pointer;"><input type="radio" name="refund_method" value="sheba" checked> واریز به شبا</label>
                                                <label class="rbt-refund-method-option" style="display:flex;align-items:center;gap:7px;padding:9px 12px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;font-size:12px;cursor:pointer;"><input type="radio" name="refund_method" value="card_to_card"> کارت به کارت</label>
                                                <label class="rbt-refund-method-option" style="display:flex;align-items:center;gap:7px;padding:9px 12px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;font-size:12px;cursor:pointer;"><input type="radio" name="refund_method" value="cash"> دریافت نقدی حضوری</label>
                                            </div>
                                        </div>

                                        <label style="display:grid;gap:5px;font-size:13px;">نام صاحب حساب / دریافت‌کننده وجه
                                            <input required maxlength="100" name="account_holder" autocomplete="name" placeholder="نام و نام خانوادگی" style="width:100%;padding:10px;border:1px solid #d8dee8;border-radius:9px;">
                                        </label>

                                        <div data-refund-fields="sheba" style="display:contents;">
                                            <label style="display:grid;gap:5px;font-size:13px;">شماره شبا
                                                <div class="rbt-iban-entry" style="display:flex;align-items:center;gap:0;direction:ltr;border:1px solid #d8dee8;border-radius:9px;overflow:hidden;background:#fff;">
                                                    <span aria-hidden="true" style="padding:10px 12px;background:#f1f5f9;border-right:1px solid #d8dee8;font-weight:800;letter-spacing:1px;color:#334155;">IR</span>
                                                    <input name="iban" inputmode="numeric" dir="ltr" maxlength="29" autocomplete="off" placeholder="0000 0000 0000 0000 0000 0000" aria-label="۲۴ رقم شماره شبا پس از IR" style="flex:1;min-width:0;padding:10px;border:0;outline:none;letter-spacing:1px;">
                                                </div>
                                                <small style="color:#64748b;line-height:1.8;">۲۴ رقم شبا را وارد کنید؛ IR ثابت است. فاصله‌ها خودکار درج می‌شوند. شماره حساب یا شماره کارت جایگزین شبا نیست.</small>
                                                <small data-iban-status aria-live="polite" style="display:block;min-height:20px;color:#64748b;font-size:11px;"></small>
                                            </label>
                                        </div>

                                        <div data-refund-fields="card_to_card" style="display:none;">
                                            <label style="display:grid;gap:5px;font-size:13px;">شماره کارت ۱۶ رقمی
                                                <input name="card_number" inputmode="numeric" dir="ltr" maxlength="23" autocomplete="off" placeholder="0000 - 0000 - 0000 - 0000" disabled style="width:100%;padding:10px;border:1px solid #d8dee8;border-radius:9px;">
                                            </label>
                                        </div>

                                        <div data-refund-fields="bank" style="display:contents;">
                                            <label style="display:grid;gap:5px;font-size:13px;">نام بانک (اختیاری)
                                                <input name="bank_name" maxlength="60" placeholder="نام بانک" style="width:100%;padding:10px;border:1px solid #d8dee8;border-radius:9px;">
                                            </label>
                                            <label style="display:grid;gap:5px;font-size:13px;">شماره حساب (اختیاری)
                                                <input name="account_number" maxlength="30" inputmode="numeric" dir="ltr" placeholder="شماره حساب" style="width:100%;padding:10px;border:1px solid #d8dee8;border-radius:9px;">
                                            </label>
                                        </div>

                                        <div data-refund-fields="cash" style="display:none;grid-column:1/-1;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:11px;font-size:12px;line-height:1.9;color:#166534;">
                                            دریافت وجه به‌صورت نقدی و حضوری درخواست می‌شود. زمان و محل تحویل پس از بررسی درخواست توسط واحد مالی با شما هماهنگ خواهد شد.
                                        </div>

                                        <label style="display:grid;gap:5px;font-size:13px;grid-column:1/-1;">توضیح درخواست (اختیاری)
                                            <textarea name="reason" maxlength="2000" rows="2" placeholder="در صورت نیاز توضیحی بنویسید" style="width:100%;padding:10px;border:1px solid #d8dee8;border-radius:9px;"></textarea>
                                        </label>

                                        <div style="grid-column:1/-1;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px;font-size:12px;line-height:2;color:#475569;">
                                            <strong>اقرارنامه و رضایت مشتری — نسخه ۱.۱</strong><br>
                                            با ثبت این درخواست، اعلام می‌کنم لغو سفارش به درخواست خودم انجام شده و تقاضای بازگشت وجه تأییدشده را دارم. در روش بانکی، اطلاعات مقصد متعلق به همان حسابی است که خرید با آن پرداخت شده است؛ در روش نقدی، درخواست تحویل حضوری وجه را دارم. مبلغ نهایی پس از بررسی حسابداری تعیین می‌شود و ثبت درخواست به‌معنای انتقال یا تحویل وجه نیست. تسویه فقط پس از انجام و تأیید مالی قطعی خواهد بود.
                                            <label style="display:flex;align-items:flex-start;gap:8px;margin-top:8px;font-weight:700;">
                                                <input type="checkbox" name="declaration_accept" value="1" required style="margin-top:5px;">
                                                متن اقرارنامه را خواندم و با آگاهی تأیید می‌کنم.
                                            </label>
                                        </div>
                                        <button type="submit" class="rbt-btn rbt-btn-gold" style="grid-column:1/-1;justify-content:center;">ثبت درخواست استرداد وجه</button>
                                    </form>
                                    <script>
                                        (function() {
                                            const form = document.currentScript.previousElementSibling;
                                            if (!form || !form.matches('[data-refund-form]')) return;
                                            const radios = form.querySelectorAll('input[name="refund_method"]');
                                            const iban = form.querySelector('[name="iban"]');
                                            const card = form.querySelector('[name="card_number"]');
                                            const bankFields = form.querySelector('[data-refund-fields="bank"]');
                                            const toEnglishDigits = value => String(value)
                                                .replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
                                                .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
                                            const ibanStatus = form.querySelector('[data-iban-status]');
                                            const ibanDigits = value => toEnglishDigits(value.toUpperCase().replace(/^IR\s*/i, '')).replace(/\D/g, '').slice(0, 24);
                                            const formatIban = value => ibanDigits(value).replace(/(\d{4})(?=\d)/g, '$1 ').trim();
                                            const ibanMod97Valid = digits => {
                                                if (!/^\d{24}$/.test(digits)) return false;
                                                const reordered = digits.slice(2) + '1827' + digits.slice(0, 2);
                                                let remainder = 0;
                                                for (const digit of reordered) remainder = (remainder * 10 + Number(digit)) % 97;
                                                return remainder === 1;
                                            };
                                            const updateIbanStatus = () => {
                                                const digits = ibanDigits(iban.value);
                                                if (!digits.length) {
                                                    ibanStatus.textContent = '۲۴ رقم پس از IR وارد کنید.';
                                                    ibanStatus.style.color = '#64748b';
                                                } else if (digits.length < 24) {
                                                    ibanStatus.textContent = (24 - digits.length) + ' رقم دیگر باقی مانده است.';
                                                    ibanStatus.style.color = '#a16207';
                                                } else if (ibanMod97Valid(digits)) {
                                                    ibanStatus.textContent = 'ساختار و رقم کنترلی شبا معتبر است.';
                                                    ibanStatus.style.color = '#15803d';
                                                } else {
                                                    ibanStatus.textContent = '۲۴ رقم وارد شده، اما رقم کنترلی شبا معتبر نیست؛ شبا را از همراه‌بانک کپی کنید.';
                                                    ibanStatus.style.color = '#b91c1c';
                                                }
                                            };
                                            iban.addEventListener('input', () => {
                                                const before = iban.value;
                                                const cursor = iban.selectionStart ?? before.length;
                                                const digitsBefore = ibanDigits(before.slice(0, cursor)).length;
                                                const formatted = formatIban(before);
                                                iban.value = formatted;
                                                let pos = 0,
                                                    seen = 0;
                                                while (pos < formatted.length && seen < digitsBefore) {
                                                    if (/\d/.test(formatted[pos])) seen++;
                                                    pos++;
                                                }
                                                if (formatted[pos] === ' ') pos++;
                                                try {
                                                    iban.setSelectionRange(pos, pos);
                                                } catch (_) {}
                                                updateIbanStatus();
                                            });
                                            iban.addEventListener('blur', updateIbanStatus);

                                            function sync() {
                                                const method = form.querySelector('input[name="refund_method"]:checked')?.value || 'sheba';
                                                const shebaBox = form.querySelector('[data-refund-fields="sheba"]');
                                                const cardBox = form.querySelector('[data-refund-fields="card_to_card"]');
                                                const cashBox = form.querySelector('[data-refund-fields="cash"]');
                                                shebaBox.style.display = method === 'sheba' ? 'contents' : 'none';
                                                cardBox.style.display = method === 'card_to_card' ? 'block' : 'none';
                                                cashBox.style.display = method === 'cash' ? 'block' : 'none';
                                                bankFields.style.display = method === 'cash' ? 'none' : 'contents';
                                                bankFields.querySelectorAll('input').forEach(input => {
                                                    input.disabled = method === 'cash';
                                                });
                                                iban.disabled = method !== 'sheba';
                                                iban.required = method === 'sheba';
                                                card.disabled = method !== 'card_to_card';
                                                card.required = method === 'card_to_card';
                                            }
                                            radios.forEach(radio => radio.addEventListener('change', sync));
                                            sync();
                                            form.addEventListener('submit', event => {
                                                if (form.querySelector('input[name="refund_method"]:checked')?.value !== 'sheba') return;
                                                const digits = ibanDigits(iban.value);
                                                if (digits.length !== 24) {
                                                    event.preventDefault();
                                                    ibanStatus.textContent = 'شماره شبا ناقص است؛ باید دقیقاً ۲۴ رقم پس از IR وارد شود.';
                                                    ibanStatus.style.color = '#b91c1c';
                                                    iban.focus();
                                                    return;
                                                }
                                                if (!ibanMod97Valid(digits)) {
                                                    event.preventDefault();
                                                    ibanStatus.textContent = '۲۴ رقم وارد شده، اما شبا از نظر رقم کنترلی معتبر نیست. لطفاً شبا را از همراه‌بانک کپی کنید.';
                                                    ibanStatus.style.color = '#b91c1c';
                                                    iban.focus();
                                                    return;
                                                }
                                                iban.value = digits;
                                            });
                                        })();
                                    </script>
                                </details>
                            <?php elseif ($hasOpenRefundRequest): ?>
                                <span class="rbt-btn rbt-btn-disabled">درخواست استرداد در حال بررسی است</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if ($isAwaitingPayment): ?>
                                <a href="/payment?order=<?= $h($o['order_number']) ?>" class="rbt-btn rbt-btn-gold">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                        <rect x="3" y="6" width="18" height="13" rx="2" />
                                        <path d="M3 10h18M7 15h4" />
                                    </svg>
                                    پرداخت سفارش (<?= $moneyFa((float)$o['total']) ?>)
                                </a>
                            <?php elseif ($remaining > 0 && !$hasPending): ?>
                                <a href="/payment?order=<?= $h($o['order_number']) ?>" class="rbt-btn rbt-btn-gold">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                        <rect x="3" y="6" width="18" height="13" rx="2" />
                                        <path d="M3 10h18M7 15h4" />
                                    </svg>
                                    پرداخت مانده (<?= $moneyFa($remaining) ?>)
                                </a>
                            <?php elseif ($hasPending): ?>
                                <a href="/payment?order=<?= $h($o['order_number']) ?>" class="rbt-btn rbt-btn-ghost">
                                    پیگیری پرداخت در انتظار بررسی
                                </a>
                            <?php elseif ($isCreditor): ?>
                                <span class="rbt-btn rbt-btn-disabled">✓ بستانکار — نیازی به پرداخت نیست</span>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($o['invoice_number'] && !$isClosed): ?>
                            <a href="/invoice-print?inv=<?= $h($o['invoice_number']) ?>"
                                target="_blank" class="rbt-btn rbt-btn-ghost">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                    <path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z" />
                                    <path d="M9 8h6M9 12h6" />
                                </svg>
                                فاکتور
                            </a>
                        <?php endif; ?>

                        <?php if ($canEdit): ?>
                            <form method="post" action="/account-orders" class="rbt-inline-form js-edit-order-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="edit_order">
                                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                <input type="hidden" name="back_query" value="<?= $h($backQuery) ?>">
                                <button type="submit" class="rbt-btn rbt-btn-ghost">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
                                    </svg>
                                    ویرایش سفارش
                                </button>
                            </form>
                        <?php endif; ?>

                        <?php if ($canCancel): ?>
                            <form method="post" action="/account-orders" class="rbt-inline-form js-cancel-order-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="cancel_order">
                                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                <input type="hidden" name="back_query" value="<?= $h($backQuery) ?>">
                                <button type="submit" class="rbt-btn rbt-btn-danger">لغو سفارش</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($canReorder): ?>
                            <form method="post" action="/api/reorder" class="rbt-inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                <button type="submit" class="rbt-btn rbt-btn-ghost">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                        <path d="M3 12a9 9 0 1 0 3-6.7L3 8" />
                                        <path d="M3 3v5h5" />
                                    </svg>
                                    تکرار سفارش
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>

                </article>
            <?php endforeach; ?>

        </div>

        <!-- ================= PAGINATION ================= -->
        <?php if ($totalPages > 1): ?>
            <nav class="rbt-pagination">
                <?php
                $mkUrl = static function (int $p) use ($activeFilter, $searchQ): string {
                    $parts = ['page=' . $p];

                    if ($activeFilter !== 'all') {
                        $parts[] = 'status=' . urlencode($activeFilter);
                    }

                    if ($searchQ !== '') {
                        $parts[] = 'q=' . urlencode($searchQ);
                    }

                    return '/account-orders?' . implode('&', $parts);
                };
                ?>

                <?php if ($page > 1): ?>
                    <a href="<?= $h($mkUrl($page - 1)) ?>" class="rbt-page-btn">
                        ‹ قبلی
                    </a>
                <?php endif; ?>

                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <a href="<?= $h($mkUrl($p)) ?>"
                        class="rbt-page-btn <?= $p === $page ? 'is-active' : '' ?>">
                        <?= strtr((string)$p, [
                            '0' => '۰',
                            '1' => '۱',
                            '2' => '۲',
                            '3' => '۳',
                            '4' => '۴',
                            '5' => '۵',
                            '6' => '۶',
                            '7' => '۷',
                            '8' => '۸',
                            '9' => '۹'
                        ]) ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= $h($mkUrl($page + 1)) ?>" class="rbt-page-btn">
                        بعدی ›
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

        <!-- ================= EMPTY STATE ================= -->
        <div class="rbt-empty">
            <div class="rbt-empty-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4">
                    <path d="M12 2 3 7v10l9 5 9-5V7l-9-5Z" />
                    <path d="M12 22V12M3 7l9 5 9-5" />
                </svg>
            </div>
            <?php if ($activeFilter !== 'all' || $searchQ !== ''): ?>
                <h2>سفارشی با این فیلتر یافت نشد</h2>
                <p>می‌توانید فیلترها را تغییر دهید یا جستجو را پاک کنید.</p>
                <a href="/account-orders" class="rbt-btn rbt-btn-gold">نمایش همه سفارش‌ها</a>
            <?php else: ?>
                <h2>هنوز سفارشی ثبت نکرده‌اید</h2>
                <p>اولین سفارش عمده خود را همین حالا ثبت کنید.</p>
                <a href="/products" class="rbt-btn rbt-btn-gold">شروع خرید</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>


<dialog class="rbt-cancel-dialog" id="rbtCancelDialog" aria-labelledby="rbtCancelTitle">
    <div class="rbt-cancel-dialog-icon" aria-hidden="true">!</div>
    <h2 id="rbtCancelTitle">لغو سفارش</h2>
    <p>
        آیا از لغو این سفارش مطمئن هستید؟
        <strong>این عملیات قابل بازگشت نیست</strong> و سفارش به‌طور کامل از سیستم حذف می‌شود.
        موجودی رزروشده نیز آزاد خواهد شد.
    </p>
    <div class="rbt-cancel-dialog-actions">
        <button type="button" class="rbt-btn rbt-btn-ghost" data-cancel-dismiss>انصراف</button>
        <button type="button" class="rbt-btn rbt-btn-danger" data-cancel-confirm>بله، لغو و حذف سفارش</button>
    </div>
</dialog>

<dialog class="rbt-cancel-dialog" id="rbtEditDialog" aria-labelledby="rbtEditTitle">
    <div class="rbt-cancel-dialog-icon" aria-hidden="true" style="background:#eaf1f5;color:#2c5d78;">✎</div>
    <h2 id="rbtEditTitle">ویرایش سفارش</h2>
    <p>
        به صفحه ویرایش سبد سفارش منتقل می‌شوید. می‌توانید تعداد اقلام را تغییر دهید،
        قلمی را حذف یا محصول جدیدی اضافه کنید.
        <br>
        <strong>سفارش فعلی حفظ می‌شود</strong> و با ذخیره تغییرات، همان سفارش و همان فاکتور به‌روزرسانی می‌شوند.
    </p>
    <div class="rbt-cancel-dialog-actions">
        <button type="button" class="rbt-btn rbt-btn-ghost" data-edit-dismiss>انصراف</button>
        <button type="button" class="rbt-btn rbt-btn-gold" data-edit-confirm>بله، ویرایش سفارش</button>
    </div>
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('rbtCancelDialog');
        if (!dialog || typeof dialog.showModal !== 'function') return;

        let activeForm = null;
        let approvedForm = null;

        document.querySelectorAll('.js-cancel-order-form').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (approvedForm === form) {
                    approvedForm = null;
                    return;
                }
                event.preventDefault();
                activeForm = form;
                dialog.showModal();
            });
        });

        dialog.querySelector('[data-cancel-dismiss]')?.addEventListener('click', () => {
            dialog.close();
            activeForm = null;
        });

        dialog.querySelector('[data-cancel-confirm]')?.addEventListener('click', () => {
            if (!activeForm) return;
            const form = activeForm;
            activeForm = null;
            approvedForm = form;
            dialog.close();
            form.requestSubmit();
        });

        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
                activeForm = null;
            }
        });
    })();

    (() => {
        const dialog = document.getElementById('rbtEditDialog');
        if (!dialog || typeof dialog.showModal !== 'function') return;

        let activeForm = null;
        let approvedForm = null;

        document.querySelectorAll('.js-edit-order-form').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (approvedForm === form) {
                    approvedForm = null;
                    return;
                }
                event.preventDefault();
                activeForm = form;
                dialog.showModal();
            });
        });

        dialog.querySelector('[data-edit-dismiss]')?.addEventListener('click', () => {
            dialog.close();
            activeForm = null;
        });

        dialog.querySelector('[data-edit-confirm]')?.addEventListener('click', () => {
            if (!activeForm) return;
            const form = activeForm;
            activeForm = null;
            approvedForm = form;
            dialog.close();
            form.requestSubmit();
        });

        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
                activeForm = null;
            }
        });
    })();
</script>

<style>
    /* =========================================================  
       RABETI ORDERS — LUXURY DARK & GOLD  
    ========================================================= */

    @font-face {
        font-family: 'Vazirmatn';
        src: url('/fonts/Vazirmatn-Medium.woff2') format('woff2');
        font-weight: 500;
        font-style: normal;
        font-display: swap;
    }

    @font-face {
        font-family: 'Vazirmatn';
        src: url('/fonts/Vazirmatn-Bold.woff2') format('woff2');
        font-weight: 700;
        font-style: normal;
        font-display: swap;
    }

    .rbt-orders {
        --rbt-ink: #0e1a20;
        --rbt-ink-2: #14242c;
        --rbt-gold: #c9a35c;
        --rbt-gold-soft: #e6cf9e;
        --rbt-text: #22333b;
        --rbt-muted: #7d8a90;
        --rbt-border: #e9e4da;

        direction: rtl;
        width: 100%;
        max-width: 1100px;
        margin: 0 auto;
        padding: 0 28px 60px;
        color: var(--rbt-text);
        font-family: 'Vazirmatn', Tahoma, sans-serif;
        box-sizing: border-box;
    }

    .rbt-orders *,
    .rbt-orders *::before,
    .rbt-orders *::after {
        box-sizing: border-box;
    }

    .rbt-orders a {
        text-decoration: none;
    }

    .rbt-orders button,
    .rbt-orders input {
        font: inherit;
    }

    /* ================= HEADER ================= */

    .rbt-ord-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        gap: 16px;
        padding: 26px 0 20px;
        border-bottom: 1px solid var(--rbt-border);
        margin-bottom: 20px;
    }

    .rbt-breadcrumb {
        font-size: 11px;
        color: var(--rbt-muted);
        margin-bottom: 10px;
    }

    .rbt-breadcrumb a {
        color: var(--rbt-gold);
    }

    .rbt-bc-sep {
        margin: 0 6px;
        color: #c9c2b2;
    }

    .rbt-ord-head h1 {
        font-size: clamp(24px, 3vw, 32px);
        font-weight: 700;
        margin: 0 0 6px;
        color: var(--rbt-text);
        letter-spacing: -.4px;
    }

    .rbt-ord-sub {
        font-size: 12.5px;
        color: var(--rbt-muted);
        margin: 0;
    }

    .rbt-ord-index {
        font: 700 9px Arial, sans-serif;
        letter-spacing: 2.5px;
        color: #c9c2b2;
        white-space: nowrap;
        padding-bottom: 6px;
    }

    /* ================= FLASH ================= */

    .rbt-flash {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 13px 16px;
        border-radius: 12px;
        font-size: 12.5px;
        font-weight: 500;
        margin-bottom: 16px;
    }

    .rbt-flash svg {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
    }

    .rbt-flash-ok {
        background: #eef6f0;
        border: 1px solid #cfe5d6;
        color: #2c6e4a;
    }

    .rbt-flash-err {
        background: #fdf0ec;
        border: 1px solid #f2d4c8;
        color: #a04a2c;
    }

    /* ================= FILTER BAR ================= */

    .rbt-filter-bar {
        display: flex;
        flex-direction: column;
        gap: 14px;
        margin-bottom: 26px;
    }

    .rbt-pills-scroll {
        display: flex;
        gap: 8px;
        overflow-x: auto;
        padding-bottom: 6px;
        scrollbar-width: none;
        -ms-overflow-style: none;
        -webkit-overflow-scrolling: touch;
    }

    .rbt-pills-scroll::-webkit-scrollbar {
        display: none;
    }

    .rbt-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 9px 18px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 500;
        white-space: nowrap;
        border: 1px solid var(--rbt-border);
        color: var(--rbt-muted);
        background: #fff;
        transition: all .2s ease;
    }

    .rbt-pill:hover {
        border-color: #d5cbb6;
        color: var(--rbt-text);
    }

    .rbt-pill.is-active {
        background: linear-gradient(135deg, #15262f, #0e1a20);
        color: var(--rbt-gold-soft);
        border-color: transparent;
        box-shadow: 0 6px 16px rgba(14, 26, 32, .25);
    }

    /* ================= SEARCH ================= */

    .rbt-search {
        display: flex;
        align-items: center;
        gap: 8px;
        background: #fff;
        border: 1px solid var(--rbt-border);
        border-radius: 14px;
        padding: 6px;
        transition: border-color .2s, box-shadow .2s;
    }

    .rbt-search:focus-within {
        border-color: var(--rbt-gold);
        box-shadow: 0 0 0 3px rgba(201, 163, 92, .14);
    }

    .rbt-search input {
        flex: 1;
        min-width: 0;
        border: 0;
        outline: none;
        background: transparent;
        padding: 10px 14px;
        font-size: 13px;
        color: var(--rbt-text);
        text-align: right;
    }

    .rbt-search input::placeholder {
        color: #b0b6b4;
        font-size: 12px;
    }

    .rbt-search-clear {
        display: grid;
        place-items: center;
        width: 32px;
        height: 32px;
        flex-shrink: 0;
        border-radius: 8px;
        color: #a8b2b6;
        transition: background .2s, color .2s;
    }

    .rbt-search-clear:hover {
        background: #f6f2ea;
        color: var(--rbt-text);
    }

    .rbt-search-clear svg {
        width: 15px;
        height: 15px;
    }

    .rbt-search-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        flex-shrink: 0;
        min-height: 42px;
        padding: 0 20px;
        border: 0;
        border-radius: 10px;
        background: linear-gradient(135deg, #d9b878, #b08a45);
        color: #0e1a20;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: transform .2s, box-shadow .2s;
    }

    .rbt-search-btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 18px rgba(201, 163, 92, .35);
    }

    .rbt-search-btn svg {
        width: 16px;
        height: 16px;
    }

    /* ================= ORDER CARDS ================= */

    .rbt-order-list {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .rbt-order-card {
        background: #fff;
        border: 1px solid var(--rbt-border);
        border-radius: 18px;
        padding: 24px 26px;
        position: relative;
        overflow: hidden;
        transition: transform .25s, box-shadow .25s, border-color .25s;
    }

    .rbt-order-card::before {
        content: '';
        position: absolute;
        top: 0;
        right: 0;
        left: 0;
        height: 3px;
        background: linear-gradient(90deg, var(--rbt-gold), transparent);
        opacity: 0;
        transition: opacity .25s;
    }

    .rbt-order-card:hover {
        transform: translateY(-3px);
        border-color: #ddd2bd;
        box-shadow: 0 16px 36px rgba(30, 40, 45, .09);
    }

    .rbt-order-card:hover::before {
        opacity: 1;
    }

    .rbt-order-card.is-cancelled {
        opacity: .75;
    }

    .rbt-order-card.is-cancelled::before {
        background: linear-gradient(90deg, #c98, transparent);
        opacity: .5;
    }

    /* head */
    .rbt-oc-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 14px;
        margin-bottom: 18px;
    }

    .rbt-oc-id {
        display: flex;
        flex-direction: column;
        gap: 5px;
        min-width: 0;
    }

    .rbt-oc-id b {
        font-size: 15px;
        font-weight: 700;
        color: var(--rbt-ink);
        font-family: Arial, sans-serif;
        letter-spacing: .3px;
    }

    .rbt-oc-id small {
        font-size: 11px;
        color: var(--rbt-muted);
    }

    /* status badges */
    .rbt-badge {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 14px;
        border-radius: 50px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
        flex-shrink: 0;
    }

    .rbt-badge-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: currentColor;
    }

    .rbt-st-awaiting {
        background: #fff4e6;
        color: #b06a1c;
        border: 1px dashed #e8c9a0;
    }

    .rbt-st-awaiting .rbt-badge-dot {
        animation: rbtPulse 1.6s ease-in-out infinite;
    }

    .rbt-st-pending {
        background: #fdf3e3;
        color: #a06a1c;
    }

    .rbt-st-pending .rbt-badge-dot {
        animation: rbtPulse 1.6s ease-in-out infinite;
    }

    .rbt-st-processing {
        background: #eaf1f5;
        color: #2c5d78;
    }

    .rbt-st-shipped {
        background: #efe9f7;
        color: #5d4a8a;
    }

    .rbt-st-delivered {
        background: #e9f5ee;
        color: #2c6e4a;
    }

    .rbt-st-cancelled {
        background: #f5efec;
        color: #96503c;
    }

    @keyframes rbtPulse {

        0%,
        100% {
            box-shadow: 0 0 0 0 rgba(160, 106, 28, .35);
        }

        50% {
            box-shadow: 0 0 0 5px rgba(160, 106, 28, 0);
        }
    }

    /* progress tracker */
    .rbt-track {
        display: flex;
        align-items: flex-start;
        margin-bottom: 20px;
        padding: 14px 6px 4px;
        border-radius: 12px;
        background: #faf8f4;
        border: 1px solid #f0ebe0;
        overflow: hidden;
    }

    .rbt-track-step {
        flex: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 7px;
        position: relative;
        text-align: center;
    }

    .rbt-track-step::before {
        content: '';
        position: absolute;
        top: 9px;
        left: 50%;
        width: 100%;
        height: 2px;
        background: #e5ddcc;
    }

    .rbt-track-step:first-child::before {
        display: none;
    }

    .rbt-track-step.is-done::before,
    .rbt-track-step.is-current::before {
        background: linear-gradient(90deg, #d9b878, var(--rbt-gold));
    }

    .rbt-track-dot {
        position: relative;
        z-index: 1;
        width: 20px;
        height: 20px;
        border-radius: 50%;
        display: grid;
        place-items: center;
        background: #fff;
        border: 2px solid #e0d7c4;
        color: #fff;
    }

    .rbt-track-dot svg {
        width: 11px;
        height: 11px;
    }

    .rbt-track-step.is-done .rbt-track-dot {
        background: var(--rbt-gold);
        border-color: var(--rbt-gold);
    }

    .rbt-track-step.is-current .rbt-track-dot {
        background: var(--rbt-ink);
        border-color: var(--rbt-gold);
        box-shadow: 0 0 0 4px rgba(201, 163, 92, .2);
    }

    .rbt-track-step small {
        font-size: 9.5px;
        color: #a8a294;
        white-space: nowrap;
    }

    .rbt-track-step.is-done small,
    .rbt-track-step.is-current small {
        color: var(--rbt-ink);
        font-weight: 700;
    }

    /* financials */
    .rbt-oc-body {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
        gap: 10px 24px;
        padding: 16px 0;
        border-top: 1px solid var(--rbt-border);
        border-bottom: 1px solid var(--rbt-border);
        margin-bottom: 16px;
    }

    .rbt-oc-row {
        display: flex;
        flex-direction: column;
        gap: 5px;
    }

    .rbt-oc-row span {
        font-size: 10.5px;
        color: var(--rbt-muted);
    }

    .rbt-oc-row b {
        font-size: 13.5px;
        font-weight: 700;
        color: var(--rbt-text);
        font-variant-numeric: tabular-nums;
    }

    .rbt-oc-row .rbt-ok {
        color: #2c6e4a;
    }

    .rbt-oc-row .rbt-warn {
        color: #a06a1c;
    }

    .rbt-oc-row .rbt-debt {
        color: #a04a2c;
    }

    .rbt-oc-total b {
        font-size: 14.5px;
    }

    /* actions */
    .rbt-oc-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 9px;
    }

    .rbt-inline-form {
        display: inline-flex;
        margin: 0;
    }

    .rbt-cancel-dialog {
        width: min(420px, calc(100% - 32px));
        padding: 28px;
        border: 1px solid #e9e4da;
        border-radius: 20px;
        color: #22333b;
        text-align: center;
        font-family: 'Vazirmatn', Tahoma, sans-serif;
        box-shadow: 0 24px 80px rgba(14, 26, 32, .24);
    }

    .rbt-cancel-dialog::backdrop {
        background: rgba(10, 20, 25, .48);
        backdrop-filter: blur(3px);
    }

    .rbt-cancel-dialog-icon {
        display: grid;
        place-items: center;
        width: 46px;
        height: 46px;
        margin: 0 auto 14px;
        border-radius: 50%;
        background: #fdf0ec;
        color: #a04a2c;
        font-size: 24px;
        font-weight: 700;
    }

    .rbt-cancel-dialog h2 {
        margin: 0 0 8px;
        font-size: 17px;
    }

    .rbt-cancel-dialog p {
        margin: 0 0 22px;
        color: #7d8a90;
        font-size: 12.5px;
        line-height: 1.9;
    }

    .rbt-cancel-dialog-actions {
        display: flex;
        justify-content: center;
        gap: 9px;
    }

    .rbt-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 42px;
        padding: 0 18px;
        border-radius: 10px;
        font-size: 12px;
        font-weight: 700;
        border: 1px solid transparent;
        font-family: inherit;
        cursor: pointer;
        transition: transform .2s, box-shadow .2s, background .2s, border-color .2s, color .2s;
    }

    .rbt-btn svg {
        width: 16px;
        height: 16px;
        flex-shrink: 0;
    }

    .rbt-btn-gold {
        background: linear-gradient(135deg, #d9b878, #b08a45);
        color: #0e1a20;
    }

    .rbt-btn-gold:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 18px rgba(201, 163, 92, .35);
    }

    .rbt-btn-ghost {
        background: transparent;
        color: var(--rbt-text);
        border-color: var(--rbt-border);
    }

    .rbt-btn-ghost:hover {
        border-color: var(--rbt-gold);
        color: var(--rbt-ink);
        transform: translateY(-2px);
    }

    .rbt-btn-danger {
        background: transparent;
        color: #a04a2c;
        border-color: #e8c9bd;
    }

    .rbt-btn-danger:hover {
        background: #fdf0ec;
        border-color: #a04a2c;
    }

    .rbt-btn-disabled {
        background: #f6f2ea;
        color: var(--rbt-muted);
        cursor: default;
    }

    /* ================= PAGINATION ================= */

    .rbt-pagination {
        display: flex;
        gap: 7px;
        justify-content: center;
        margin: 28px 0 0;
        flex-wrap: wrap;
    }

    .rbt-page-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 40px;
        height: 40px;
        padding: 0 14px;
        border-radius: 10px;
        border: 1px solid var(--rbt-border);
        background: #fff;
        color: var(--rbt-muted);
        font-size: 12.5px;
        font-weight: 500;
        transition: all .2s;
    }

    .rbt-page-btn:hover {
        border-color: var(--rbt-gold);
        color: var(--rbt-ink);
    }

    .rbt-page-btn.is-active {
        background: linear-gradient(135deg, #15262f, #0e1a20);
        color: var(--rbt-gold-soft);
        border-color: transparent;
        font-weight: 700;
    }

    /* ================= EMPTY STATE ================= */

    .rbt-empty {
        text-align: center;
        padding: 60px 24px;
        border: 1px dashed #ddd2bd;
        border-radius: 18px;
        background: #fcfaf6;
    }

    .rbt-empty-icon {
        width: 70px;
        height: 70px;
        margin: 0 auto 20px;
        display: grid;
        place-items: center;
        border-radius: 18px;
        background: linear-gradient(160deg, #12242e, #0e1a20);
        color: var(--rbt-gold);
    }

    .rbt-empty-icon svg {
        width: 34px;
        height: 34px;
    }

    .rbt-empty h2 {
        font-size: 19px;
        font-weight: 700;
        margin: 0 0 8px;
        color: var(--rbt-text);
    }

    .rbt-empty p {
        font-size: 12.5px;
        color: var(--rbt-muted);
        margin: 0 0 22px;
    }

    /* ================= RESPONSIVE ================= */

    @media (max-width: 760px) {
        .rbt-orders {
            padding: 0 15px 40px;
        }

        .rbt-ord-head {
            padding: 18px 0 14px;
            margin-bottom: 16px;
        }

        .rbt-ord-head h1 {
            font-size: 23px;
        }

        .rbt-ord-index {
            display: none;
        }

        .rbt-pill {
            padding: 8px 15px;
            font-size: 11px;
        }

        .rbt-search {
            padding: 5px;
        }

        .rbt-search-btn {
            min-height: 40px;
            padding: 0 14px;
        }

        .rbt-search-btn span {
            display: none;
        }

        .rbt-order-card {
            padding: 18px 16px;
            border-radius: 15px;
        }

        .rbt-oc-head {
            flex-direction: column;
            gap: 10px;
            margin-bottom: 14px;
        }

        .rbt-badge {
            align-self: flex-start;
        }

        .rbt-track {
            padding: 12px 2px 4px;
        }

        .rbt-track-step small {
            font-size: 8px;
        }

        .rbt-track-dot {
            width: 17px;
            height: 17px;
        }

        .rbt-oc-body {
            grid-template-columns: 1fr 1fr;
            gap: 12px 16px;
            padding: 14px 0;
        }

        .rbt-oc-row b {
            font-size: 12.5px;
        }

        .rbt-oc-actions {
            flex-direction: column;
        }

        .rbt-inline-form {
            width: 100%;
        }

        .rbt-btn {
            width: 100%;
        }

        .rbt-empty {
            padding: 44px 18px;
        }
    }

    @media (max-width: 390px) {
        .rbt-orders {
            padding-right: 11px;
            padding-left: 11px;
        }

        .rbt-oc-body {
            grid-template-columns: 1fr;
        }

        .rbt-track-step small {
            font-size: 7.5px;
        }
    }

    /* ================= ACCESSIBILITY ================= */

    .rbt-orders a:focus-visible,
    .rbt-orders button:focus-visible,
    .rbt-orders input:focus-visible {
        outline: 3px solid rgba(201, 163, 92, .4);
        outline-offset: 2px;
    }

    @media (prefers-reduced-motion: reduce) {

        .rbt-orders *,
        .rbt-orders *::before,
        .rbt-orders *::after {
            transition-duration: .01ms !important;
            animation-duration: .01ms !important;
        }
    }
</style>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
