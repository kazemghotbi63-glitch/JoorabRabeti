<?php
/* [FILE] public/payment.php — Customer payment page */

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
require_once ROOT_PATH . '/app/services/CustomerOrderCancellationService.php';
require_once ROOT_PATH . '/app/services/InvoiceSnapshotService.php';
require_once ROOT_PATH . '/app/services/SadadGatewayService.php';
require_once ROOT_PATH . '/app/services/OrderLifecycleService.php';

if (!is_customer_logged_in()) {
    header('Location: ' . (is_admin_logged_in() ? '/admin' : '/'));
    exit;
}
$h = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$moneyFa = static function ($amount, int $decimals = 0): string {
    $formatted = number_format((float)$amount, $decimals, '.', ',');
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
        '.' => '٫',  // اعشار فارسی (اختیاری)
    ]);
    return $formatted . ' تومان';
};

$userId = (int)($_SESSION['customer_id'] ?? 0);
$db = db();
OrderExpiryService::expireDue($db);

$orderNumber = trim((string)($_GET['order'] ?? ''));

if ($orderNumber === '') {
    header('Location: /');
    exit;
}

$paymentOwnerId = $userId;
$assistedPaymentAccess = false;
$accessToken = strtolower(trim((string)($_GET['access'] ?? '')));
if ($accessToken !== '') {
    if (!preg_match('/^[a-f0-9]{64}$/', $accessToken)) {
        header('Location: /');
        exit;
    }
    $accessStmt = $db->prepare("
        SELECT o.id, o.user_id, UNIX_TIMESTAMP(t.expires_at) AS token_expires
        FROM order_customer_access_tokens t
        JOIN orders o ON o.id=t.order_id
        WHERE o.order_number=? AND t.token_hash=? AND t.expires_at>NOW()
        LIMIT 1
    ");
    $accessStmt->execute([$orderNumber, hash('sha256', $accessToken)]);
    $accessRow = $accessStmt->fetch(PDO::FETCH_ASSOC);
    if (!$accessRow) {
        http_response_code(403);
        exit('پیوند پرداخت نامعتبر یا منقضی شده است.');
    }
    $_SESSION['assisted_payment_access'] = [
        'order_id' => (int)$accessRow['id'],
        'owner_id' => (int)$accessRow['user_id'],
        'expires_at' => (int)$accessRow['token_expires'],
    ];
    header('Location: /payment?order=' . rawurlencode($orderNumber));
    exit;
}

$grant = $_SESSION['assisted_payment_access'] ?? null;
if (is_array($grant) && (int)($grant['expires_at'] ?? 0) >= time()) {
    $grantStmt = $db->prepare("SELECT user_id FROM orders WHERE id=? AND order_number=? LIMIT 1");
    $grantStmt->execute([(int)($grant['order_id'] ?? 0), $orderNumber]);
    $grantOwner = $grantStmt->fetchColumn();
    if ($grantOwner !== false && (int)$grantOwner === (int)($grant['owner_id'] ?? 0)) {
        $paymentOwnerId = (int)$grantOwner;
        $assistedPaymentAccess = true;
    }
}
if (!$assistedPaymentAccess && $userId < 1) {
    header('Location: /');
    exit;
}


/* ─── Order lookup ─── */
$stmt = $db->prepare("
    SELECT o.id, o.order_number, o.user_id, o.status, o.payment_expires_at, UNIX_TIMESTAMP(o.payment_expires_at) AS payment_expires_ts,
           o.total, o.shipping_fee, o.shipping_method,
           os.fee AS carrier_fee_estimate, os.calc_mode AS shipping_calc_mode,
           i.id AS invoice_id, i.invoice_number,
           i.total AS invoice_total, i.paid_total, i.status AS invoice_status
    FROM orders o
    LEFT JOIN order_shipments os ON os.order_id = o.id
    LEFT JOIN invoices i ON i.order_id = o.id
    WHERE o.order_number = ? AND o.user_id = ?
    LIMIT 1
");
$stmt->execute([$orderNumber, $paymentOwnerId]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: /');
    exit;
}

/* ─── CSRF ─── */
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}
$csrf = csrf_token();

$success = false;
$paidHint = isset($_GET['paid']) && $_GET['paid'] === '1';
$onlinePaid = false;
$error = isset($_GET['gateway_error']) ? 'امکان شروع پرداخت آنلاین وجود نداشت. لطفاً دوباره تلاش کنید؛ در صورت تکرار با پشتیبانی تماس بگیرید.' : '';

$financialActivityCheck = $db->prepare("SELECT
    EXISTS (SELECT 1 FROM invoices i WHERE i.order_id=? AND COALESCE(i.paid_total,0)>0)
    OR EXISTS (
        SELECT 1 FROM payment_submissions ps
        JOIN invoices i ON i.id=ps.invoice_id
        WHERE i.order_id=? AND ps.status='verified'
    )");
$financialActivityCheck->execute([(int)$order['id'], (int)$order['id']]);
$hasFinancialActivity = (int)$financialActivityCheck->fetchColumn() > 0;

/*
 * درخواست پرداخت در انتظار بررسی هم مانند پرداخت قطعی،
 * امکان ویرایش/لغو سفارش را می‌بندد.
 */
$pendingSubmissionCheck = $db->prepare("SELECT EXISTS(
    SELECT 1 FROM payment_submissions ps
    JOIN invoices i ON i.id = ps.invoice_id
    WHERE i.order_id = ? AND ps.status = 'pending'
)");
$pendingSubmissionCheck->execute([(int)$order['id']]);
$hasPendingSubmission = (int)$pendingSubmissionCheck->fetchColumn() > 0;

/*
 * اگر حتی بخشی از مبلغ فاکتور پرداخت/تأیید شده باشد،
 * دکمه لغو باید قابل مشاهده اما غیرفعال باشد.
 */
$initialInvoiceTotal = (int)($order['invoice_total'] ?? 0);
$initialPaidTotal = (int)($order['paid_total'] ?? 0);
$initialInvoiceStatus = strtolower(trim((string)($order['invoice_status'] ?? '')));
$hasConfirmedPayment = $hasFinancialActivity
    || $initialInvoiceStatus === 'paid'
    || ($initialInvoiceTotal > 0 && $initialPaidTotal >= $initialInvoiceTotal);

/* ⛔ pending_review و درخواست pending دیگر مجاز به ویرایش/لغو نیستند. */
$canManageUnpaid = in_array((string)($order['status'] ?? ''), ['awaiting_payment', ''], true)
    && $initialPaidTotal === 0
    && in_array((string)($order['invoice_status'] ?? 'unpaid'), ['unpaid', ''], true)
    && !$hasFinancialActivity
    && !$hasPendingSubmission;

/* ─── POST: ثبت درخواست پرداخت ─── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    $error = (!hash_equals($csrf, $postedCsrf))
        ? 'درخواست نامعتبر است. صفحه را دوباره باز کنید.'
        : '';

    if ($error === '' && ($_POST['action'] ?? '') === 'cancel_unpaid_order') {
        try {
            if (!$canManageUnpaid) {
                throw new RuntimeException('پس از ثبت پرداخت، امکان ویرایش یا لغو این سفارش وجود ندارد.');
            }

            /* لغو امن سفارش پرداخت‌نشده؛ شواهد پرداخت pending نگهداری و رد می‌شوند. */
            $cancelResult = CustomerOrderCancellationService::cancelUnpaid($db, (int)$order['id'], $paymentOwnerId);
            $_SESSION['flash_success'] = $cancelResult['idempotent']
                ? 'این سفارش قبلاً لغو شده بود.'
                : 'سفارش لغو شد؛ رزرو موجودی آزاد و درخواست‌های پرداخت تأییدنشده رد شدند.';
            header('Location: /account-orders');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }

    if ($error === '' && !isset($_POST['action'])) {
        $method = trim((string)($_POST['method'] ?? ''));
        if ($method !== 'online') {
            $error = 'روش پرداخت نامعتبر است.';
        } elseif ($method === 'online') {
            $submissionId = 0;
            try {
                $onlineLimitKey = (string)$paymentOwnerId;
                $onlineLimitIp = client_ip();
                if (
                    rate_limit_exceeded('sadad_payment_request_user', $onlineLimitKey, 5, 900) ||
                    rate_limit_exceeded('sadad_payment_request_ip', $onlineLimitIp, 20, 900)
                ) {
                    throw new RuntimeException('تعداد درخواست‌های پرداخت آنلاین بیش از حد مجاز است. ۱۵ دقیقه دیگر دوباره تلاش کنید.');
                }
                rate_limit_hit('sadad_payment_request_user', $onlineLimitKey);
                rate_limit_hit('sadad_payment_request_ip', $onlineLimitIp);

                if (!SadadGatewayService::configured()) {
                    throw new RuntimeException('تنظیمات پذیرندگی سداد روی سرور کامل نشده است.');
                }
                $db->beginTransaction();
                $lock = $db->prepare("SELECT id,total,status,payment_expires_at,(payment_expires_at IS NOT NULL AND payment_expires_at <= NOW()) AS payment_window_expired FROM orders WHERE id=? AND user_id=? FOR UPDATE");
                $lock->execute([(int)$order['id'], $paymentOwnerId]);
                $lockedOrder = $lock->fetch(PDO::FETCH_ASSOC);
                if (!$lockedOrder) throw new RuntimeException('سفارش پیدا نشد.');
                if (!in_array((string)$lockedOrder['status'], ['awaiting_payment', 'pending_review', ''], true)) {
                    throw new RuntimeException('وضعیت سفارش برای پرداخت آنلاین مجاز نیست.');
                }

                $lockInv = $db->prepare("SELECT id,invoice_number,total,paid_total FROM invoices WHERE order_id=? AND user_id=? LIMIT 1 FOR UPDATE");
                $lockInv->execute([(int)$lockedOrder['id'], $paymentOwnerId]);
                $invoice = $lockInv->fetch(PDO::FETCH_ASSOC);
                $invoiceCreatedNow = false;
                if (!$invoice) {
                    $invNumber = generate_unique_number($db, 'INV', 'invoices', 'invoice_number');
                    $db->prepare("INSERT INTO invoices (invoice_number,order_id,user_id,total,paid_total,status) VALUES (?,?,?,?,0,'unpaid')")
                        ->execute([$invNumber, (int)$lockedOrder['id'], $paymentOwnerId, (int)$lockedOrder['total']]);
                    $invoiceId = (int)$db->lastInsertId();
                    $invoice = ['id' => $invoiceId, 'invoice_number' => $invNumber, 'total' => (int)$lockedOrder['total'], 'paid_total' => 0];
                    $invoiceCreatedNow = true;
                } else {
                    $invoiceId = (int)$invoice['id'];
                }
                if ($invoiceCreatedNow) InvoiceSnapshotService::capture($db, $invoiceId);

                $confirmedNet = max(0, OrderLifecycleService::grossVerifiedPaid($db, $invoiceId) - OrderLifecycleService::refundedTotal($db, $invoiceId));
                if ($confirmedNet !== (int)$invoice['paid_total']) throw new RuntimeException('مبلغ فاکتور با سوابق بانکی مطابقت ندارد؛ ابتدا تطبیق مالی لازم است.');
                $remainingOnline = max(0, (int)$invoice['total'] - $confirmedNet);
                if ($remainingOnline <= 0) throw new RuntimeException('این فاکتور مبلغ قابل پرداختی ندارد.');
                if (
                    (string)$lockedOrder['status'] === 'awaiting_payment'
                    && (int)$invoice['paid_total'] === 0
                    && (int)$lockedOrder['payment_window_expired'] === 1
                ) {
                    throw new RuntimeException('مهلت پرداخت این سفارش به پایان رسیده است.');
                }

                // Release only tokenless legacy attempts; never infer failure of a token-bearing payment from age.
                $db->prepare("UPDATE sadad_gateway_transactions gt
                    INNER JOIN payment_submissions ps ON ps.id=gt.payment_submission_id
                    SET gt.status='failed', gt.updated_at=NOW()
                    WHERE ps.invoice_id=? AND ps.method='online' AND gt.status='pending' AND COALESCE(gt.token,'')='' AND gt.created_at < NOW() - INTERVAL 2 MINUTE")
                    ->execute([$invoiceId]);
                $db->prepare("UPDATE payment_submissions ps
                    INNER JOIN sadad_gateway_transactions gt ON gt.payment_submission_id=ps.id
                    SET ps.status='rejected', ps.updated_at=NOW()
                    WHERE ps.invoice_id=? AND ps.status='pending' AND gt.status='failed'")
                    ->execute([$invoiceId]);

                $pending = $db->prepare("SELECT id FROM payment_submissions WHERE invoice_id=? AND status='pending' LIMIT 1 FOR UPDATE");
                $pending->execute([$invoiceId]);
                if ($pending->fetch()) throw new RuntimeException('برای این فاکتور یک درخواست پرداخت در انتظار تعیین تکلیف وجود دارد.');
                if ($remainingOnline > intdiv(PHP_INT_MAX, 10)) throw new RuntimeException('مبلغ سفارش برای درگاه قابل پردازش نیست.');

                $db->prepare("INSERT INTO payment_submissions (invoice_id,user_id,method,claimed_amount,status) VALUES (?,?, 'online', ?, 'pending')")
                    ->execute([$invoiceId, $paymentOwnerId, $remainingOnline]);
                $submissionId = (int)$db->lastInsertId();
                $amountRials = $remainingOnline * 10;
                $db->prepare("INSERT INTO sadad_gateway_transactions (payment_submission_id,sadad_order_id,amount_toman,amount_rials,status) VALUES (?,?,?,?,'pending')")
                    ->execute([$submissionId, $submissionId, $remainingOnline, $amountRials]);
                $sadad = SadadGatewayService::requestPayment($submissionId, $amountRials);
                if (trim((string)($sadad['token'] ?? '')) === '' || empty($sadad['purchase_url'])) throw new RuntimeException('درگاه سداد توکن معتبر صادر نکرد.');
                $requestEvidence = $sadad['raw'];
                unset($requestEvidence['Token'], $requestEvidence['token']);
                $saveToken = $db->prepare("UPDATE sadad_gateway_transactions SET token=?,request_payload=?,updated_at=NOW() WHERE payment_submission_id=? AND status='pending'");
                $saveToken->execute([$sadad['token'], json_encode($requestEvidence, JSON_UNESCAPED_UNICODE), $submissionId]);
                if ($saveToken->rowCount() !== 1) {
                    throw new RuntimeException('توکن پرداخت در پایگاه داده ثبت نشد؛ انتقال به درگاه متوقف شد.');
                }
                $db->commit();
                header('Location: ' . $sadad['purchase_url'], true, 302);
                exit;
            } catch (Throwable $gatewayError) {
                if ($db->inTransaction()) $db->rollBack();
                // The failed initiation was rolled back; do not touch other transactions.
                error_log('SADAD PAYMENT REQUEST FAILED: ' . $gatewayError->getMessage());
                $error = $submissionId > 0 ? 'اتصال به سداد انجام نشد؛ از این درخواست پرداختی ثبت نشده است.' : $gatewayError->getMessage();
            }
        }
    }
}

/* ─── وضعیت نهایی برای نمایش ─── */
$stmt = $db->prepare("
    SELECT o.id, o.order_number, o.status, o.payment_expires_at, UNIX_TIMESTAMP(o.payment_expires_at) AS payment_expires_ts,
           o.total, o.shipping_fee, o.shipping_method,
           os.fee AS carrier_fee_estimate, os.calc_mode AS shipping_calc_mode,
           i.id AS invoice_id, i.invoice_number,
           i.total AS invoice_total, i.paid_total
    FROM orders o
    LEFT JOIN order_shipments os ON os.order_id = o.id
    LEFT JOIN invoices i ON i.order_id = o.id
    WHERE o.order_number = ? AND o.user_id = ?
    LIMIT 1
");
$stmt->execute([$orderNumber, $paymentOwnerId]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: /');
    exit;
}

$isGuestOrderOwner = false;
$shippingMethodForDisplay = (string)($order['shipping_method'] ?? '');
$shippingCalcModeForDisplay = strtolower(trim((string)($order['shipping_calc_mode'] ?? '')));
$carrierFeeEstimate = max(0, (int)($order['carrier_fee_estimate'] ?? 0));
$isFreightCollect = (int)($order['shipping_fee'] ?? 0) === 0
    && in_array($shippingMethodForDisplay, ['peyk', 'tipax', 'barbari'], true)
    && $shippingCalcModeForDisplay !== 'free';
if (!$assistedPaymentAccess) {
    try {
        $guestOwnerStmt = $db->prepare("SELECT is_guest FROM users WHERE id=? AND role='customer' LIMIT 1");
        $guestOwnerStmt->execute([$paymentOwnerId]);
        $isGuestOrderOwner = (bool)$guestOwnerStmt->fetchColumn();
    } catch (Throwable $guestOwnerError) {
        error_log('Payment guest account notice: ' . $guestOwnerError->getMessage());
    }
}

$invoiceId    = (int)($order['invoice_id'] ?? 0);
$invoiceTotal = (int)($order['invoice_total'] ?? $order['total'] ?? 0);
$cachedPaidTotal = (int)($order['paid_total'] ?? 0);
$paidTotal = $invoiceId > 0 ? max(0, OrderLifecycleService::grossVerifiedPaid($db, $invoiceId) - OrderLifecycleService::refundedTotal($db, $invoiceId)) : 0;
$financialMismatch = $cachedPaidTotal !== $paidTotal;
if ($financialMismatch) $error = 'مبلغ ثبت‌شده فاکتور با سوابق تأییدشده مطابقت ندارد؛ نیاز به تطبیق مالی دارد.';
$remaining    = max(0, $invoiceTotal - $paidTotal);

$submissions = [];
if ($invoiceId > 0) {
    $stmt = $db->prepare("SELECT ps.*, CASE WHEN gt.status='verified' AND gt.verify_res_code IN (0,100) AND gt.verified_at IS NOT NULL AND COALESCE(gt.token,'')<>'' AND gt.verified_amount_rials>0 AND gt.verified_amount_rials=gt.amount_rials AND gt.amount_rials=gt.amount_toman*10 AND gt.amount_toman=ps.claimed_amount THEN 1 ELSE 0 END AS bank_confirmed FROM payment_submissions ps LEFT JOIN sadad_gateway_transactions gt ON gt.payment_submission_id=ps.id WHERE ps.invoice_id=? AND ps.user_id=? ORDER BY ps.id DESC");
    $stmt->execute([$invoiceId, $paymentOwnerId]);
    $submissions = $stmt->fetchAll();
}

$pendingSubmission = null;
$pendingOnline = false;
$bankConfirmed = false;
foreach ($submissions as $sub) {
    if ($sub['status'] === 'pending' && $pendingSubmission === null) {
        $pendingSubmission = $sub;
        $pendingOnline = $sub['method'] === 'online';
    }
    if ($sub['method'] === 'online' && $sub['status'] === 'verified' && (int)$sub['bank_confirmed'] === 1) $bankConfirmed = true;
}
$hasPending = $pendingSubmission !== null;
$pendingAmount = $hasPending && !$pendingOnline ? (int)$pendingSubmission['claimed_amount'] : 0;
$onlinePaid = $paidHint && $error === '' && $bankConfirmed && $invoiceTotal > 0 && $paidTotal >= $invoiceTotal;
$pendingSubmissionCheck->execute([(int)$order['id']]);
$hasPendingSubmission = (int)$pendingSubmissionCheck->fetchColumn() > 0;
$canManageUnpaid = $canManageUnpaid && !$hasPendingSubmission && !$financialMismatch;

$payableAmount = $remaining;

// Payment page styling and optional local logo assets.
$pageCss = is_array($pageCss ?? null) ? $pageCss : [];
$pageCss[] = '/assets/css/payment-sadad.css?v=1';

$pageTitle = 'پرداخت سفارش | رابطی';
ob_start();
?>

<nav class="breadcrumb">
    <a href="/">خانه</a> <span>›</span>
    <a href="/account-orders">سفارش‌های من</a> <span>›</span>
    <span>پرداخت</span>
</nav>

<section class="payment-page">

    <header class="payment-head">
        <div>
            <span class="payment-eyebrow">پرداخت سفارش</span>
            <h1>تکمیل پرداخت</h1>
            <p>سفارش <b dir="ltr"><?= $h($order['order_number']) ?></b></p>
        </div>
        <?php if (!empty($order['invoice_number'])): ?>
            <div class="payment-invoice-number">
                <span>شماره فاکتور</span>
                <b dir="ltr"><?= $h($order['invoice_number']) ?></b>
            </div>
        <?php endif; ?>
    </header>

    <?php if ($isGuestOrderOwner): ?>
        <div class="payment-order-locked-note payment-order-locked-note--confirmed" role="note">
            شماره موبایل شما به سوابق این خرید متصل شده است. برای مشاهده سفارش‌ها و پرداخت‌ها در مراجعات بعدی، از بخش «سفارش‌های من» وارد شوید؛ ورود با دریافت کد یکبارمصرف انجام می‌شود و نیازی به رمز ثابت یا ثبت‌نام مجدد ندارید.
        </div>
    <?php endif; ?>
    <?php if ($isFreightCollect): ?>
        <div class="payment-order-locked-note payment-order-locked-note--pending" role="note">
            هزینه حمل این سفارش «پس‌کرایه» است و جداگانه هنگام دریافت مرسوله به شرکت حمل پرداخت می‌شود؛ این هزینه در مبلغ پرداخت آنلاین کالا محاسبه نشده است.
            <?php if ($carrierFeeEstimate > 0): ?> برآورد فعلی هزینه حمل: <b><?= $moneyFa($carrierFeeEstimate) ?></b>؛ مبلغ نهایی را شرکت حمل اعلام می‌کند.<?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="payment-actions payment-navigation-actions">
        <?php if ($canManageUnpaid): ?>
            <a href="/cart?edit_order=<?= (int)$order['id'] ?>" class="btn btn-outline">ویرایش سفارش در سبد خرید</a>
            <form method="post" onsubmit="return confirm('سفارش لغو و موجودی رزروشده آزاد شود؟');" class="payment-cancel-form">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                <input type="hidden" name="action" value="cancel_unpaid_order">
                <button type="submit" class="btn btn-outline">لغو سفارش</button>
            </form>
        <?php elseif (
            $hasConfirmedPayment
            || $hasPendingSubmission
            || in_array(strtolower(trim((string)($order['status'] ?? ''))), ['completed', 'pending_review'], true)
        ): ?>
            <p class="payment-order-locked-note" role="status">
                <?php if ($pendingOnline): ?>نتیجه درخواست بانکی هنوز مشخص نیست؛ این وضعیت به معنی پرداخت وجه نیست.<?php else: ?>امکان ویرایش یا لغو سفارش در وضعیت فعلی وجود ندارد.<?php endif; ?>
            </p>
            <a href="/account-orders" class="btn btn-outline">بازگشت به سفارش‌ها</a>
        <?php else: ?>
            <a href="/account-orders" class="btn btn-outline">بازگشت به سفارش‌ها</a>
        <?php endif; ?>
    </div>

    <?php if (($order['status'] ?? '') === 'expired'): ?>
        <div class="payment-result payment-result-warning">
            <div class="payment-result-icon">⌛</div>
            <div>
                <h2>مهلت پرداخت به پایان رسیده است</h2>
                <p>رزرو موجودی آزاد شده و اقلام فعال سفارش به سبد خرید شما بازگردانده شده‌اند. می‌توانید تعدادها را اصلاح و سفارش تازه‌ای ثبت کنید.</p><a href="/cart" class="btn btn-primary">رفتن به سبد خرید</a>
            </div>
        </div>
    <?php elseif ($onlinePaid): ?>

        <div class="payment-result payment-result-success">
            <div class="payment-result-icon">✓</div>
            <div>
                <h2>پرداخت آنلاین با موفقیت تأیید شد</h2>
                <p>تراکنش توسط سداد تأیید شده است و در سیستم ثبت شد.</p>
            </div>
        </div>
        <div class="payment-actions"><a href="/account-orders" class="btn btn-primary">بازگشت به سفارش‌ها</a></div>

    <?php elseif ($success): ?>

        <div class="payment-result payment-result-success">
            <div class="payment-result-icon">✓</div>
            <div>
                <h2>درخواست پرداخت ثبت شد</h2>
                <p>
                    مبلغ اعلام‌شده شما ثبت شد و در انتظار بررسی مالی است.
                    پس از تأیید، اگر مانده‌ای باقی بماند دکمه «پرداخت مانده بدهی» فعال می‌شود.
                </p>
            </div>
        </div>

        <div class="payment-actions">
            <?php if (!empty($order['invoice_number'])): ?>
                <a href="/invoice-print?inv=<?= rawurlencode((string)$order['invoice_number']) ?>"
                    target="_blank" class="btn btn-outline">🧾 مشاهده / چاپ فاکتور</a>
            <?php endif; ?>
            <a href="/account-orders" class="btn btn-primary">بازگشت به سفارش‌ها</a>
        </div>

    <?php else: ?>

        <?php if ($error): ?>
            <div class="payment-alert payment-alert-error">⚠️ <?= $h($error) ?></div>
        <?php endif; ?>

        <div class="payment-summary">
            <div class="payment-summary-row">
                <span>مبلغ فاکتور</span>
                <strong><?= $moneyFa($invoiceTotal) ?></strong>
            </div>
            <?php if ($shippingMethodForDisplay === 'post' && (int)($order['shipping_fee'] ?? 0) > 0): ?>
                <div class="payment-summary-row">
                    <span>هزینه پست (پرداخت آنلاین)</span>
                    <strong><?= $moneyFa((int)$order['shipping_fee']) ?></strong>
                </div>
            <?php endif; ?>
            <div class="payment-summary-row">
                <span>پرداخت تأییدشده</span>
                <strong class="payment-paid"><?= $moneyFa($paidTotal) ?></strong>
            </div>
            <?php if ($pendingAmount > 0): ?>
                <div class="payment-summary-row">
                    <span>درخواست در انتظار بررسی</span>
                    <strong class="payment-pending"><?= $moneyFa($pendingAmount) ?></strong>
                </div>
            <?php endif; ?>
            <div class="payment-summary-row payment-summary-total">
                <span>مبلغ قابل پرداخت</span>
                <strong><?= $moneyFa($payableAmount) ?></strong>
            </div>
        </div>
        <?php if (($order['status'] ?? '') === 'awaiting_payment' && (int)($order['paid_total'] ?? 0) === 0 && !$hasFinancialActivity && !empty($order['payment_expires_at'])): ?>
            <div class="payment-expiry-note" data-expires-at="<?= (int)$order['payment_expires_ts'] ?>">
                مهلت باقی‌مانده برای پرداخت: <strong id="paymentExpiryCountdown">--:--:--</strong>
            </div>
        <?php endif; ?>

        <?php if ($financialMismatch): ?>
            <div class="payment-result payment-result-warning"><p>تا تطبیق سوابق مالی، ثبت پرداخت جدید متوقف است.</p></div>
        <?php elseif ($hasPending && $pendingOnline): ?>
            <div class="payment-result payment-result-warning"><div class="payment-result-icon">⏳</div><div><h2>در انتظار نتیجه بانکی سداد</h2><p>این درخواست به معنی پرداخت وجه یا تأیید مالی نیست. برای جلوگیری از پرداخت تکراری باید نتیجه بانکی مشخص شود.</p></div></div>
        <?php elseif ($hasPending): ?>

            <div class="payment-result payment-result-warning">
                <div class="payment-result-icon">⏳</div>
                <div>
                    <h2>پرداخت شما در انتظار بررسی مالی است</h2>
                    <p>مبلغ اعلام‌شده: <b><?= $moneyFa($pendingAmount) ?></b><br>
                        تا تعیین تکلیف، امکان ثبت پرداخت دیگری برای این فاکتور وجود ندارد.</p>
                </div>
            </div>

        <?php elseif ($invoiceTotal > 0 && $paidTotal >= $invoiceTotal): ?>

            <div class="payment-result payment-result-success">
                <div class="payment-result-icon">✓</div>
                <div>
                    <h2>این فاکتور تسویه شده است</h2>
                    <p>مبلغ دیگری برای پرداخت وجود ندارد.</p>
                </div>
            </div>

        <?php else: ?>

            <?php
                $sadadConfigured = SadadGatewayService::configured();

                /*
                 * لوگوها از پوشه واقعی Image پروژه خوانده می‌شوند.
                 * در XAMPP این مسیر از PUBLIC_PATH به D:\\projects\\jorabr\\public\\Image می‌رسد.
                 * اگر نام فایل در .env تعیین نشده باشد، بر اساس نام فایل به‌صورت خودکار پیدا می‌شود.
                 */
                $findPaymentLogo = static function (array $keywords): string {
                    $imageDir = rtrim((string)PUBLIC_PATH, '/\\\\') . DIRECTORY_SEPARATOR . 'Image';
                    if (!is_dir($imageDir) || !is_readable($imageDir)) {
                        return '';
                    }

                    $needles = array_map(
                        static fn($word) => function_exists('mb_strtolower') ? mb_strtolower($word, 'UTF-8') : strtolower($word),
                        $keywords
                    );
                    $files = glob($imageDir . DIRECTORY_SEPARATOR . '*') ?: [];
                    sort($files, SORT_NATURAL | SORT_FLAG_CASE);

                    foreach ($files as $file) {
                        if (!is_file($file)) {
                            continue;
                        }
                        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                        if (!in_array($extension, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true)) {
                            continue;
                        }

                        $baseName = pathinfo($file, PATHINFO_FILENAME);
                        $normalizedName = function_exists('mb_strtolower')
                            ? mb_strtolower($baseName, 'UTF-8')
                            : strtolower($baseName);

                        foreach ($needles as $needle) {
                            if ($needle !== '' && str_contains($normalizedName, $needle)) {
                                return basename($file);
                            }
                        }
                    }

                    return '';
                };

                $imageDirectory = rtrim((string)PUBLIC_PATH, '/\\\\') . DIRECTORY_SEPARATOR . 'Image';

                // نام فایل‌های واقعی موجود در public/Image؛ در صورت override هم فقط basename پذیرفته می‌شود.
                $sadadLogoFile = basename(trim((string)env('SADAD_LOGO_FILE', 'Part 2.2.jpg')));
                if (
                    $sadadLogoFile === ''
                    || !is_file($imageDirectory . DIRECTORY_SEPARATOR . $sadadLogoFile)
                ) {
                    $sadadLogoFile = $findPaymentLogo(['sadad', 'sadad-logo', 'sadaad', 'سداد']);
                    if ($sadadLogoFile === '' && is_file($imageDirectory . DIRECTORY_SEPARATOR . 'Part 2.2.jpg')) {
                        $sadadLogoFile = 'Part 2.2.jpg';
                    }
                }

                $shaparakLogoFile = basename(trim((string)env('SHAPARAK_LOGO_FILE', 'Part 2.3.jpg')));
                if (
                    $shaparakLogoFile === ''
                    || !is_file($imageDirectory . DIRECTORY_SEPARATOR . $shaparakLogoFile)
                ) {
                    $shaparakLogoFile = $findPaymentLogo(['shaparak', 'shapark', 'shaparak-logo', 'شاپرک']);
                    if ($shaparakLogoFile === '' && is_file($imageDirectory . DIRECTORY_SEPARATOR . 'Part 2.3.jpg')) {
                        $shaparakLogoFile = 'Part 2.3.jpg';
                    }
                }
            ?>
            <section class="payment-section payment-sadad-section">
                <div class="payment-section-head">
                    <span class="payment-step">۱</span>
                    <div>
                        <h2>پرداخت آنلاین</h2>
                        <p>مبلغ دقیق قابل پرداخت: <b><?= $moneyFa($payableAmount) ?></b></p>
                    </div>
                </div>

                <div class="payment-sadad-card <?= $sadadConfigured ? 'is-available' : 'is-disabled' ?>">
                    <div class="payment-sadad-logos" aria-label="نشان‌های درگاه پرداخت">
                        <div class="payment-sadad-logo-box">
                            <?php if ($sadadLogoFile !== ''): ?>
                                <img src="/Image/<?= $h(rawurlencode($sadadLogoFile)) ?>" alt="لوگوی سداد" loading="lazy" decoding="async">
                            <?php else: ?>
                                <span class="payment-sadad-logo-fallback">سداد</span>
                            <?php endif; ?>
                        </div>
                        <div class="payment-sadad-logo-box payment-sadad-logo-box-shaparak">
                            <?php if ($shaparakLogoFile !== ''): ?>
                                <img src="/Image/<?= $h(rawurlencode($shaparakLogoFile)) ?>" alt="نشان شاپرک" loading="lazy" decoding="async">
                            <?php else: ?>
                                <span class="payment-shaparak-logo-fallback">شاپرک</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="payment-sadad-copy">
                        <strong>درگاه پرداخت سداد</strong>
                        <small>پرداخت آنلاین از طریق بانک ملی و شبکه پرداخت شاپرک</small>
                        <span class="payment-sadad-security">تأیید پرداخت به‌صورت مستقیم از بانک انجام می‌شود.</span>
                    </div>
                    <span class="payment-sadad-selected" aria-hidden="true">✓</span>
                </div>

                <?php if ($sadadConfigured): ?>
                    <p class="payment-sadad-hint">با انتخاب دکمه زیر، به درگاه رسمی سداد منتقل می‌شوید. سفارش پس از تأیید بانکی ثبت نهایی خواهد شد.</p>
                    <form method="post" class="payment-form payment-sadad-form">
                        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                        <input type="hidden" name="method" value="online">
                        <button type="submit" class="btn btn-primary payment-submit">
                            انتقال به درگاه پرداخت سداد
                        </button>
                    </form>
                <?php else: ?>
                    <div class="payment-sadad-unavailable" role="status">
                        درگاه سداد هنوز روی سرور پیکربندی نشده است. پس از ثبت تنظیمات پذیرندگی، پرداخت آنلاین فعال می‌شود.
                    </div>
                    <button type="button" class="btn btn-primary payment-submit" disabled>
                        درگاه پرداخت فعلاً غیرفعال است
                    </button>
                <?php endif; ?>
            </section>

        <?php endif; ?>

    <?php endif; ?>

</section>

<script>
    (function() {
        const expiry = document.querySelector('[data-expires-at]');
        const counter = document.getElementById('paymentExpiryCountdown');
        if (!expiry || !counter) return;

        const deadline = Number(expiry.dataset.expiresAt) * 1000;
        const tick = () => {
            const left = Math.max(0, deadline - Date.now());
            const hours = String(Math.floor(left / 3600000)).padStart(2, '0');
            const minutes = String(Math.floor((left % 3600000) / 60000)).padStart(2, '0');
            const seconds = String(Math.floor((left % 60000) / 1000)).padStart(2, '0');
            counter.textContent = `${hours}:${minutes}:${seconds}`;
            if (left <= 0) {
                counter.textContent = 'پایان مهلت';
                window.location.reload();
            }
        };

        tick();
        window.setInterval(tick, 1000);
    })();
</script>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
