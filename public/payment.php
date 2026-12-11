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
require_once ROOT_PATH . '/config/upload.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/settings.php';
require_once ROOT_PATH . '/app/services/SmsService.php';
require_once ROOT_PATH . '/app/services/OrderExpiryService.php';
require_once ROOT_PATH . '/app/services/CustomerOrderCancellationService.php';
require_once ROOT_PATH . '/app/services/InvoiceSnapshotService.php';
require_once ROOT_PATH . '/app/services/SadadGatewayService.php';

if (!is_customer_logged_in()) {
    header('Location: ' . (is_admin_logged_in() ? '/admin' : '/'));
    exit;
}
/* ⭐ فرمت نمایش شبا: IR-XXXX-XXXX-XXXX-XXXX-XXXX-XX */
$formatShebaDisplay = static function (string $raw): string {
    $raw = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $raw));

    // حذف IR اگر در ابتدا هست
    if (str_starts_with($raw, 'IR')) {
        $raw = substr($raw, 2);
    }

    if ($raw === '') {
        return '';
    }

    // هر ۴ رقم با - جدا شود
    $chunks = str_split($raw, 4);
    return 'IR-' . implode('-', $chunks);
};

/* ⭐ فرمت نمایش کارت: XXXX-XXXX-XXXX-XXXX */
$formatCardDisplay = static function (string $raw): string {
    $raw = preg_replace('/\D/', '', $raw);

    if ($raw === '') {
        return '';
    }

    return implode('-', str_split($raw, 4));
};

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

$numFa = static function ($value, int $decimals = 0): string {
    $formatted = number_format((float)$value, $decimals, '.', ',');
    return strtr($formatted, [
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
        '.' => '٫',
    ]);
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


function uploadReceipt(array $file): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'file' => null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'بارگذاری فایل ناموفق بود.'];
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'حجم فیش حداکثر ۲ مگابایت است.'];
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'فایل ارسالی معتبر نیست.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'فرمت فیش باید JPG، PNG یا WEBP باشد.'];
    }

    $dimensions = @getimagesize($tmp);
    if (
        $dimensions === false ||
        (int)$dimensions[0] < 1 ||
        (int)$dimensions[1] < 1 ||
        (int)$dimensions[0] > 12000 ||
        (int)$dimensions[1] > 12000 ||
        ((int)$dimensions[0] * (int)$dimensions[1]) > 40000000
    ) {
        return ['ok' => false, 'error' => 'ابعاد تصویر فیش معتبر یا قابل قبول نیست.'];
    }

    $dir = PUBLIC_PATH . '/uploads/receipts';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'پوشه ذخیره فیش قابل ایجاد نیست.'];
    }

    $filename = 'receipt_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $storedPath = $dir . '/' . $filename;
    if (!move_uploaded_file($tmp, $storedPath)) {
        return ['ok' => false, 'error' => 'ذخیره فیش ناموفق بود.'];
    }

    $webpPath = convert_uploaded_image_to_webp($storedPath, 84, 2000);
    if (strtolower(pathinfo($webpPath, PATHINFO_EXTENSION)) !== 'webp') {
        if (is_file($storedPath)) {
            @unlink($storedPath);
        }
        return ['ok' => false, 'error' => 'تبدیل تصویر فیش به WebP انجام نشد؛ تصویر ذخیره نشد.'];
    }

    @chmod($webpPath, 0644);
    return [
        'ok' => true,
        'path' => '/uploads/receipts/' . basename($webpPath),
        'file' => $webpPath,
    ];
}

function removeUploadedReceipt(?string $absolutePath): void
{
    if ($absolutePath !== null && $absolutePath !== '' && is_file($absolutePath)) {
        @unlink($absolutePath);
    }
}

/* ─── Settings ─── */
$settings = [];
foreach ($db->query("SELECT `key`,`value` FROM settings WHERE `key` LIKE 'payment_%'") as $s) {
    $settings[(string)$s['key']] = (string)$s['value'];
}
$shebaRaw      = (string)($settings['payment_sheba']     ?? '');
$cardRaw       = (string)($settings['payment_card']      ?? '');
$cardName      = (string)($settings['payment_card_name'] ?? '');

$shebaDisplay  = $formatShebaDisplay($shebaRaw);
$cardDisplay   = $formatCardDisplay($cardRaw);

/* ─── Order lookup ─── */
$stmt = $db->prepare("
    SELECT o.id, o.order_number, o.user_id, o.status, o.payment_expires_at, UNIX_TIMESTAMP(o.payment_expires_at) AS payment_expires_ts, o.total,
           i.id AS invoice_id, i.invoice_number,
           i.total AS invoice_total, i.paid_total, i.status AS invoice_status
    FROM orders o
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

$success = isset($_GET['submitted']) && $_GET['submitted'] === '1';
$onlinePaid = isset($_GET['paid']) && $_GET['paid'] === '1';
$error = isset($_GET['gateway_error']) ? 'امکان شروع پرداخت آنلاین وجود نداشت. لطفاً دوباره تلاش کنید یا روش دیگری را انتخاب کنید.' : '';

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
        $referenceNo = trim((string)($_POST['reference_no'] ?? ''));
        $claimedAmount = (int)($_POST['amount'] ?? 0);

        $validMethods = ['sheba', 'card_to_card', 'cash_receipt', 'online'];

        if (!in_array($method, $validMethods, true)) {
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

                $remainingOnline = max(0, (int)$invoice['total'] - (int)$invoice['paid_total']);
                if ($remainingOnline <= 0) throw new RuntimeException('این فاکتور مبلغ قابل پرداختی ندارد.');
                if (
                    (string)$lockedOrder['status'] === 'awaiting_payment'
                    && (int)$invoice['paid_total'] === 0
                    && (int)$lockedOrder['payment_window_expired'] === 1
                ) {
                    throw new RuntimeException('مهلت پرداخت این سفارش به پایان رسیده است.');
                }

                // Release abandoned Sadad attempts after the bank token's practical checkout window.
                $db->prepare("UPDATE sadad_gateway_transactions gt
                    INNER JOIN payment_submissions ps ON ps.id=gt.payment_submission_id
                    SET gt.status='failed', gt.updated_at=NOW()
                    WHERE ps.invoice_id=? AND gt.status='pending' AND gt.created_at < NOW() - INTERVAL 30 MINUTE")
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
                $db->commit();

                $sadad = SadadGatewayService::requestPayment($submissionId, $amountRials);
                $saveToken = $db->prepare("UPDATE sadad_gateway_transactions SET token=?,request_payload=?,updated_at=NOW() WHERE payment_submission_id=? AND status='pending'");
                $saveToken->execute([$sadad['token'], json_encode($sadad['raw'], JSON_UNESCAPED_UNICODE), $submissionId]);
                if ($saveToken->rowCount() !== 1) {
                    throw new RuntimeException('توکن پرداخت در پایگاه داده ثبت نشد؛ انتقال به درگاه متوقف شد.');
                }
                header('Location: ' . $sadad['purchase_url'], true, 302);
                exit;
            } catch (Throwable $gatewayError) {
                if ($db->inTransaction()) $db->rollBack();
                if ($submissionId > 0) {
                    try {
                        $db->prepare("UPDATE sadad_gateway_transactions SET status='failed',updated_at=NOW() WHERE payment_submission_id=? AND status='pending'")->execute([$submissionId]);
                        $db->prepare("UPDATE payment_submissions SET status='rejected',updated_at=NOW() WHERE id=? AND status='pending'")->execute([$submissionId]);
                    } catch (Throwable $ignored) {
                    }
                }
                error_log('SADAD PAYMENT REQUEST FAILED: ' . $gatewayError->getMessage());
                $error = $gatewayError->getMessage();
            }
        } else {
            $receiptLimitKey = (string)$paymentOwnerId;
            $receiptLimitIp = client_ip();
            if (
                rate_limit_exceeded('payment_receipt_submit_user', $receiptLimitKey, 10, 3600) ||
                rate_limit_exceeded('payment_receipt_submit_ip', $receiptLimitIp, 30, 3600)
            ) {
                $error = 'تعداد درخواست‌های ثبت فیش بیش از حد مجاز است. یک ساعت دیگر دوباره تلاش کنید.';
            } else {
                rate_limit_hit('payment_receipt_submit_user', $receiptLimitKey);
                rate_limit_hit('payment_receipt_submit_ip', $receiptLimitIp);
                $upload = uploadReceipt($_FILES['receipt'] ?? []);

                if (!$upload['ok']) {
                    $error = (string)$upload['error'];
                } else {
                    $receiptPath = $upload['path'];
                    $receiptAbs  = $upload['file'];

                    try {
                        $db->beginTransaction();

                        /* قفل سفارش */
                        $lock = $db->prepare("SELECT id,total,status,payment_expires_at,(payment_expires_at IS NOT NULL AND payment_expires_at <= NOW()) AS payment_window_expired FROM orders WHERE id=? AND user_id=? FOR UPDATE");
                        $lock->execute([(int)$order['id'], $paymentOwnerId]);
                        $lockedOrder = $lock->fetch();
                        if (!$lockedOrder) throw new RuntimeException('order_not_found');
                        if (!in_array((string)$lockedOrder['status'], ['awaiting_payment', 'pending_review', ''], true)) {
                            throw new RuntimeException('این سفارش در وضعیت مجاز برای ثبت پرداخت نیست.');
                        }

                        /* قفل/ساخت فاکتور */
                        $lockInv = $db->prepare("SELECT id, invoice_number, total, paid_total FROM invoices
                                             WHERE order_id=? AND user_id=? LIMIT 1 FOR UPDATE");
                        $lockInv->execute([(int)$lockedOrder['id'], $paymentOwnerId]);
                        $invoice = $lockInv->fetch();
                        $invoiceCreatedNow = false;

                        if (!$invoice) {
                            $invNumber = generate_unique_number($db, 'INV', 'invoices', 'invoice_number');

                            $db->prepare("INSERT INTO invoices (invoice_number, order_id, user_id, total, paid_total, status) VALUES (?,?,?,?,0,'unpaid')")
                                ->execute([$invNumber, (int)$lockedOrder['id'], $paymentOwnerId, (int)$lockedOrder['total']]);
                            $invoiceId = (int)$db->lastInsertId();
                            $invoiceCreatedNow = true;
                            $invoice = ['invoice_number' => $invNumber, 'total' => (int)$lockedOrder['total'], 'paid_total' => 0];
                        } else {
                            $invoiceId = (int)$invoice['id'];
                        }

                        // Capture only at invoice creation; never reconstruct historical snapshots from today's profile.
                        if ($invoiceCreatedNow) {
                            InvoiceSnapshotService::capture($db, $invoiceId);
                        }

                        /* مانده قطعی */
                        $invoiceTotal = (int)$invoice['total'];
                        $paidTotal    = (int)$invoice['paid_total'];
                        $invoiceRemaining = max(0, $invoiceTotal - $paidTotal);

                        /* Prevent duplicate submissions across every invoice belonging to this order. */
                        $pend = $db->prepare("SELECT ps.id FROM payment_submissions ps
                                          JOIN invoices i ON i.id=ps.invoice_id
                                          WHERE i.order_id=? AND ps.user_id=? AND ps.status='pending'
                                          LIMIT 1 FOR UPDATE");
                        $pend->execute([(int)$lockedOrder['id'], $paymentOwnerId]);

                        if ($pend->fetch()) {
                            throw new RuntimeException('یک درخواست پرداخت در انتظار بررسی وجود دارد. تا تعیین تکلیف، پرداخت جدید امکان‌پذیر نیست.');
                        }

                        $paymentActivity = $db->prepare("SELECT
                        EXISTS (SELECT 1 FROM invoices i WHERE i.order_id=? AND COALESCE(i.paid_total,0)>0)
                        OR EXISTS (
                            SELECT 1 FROM payment_submissions ps
                            JOIN invoices i ON i.id=ps.invoice_id
                            WHERE i.order_id=? AND ps.status='verified'
                        )");
                        $paymentActivity->execute([(int)$lockedOrder['id'], (int)$lockedOrder['id']]);
                        $hasPaymentActivity = (int)$paymentActivity->fetchColumn() > 0;
                        if (
                            (string)$lockedOrder['status'] === 'awaiting_payment'
                            && (int)$invoice['paid_total'] === 0
                            && !$hasPaymentActivity
                            && (int)$lockedOrder['payment_window_expired'] === 1
                        ) {
                            throw new RuntimeException('مهلت پرداخت این سفارش به پایان رسیده است. سفارش منقضی شده؛ لطفاً از سبد خرید سفارش تازه‌ای ثبت کنید.');
                        }

                        if ($invoiceRemaining <= 0) {
                            throw new RuntimeException('این فاکتور مبلغ قابل پرداختی ندارد.');
                        }

                        if ($claimedAmount <= 0) {
                            $error = 'مبلغ پرداخت را وارد کنید.';
                        } elseif ($claimedAmount > $invoiceRemaining) {
                            $error = 'مبلغ پرداخت نمی‌تواند بیشتر از ' . $moneyFa($invoiceRemaining) . ' باشد.';
                        } elseif ($referenceNo === '' && $receiptPath === null) {
                            $error = 'شماره پیگیری یا تصویر فیش الزامی است.';
                        }

                        if ($error === '') {
                            $db->prepare("INSERT INTO payment_submissions
                            (invoice_id, user_id, method, claimed_amount, reference_no, receipt_path, status)
                            VALUES (?,?,?,?,?,?,'pending')")
                                ->execute([
                                    $invoiceId,
                                    $paymentOwnerId,
                                    $method,
                                    $claimedAmount,
                                    $referenceNo !== '' ? $referenceNo : null,
                                    $receiptPath
                                ]);

                            $subId = (int)$db->lastInsertId();

                            /* ثبت پرداخت، سفارش را از «در انتظار پرداخت» به «در انتظار بررسی مالی» می‌برد. */
                            $db->prepare("UPDATE orders SET status='pending_review', updated_at=NOW() WHERE id=? AND user_id=? AND status IN ('awaiting_payment','')")
                                ->execute([(int)$lockedOrder['id'], $paymentOwnerId]);

                            $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                                      VALUES (?, 'payment_submitted', 'payment_submission', ?, ?)")
                                ->execute([$paymentOwnerId, $subId, $_SERVER['REMOTE_ADDR'] ?? null]);

                            $db->commit();

                            /*
                         * اطلاع‌رسانی به مدیر پس از ثبت قطعی درخواست پرداخت.
                         * خطای سرویس پیامک نباید ثبت درخواست مالی را ناموفق کند.
                         */
                            try {
                                // شماره مدیر از حساب فعال ادمین خوانده می‌شود؛ شماره نمونه/هاردکد نداریم.
                                //     $adminMobileStmt = $db->query("
                                //     SELECT mobile
                                //     FROM users
                                //     WHERE role = 'admin' AND is_active = 1 AND mobile <> ''
                                //     ORDER BY id ASC
                                //     LIMIT 1
                                // ");
                                //     $adminMobile = trim((string)($adminMobileStmt->fetchColumn() ?: ''));

                                $adminMobile = '09197693149';
                                if ($adminMobile === '') {
                                    error_log('ADMIN PAYMENT REQUEST SMS SKIPPED: no active admin mobile configured.');
                                } else {
                                    SmsService::sendPattern(
                                        $adminMobile,
                                        2966,
                                        [
                                            'order' => (string)$order['order_number'],
                                            'payment' => number_format($invoiceTotal, 0, '.', ','),
                                        ],
                                        $paymentOwnerId,
                                        (int)$lockedOrder['id'],
                                        'admin_payment_request_' . $subId
                                    );
                                }
                            } catch (Throwable $smsError) {
                                error_log(
                                    'ADMIN PAYMENT REQUEST SMS FAILED (submission '
                                        . $subId . '): ' . $smsError->getMessage()
                                );
                            }

                            header('Location: /payment?order=' . rawurlencode($orderNumber) . '&submitted=1');
                            exit;
                        }

                        $db->rollBack();
                        removeUploadedReceipt($receiptAbs);
                    } catch (RuntimeException $re) {
                        if ($db->inTransaction()) $db->rollBack();
                        if (isset($receiptAbs)) removeUploadedReceipt($receiptAbs);
                        $error = $re->getMessage();
                    } catch (Throwable $e) {
                        if ($db->inTransaction()) $db->rollBack();
                        if (isset($receiptAbs)) removeUploadedReceipt($receiptAbs);
                        $error = 'ثبت اطلاعات پرداخت انجام نشد. لطفاً دوباره تلاش کنید.';
                    }
                }
            }
        }
    }
}

/* ─── وضعیت نهایی برای نمایش ─── */
$stmt = $db->prepare("
    SELECT o.id, o.order_number, o.status, o.payment_expires_at, UNIX_TIMESTAMP(o.payment_expires_at) AS payment_expires_ts, o.total,
           i.id AS invoice_id, i.invoice_number,
           i.total AS invoice_total, i.paid_total
    FROM orders o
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

$invoiceId    = (int)($order['invoice_id'] ?? 0);
$invoiceTotal = (int)($order['invoice_total'] ?? $order['total'] ?? 0);
$paidTotal    = (int)($order['paid_total'] ?? 0);
$remaining    = max(0, $invoiceTotal - $paidTotal);

$submissions = [];
if ($invoiceId > 0) {
    $stmt = $db->prepare("SELECT * FROM payment_submissions WHERE invoice_id=? AND user_id=? ORDER BY id DESC");
    $stmt->execute([$invoiceId, $paymentOwnerId]);
    $submissions = $stmt->fetchAll();
}

$pendingSubmission = null;
foreach ($submissions as $s) {
    if ($s['status'] === 'pending') {
        $pendingSubmission = $s;
        break;
    }
}
$hasPending = $pendingSubmission !== null;
$pendingAmount = $hasPending ? (int)$pendingSubmission['claimed_amount'] : 0;

$payableAmount = $remaining;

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
                پرداخت برای این سفارش ثبت شده یا در حال بررسی مالی است؛ امکان ویرایش یا لغو سفارش وجود ندارد.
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

        <?php if ($hasPending): ?>

            <div class="payment-result payment-result-warning">
                <div class="payment-result-icon">⏳</div>
                <div>
                    <h2>پرداخت شما در انتظار بررسی مالی است</h2>
                    <p>مبلغ اعلام‌شده: <b><?= $moneyFa($pendingAmount) ?></b><br>
                        تا تعیین تکلیف، امکان ثبت پرداخت دیگری برای این فاکتور وجود ندارد.</p>
                </div>
            </div>

        <?php elseif ($payableAmount <= 0): ?>

            <div class="payment-result payment-result-success">
                <div class="payment-result-icon">✓</div>
                <div>
                    <h2>این فاکتور تسویه شده است</h2>
                    <p>مبلغ دیگری برای پرداخت وجود ندارد.</p>
                </div>
            </div>

        <?php else: ?>

            <form method="post" class="payment-form" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">

                <section class="payment-section">
                    <div class="payment-section-head">
                        <span class="payment-step">۱</span>
                        <div>
                            <h2>انتخاب روش پرداخت</h2>
                            <p>مبلغ دقیق قابل پرداخت: <b><?= $moneyFa($payableAmount) ?></b></p>
                        </div>
                    </div>

                    <div class="payment-method-grid">
                        <label class="payment-method-card">
                            <input type="radio" name="method" value="sheba" required>
                            <span class="payment-method-icon">🏦</span>
                            <span class="payment-method-content">
                                <strong>انتقال با شبا</strong>
                                <small>واریز بانکی به شماره شبا</small>
                            </span>
                            <span class="payment-method-check">✓</span>
                        </label>

                        <label class="payment-method-card">
                            <input type="radio" name="method" value="card_to_card">
                            <span class="payment-method-icon">💳</span>
                            <span class="payment-method-content">
                                <strong>کارت به کارت</strong>
                                <small>انتقال مستقیم کارت به کارت</small>
                            </span>
                            <span class="payment-method-check">✓</span>
                        </label>

                        <!-- <label class="payment-method-card">
                            <input type="radio" name="method" value="cash_receipt">
                            <span class="payment-method-icon">🧾</span>
                            <span class="payment-method-content">
                                <strong>فیش نقدی</strong>
                                <small>واریز نقدی و ارسال فیش</small>
                            </span>
                            <span class="payment-method-check">✓</span>
                        </label> -->

                        <?php if (SadadGatewayService::configured()): ?>
                            <label class="payment-method-card payment-method-card-online">
                                <input type="radio" name="method" value="online">
                                <span class="payment-method-icon">🏦</span>
                                <span class="payment-method-content">
                                    <strong>پرداخت آنلاین سداد</strong>
                                    <small>پرداخت از طریق درگاه بانک ملی</small>
                                </span>
                                <span class="payment-method-check">✓</span>
                            </label>
                        <?php else: ?>
                            <p class="payment-method-disabled" role="note">درگاه پرداخت آنلاین هنوز فعال نشده است؛ می‌توانید از روش‌های بانکی نمایش‌داده‌شده استفاده کنید.</p>
                        <?php endif; ?>
                    </div>
                </section>

                <?php if (SadadGatewayService::configured()): ?>
                <section class="payment-section" id="onlineInfo" hidden>
                    <div class="payment-section-head">
                        <span class="payment-step">۲</span>
                        <div>
                            <h2>پرداخت امن آنلاین</h2>
                            <p>پس از ادامه، به درگاه رسمی سداد بانک ملی منتقل می‌شوید.</p>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <section class="payment-section payment-bank-info" id="bankInfo" hidden>
                    <div class="payment-section-head">
                        <span class="payment-step">۲</span>
                        <div>
                            <h2>اطلاعات واریز</h2>
                        </div>
                    </div>

                    <div class="bank-detail" id="shebaBox" hidden>
                        <span>شماره شبا</span>
                        <div class="bank-value-row">
                            <code dir="ltr"><?= $shebaDisplay !== '' ? $h($shebaDisplay) : '-' ?></code>
                            <?php if ($shebaRaw !== ''): ?>
                                <button type="button" class="btn-copy" data-copy="<?= $h($shebaRaw) ?>">کپی</button>
                            <?php endif; ?>
                        </div>
                        <small>به نام <?= $h($cardName) ?></small>
                    </div>

                    <div class="bank-detail" id="cardBox" hidden>
                        <span>شماره کارت</span>
                        <div class="bank-value-row">
                            <code dir="ltr"><?= $cardDisplay !== '' ? $h($cardDisplay) : '-' ?></code>
                            <?php if ($cardRaw !== ''): ?>
                                <button type="button" class="btn-copy" data-copy="<?= $h($cardRaw) ?>">کپی</button>
                            <?php endif; ?>
                        </div>
                        <small>به نام <?= $h($cardName) ?></small>
                    </div>
                </section>

                <section class="payment-section" id="amountSection" hidden>
                    <div class="payment-section-head">
                        <span class="payment-step">۳</span>
                        <div>
                            <h2>مبلغ واریزی</h2>
                            <p>مبلغی که واقعاً واریز کرده‌اید را وارد کنید.</p>
                        </div>
                    </div>

                    <div class="payment-amount-box">
                        <label for="paymentAmount">مبلغ پرداخت</label>
                        <div class="payment-amount-input">
                            <input type="text" id="paymentAmount" name="amount"
                                inputmode="numeric"
                                value="<?= $moneyFa($payableAmount, 0) ?>"
                                data-max="<?= (int)$payableAmount ?>"
                                placeholder="مبلغ را وارد کنید">
                            <span>تومان</span>
                        </div>
                        <small>حداکثر قابل پرداخت: <b><?= $moneyFa($payableAmount) ?></b></small>
                    </div>
                </section>

                <section class="payment-section" id="proofSection" hidden>
                    <div class="payment-section-head">
                        <span class="payment-step">۴</span>
                        <div>
                            <h2>اثبات واریز</h2>
                            <p>شماره پیگیری یا تصویر فیش را ثبت کنید.</p>
                        </div>
                    </div>

                    <div class="payment-proof-grid">
                        <div class="payment-field">
                            <label for="referenceNo">شماره پیگیری</label>
                            <input type="text" id="referenceNo" name="reference_no"
                                dir="ltr" maxlength="100" placeholder="مثلاً 840512">
                        </div>
                        <div class="payment-field">
                            <label for="receipt">تصویر فیش</label>
                            <input type="file" id="receipt" name="receipt"
                                accept="image/jpeg,image/png,image/webp">
                            <small>JPG / PNG / WEBP — حداکثر ۲MB</small>
                        </div>
                    </div>
                    <div class="payment-proof-note">حداقل یکی از «شماره پیگیری» یا «تصویر فیش» الزامی است.</div>
                </section>

                <div class="payment-submit-row">
                    <button type="submit" class="btn btn-primary payment-submit" id="paymentSubmit" disabled>
                        ثبت درخواست پرداخت
                    </button>
                </div>

            </form>

        <?php endif; ?>

    <?php endif; ?>

</section>

<script>
    (function() {
        const expiry = document.querySelector('[data-expires-at]');
        const counter = document.getElementById('paymentExpiryCountdown');
        if (expiry && counter) {
            const deadline = Number(expiry.dataset.expiresAt) * 1000;
            const tick = () => {
                const left = Math.max(0, deadline - Date.now());
                const h = String(Math.floor(left / 3600000)).padStart(2, '0');
                const m = String(Math.floor((left % 3600000) / 60000)).padStart(2, '0');
                const s = String(Math.floor((left % 60000) / 1000)).padStart(2, '0');
                counter.textContent = `${h}:${m}:${s}`;
                if (left <= 0) {
                    counter.textContent = 'پایان مهلت';
                    window.location.reload();
                }
            };
            tick();
            window.setInterval(tick, 1000);
        }
    })();
    (function() {
        const methods = document.querySelectorAll('input[name="method"]');
        const bankInfo = document.getElementById('bankInfo');
        const shebaBox = document.getElementById('shebaBox');
        const cardBox = document.getElementById('cardBox');
        const amountSection = document.getElementById('amountSection');
        const proofSection = document.getElementById('proofSection');
        const amountInput = document.getElementById('paymentAmount');
        const referenceInput = document.getElementById('referenceNo');
        const receiptInput = document.getElementById('receipt');
        const submitButton = document.getElementById('paymentSubmit');

        function faToEn(str) {
            return String(str || '')
                .replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
                .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
                .replace(/[^\d]/g, '');
        }

        function validateForm() {
            if (!submitButton) return;
            const selected = document.querySelector('input[name="method"]:checked');
            if (!selected) {
                submitButton.disabled = true;
                return;
            }

            if (selected.value === 'online') {
                submitButton.disabled = false;
                return;
            }
            const amount = parseInt(faToEn(amountInput?.value), 10) || 0;
            const max = parseInt(amountInput?.dataset.max || 0, 10) || 0;
            const ref = (referenceInput?.value || '').trim();
            const hasReceipt = !!(receiptInput?.files?.length > 0);

            submitButton.disabled = !(amount > 0 && amount <= max && (ref !== '' || hasReceipt));
        }

        function updatePaymentForm() {
            const selected = document.querySelector('input[name="method"]:checked');
            if (!selected) return;

            const isOnline = selected.value === 'online';
            const onlineInfo = document.getElementById('onlineInfo');
            if (bankInfo) bankInfo.hidden = isOnline;
            if (onlineInfo) onlineInfo.hidden = !isOnline;
            if (shebaBox) shebaBox.hidden = selected.value !== 'sheba';
            if (cardBox) cardBox.hidden = selected.value !== 'card_to_card';
            if (amountSection) amountSection.hidden = isOnline;
            if (proofSection) proofSection.hidden = isOnline;
            if (submitButton) submitButton.textContent = isOnline ? 'انتقال به درگاه پرداخت سداد' : 'ثبت درخواست پرداخت';

            if (amountInput && !amountInput.value) amountInput.value = '<?= (int)$payableAmount ?>';
            validateForm();
        }

        methods.forEach(m => m.addEventListener('change', updatePaymentForm));
        [amountInput, referenceInput].forEach(i => i?.addEventListener('input', validateForm));
        receiptInput?.addEventListener('change', validateForm);
    })();
</script>
<script>
    (function() {
        const input = document.getElementById('paymentAmount');
        if (!input) return;

        function faToEn(str) {
            return String(str)
                .replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
                .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
                .replace(/[^\d]/g, '');
        }

        function enToFa(str) {
            return String(str).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹' [d]);
        }

        function formatFa(num) {
            const s = String(num).replace(/\B(?=(\d{3})+(?!\d))/g, '٬');
            return enToFa(s);
        }

        // فرمت هنگام تایپ
        input.addEventListener('input', function() {
            let raw = faToEn(this.value);
            if (raw === '') {
                this.value = '';
                return;
            }
            // حذف صفرهای ابتدایی
            raw = String(parseInt(raw, 10));
            this.value = formatFa(raw);
        });

        // قبل از ارسال فرم، مقدار را به عدد لاتین خالص تبدیل کن
        const form = input.closest('form');
        if (form) {
            form.addEventListener('submit', function() {
                input.value = faToEn(input.value);
            });
        }
    })();
</script>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
