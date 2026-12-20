<?php
declare(strict_types=1);

/* Sadad IPG callback: Sadad posts transaction result here. */
$__bp = [
    __DIR__ . '/../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) { require_once $__b; break; }
}
unset($__bp, $__b);

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/app/services/SadadGatewayService.php';
require_once ROOT_PATH . '/app/services/OrderLifecycleService.php';

$db = db();
$finish = static function (string $message, bool $ok = false): void {
    http_response_code($ok ? 200 : 400);
    header('Content-Type: text/html; charset=utf-8');
    $safe = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>نتیجه پرداخت</title><link rel="stylesheet" href="/assets/css/payment-callback.css?v=' . (int) @filemtime(__DIR__ . '/assets/css/payment-callback.css') . '"></head><body class="payment-callback-page"><h2>' . $safe . '</h2><p><a href="/account-orders">بازگشت به سفارش‌های من</a></p></body></html>';
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $finish('درخواست بازگشت درگاه معتبر نیست.');
}

$orderId = (int)($_POST['OrderId'] ?? $_POST['orderId'] ?? 0);
$token = trim((string)($_POST['token'] ?? $_POST['Token'] ?? ''));
$resCode = (int)($_POST['ResCode'] ?? -999);

if ($orderId <= 0 || $token === '') {
    $finish('اطلاعات بازگشتی بانک ناقص است.');
}

try {
    $db->beginTransaction();

    $stmt = $db->prepare("
        SELECT gt.*
        FROM sadad_gateway_transactions gt
        WHERE gt.sadad_order_id = ?
        LIMIT 1 FOR UPDATE
    ");
    $stmt->execute([$orderId]);
    $tx = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$tx) {
        $db->rollBack();
        $finish('تراکنش مربوط به این بازگشت در سایت پیدا نشد.');
    }

    // Authenticate the callback before revealing whether this Sadad order was already verified.
    if (!hash_equals((string)$tx['token'], $token)) {
        $db->rollBack();
        $finish('توکن بازگشتی با درخواست ثبت‌شده مطابقت ندارد.');
    }

    // Read the linked submission without locking it. The settlement phase
    // acquires locks in the canonical order: order -> invoice -> submission.
    $submissionInfo = $db->prepare("
        SELECT id, status, invoice_id, user_id
        FROM payment_submissions
        WHERE id = ?
        LIMIT 1
    ");
    $submissionInfo->execute([(int)$tx['payment_submission_id']]);
    $submission = $submissionInfo->fetch(PDO::FETCH_ASSOC);
    if (!$submission) {
        $db->rollBack();
        $finish('درخواست پرداخت مرتبط با تراکنش بانکی پیدا نشد.');
    }
    $tx['submission_id'] = (int)$submission['id'];
    $tx['invoice_id'] = (int)$submission['invoice_id'];
    $tx['user_id'] = (int)$submission['user_id'];

    // Resolve the display order number without taking invoice/order locks here.
    // Settlement later locks rows consistently through OrderLifecycleService.
    $orderLookup = $db->prepare("
        SELECT o.order_number
        FROM invoices i
        INNER JOIN orders o ON o.id = i.order_id
        WHERE i.id = ?
        LIMIT 1
    ");
    $orderLookup->execute([(int)$tx['invoice_id']]);
    $orderNumber = $orderLookup->fetchColumn();
    if ($orderNumber === false) {
        $db->rollBack();
        $finish('سفارش مرتبط با تراکنش بانکی پیدا نشد.');
    }
    $tx['order_number'] = (string)$orderNumber;

    if ($tx['status'] === 'verified') {
        $db->commit();
        header('Location: /payment?order=' . rawurlencode((string)$tx['order_number']) . '&paid=1', true, 303);
        exit;
    }
    // Callback fields (including ResCode) are browser-delivered and are not proof of settlement.
    // Persist non-secret callback evidence, release the lock, then verify every callback server-to-server.
    $callbackEvidence = [
        'OrderId' => $orderId,
        'ResCode' => $resCode,
        'token_present' => true,
    ];
    $db->prepare("UPDATE sadad_gateway_transactions SET callback_res_code=?, callback_payload=?, updated_at=NOW() WHERE id=? AND status='pending'")
        ->execute([$resCode, json_encode($callbackEvidence, JSON_UNESCAPED_UNICODE), (int)$tx['id']]);
    $db->commit();

    // The verified bank response, not the callback's ResCode, decides payment success or failure.
    $verified = SadadGatewayService::verify($token);
    $verifyCode = (int)($verified['ResCode'] ?? -999);
    if (!in_array($verifyCode, [0, 100], true)) {
        $db->beginTransaction();
        $db->prepare("UPDATE sadad_gateway_transactions SET status='verify_failed', verify_res_code=?, verify_payload=?, updated_at=NOW() WHERE id=? AND status='pending'")
            ->execute([$verifyCode, json_encode($verified, JSON_UNESCAPED_UNICODE), (int)$tx['id']]);
        $db->prepare("UPDATE payment_submissions SET status='rejected', updated_at=NOW() WHERE id=? AND status='pending'")
            ->execute([(int)$tx['submission_id']]);
        $db->commit();
        $finish('بانک پرداخت را تأیید نهایی نکرد. لطفاً با پشتیبانی تماس بگیرید.');
    }

    $verifiedOrderId = (int)($verified['OrderId'] ?? 0);
    $verifiedRials = (int)($verified['Amount'] ?? 0);
    if ($verifiedOrderId !== $orderId || $verifiedRials !== (int)$tx['amount_rials']) {
        $db->beginTransaction();
        $db->prepare("UPDATE sadad_gateway_transactions SET status='verify_failed', verify_res_code=?, verify_payload=?, updated_at=NOW() WHERE id=? AND status='pending'")
            ->execute([$verifyCode, json_encode($verified, JSON_UNESCAPED_UNICODE), (int)$tx['id']]);
        $db->prepare("UPDATE payment_submissions SET status='rejected', updated_at=NOW() WHERE id=? AND status='pending'")
            ->execute([(int)$tx['submission_id']]);
        $db->commit();
        $finish('مبلغ یا شماره سفارش تأییدشده توسط بانک با اطلاعات فاکتور مطابقت ندارد.');
    }

    $db->beginTransaction();
    $lock = $db->prepare("SELECT status FROM sadad_gateway_transactions WHERE id=? FOR UPDATE");
    $lock->execute([(int)$tx['id']]);
    $currentStatus = (string)$lock->fetchColumn();
    if ($currentStatus === 'verified') {
        $db->commit();
        $finish('پرداخت با موفقیت تأیید شده است.', true);
    }
    if ($currentStatus !== 'pending') {
        $db->rollBack();
        $finish('وضعیت تراکنش قابل تأیید نیست؛ با پشتیبانی تماس بگیرید.');
    }

    // Lock in the same order used by admin finance and OrderLifecycleService.
    $orderIdLookup = $db->prepare("SELECT order_id FROM invoices WHERE id=? LIMIT 1");
    $orderIdLookup->execute([(int)$tx['invoice_id']]);
    $linkedOrderId = $orderIdLookup->fetchColumn();
    if ($linkedOrderId !== false && $linkedOrderId !== null) {
        $orderLock = $db->prepare("SELECT id FROM orders WHERE id=? LIMIT 1 FOR UPDATE");
        $orderLock->execute([(int)$linkedOrderId]);
        if ($orderLock->fetchColumn() === false) {
            $db->rollBack();
            $finish('سفارش مرتبط با فاکتور پیدا نشد.');
        }
    }

    $invoiceLock = $db->prepare("SELECT id FROM invoices WHERE id=? LIMIT 1 FOR UPDATE");
    $invoiceLock->execute([(int)$tx['invoice_id']]);
    if ($invoiceLock->fetchColumn() === false) {
        $db->rollBack();
        $finish('فاکتور مرتبط با پرداخت پیدا نشد.');
    }

    $submissionLock = $db->prepare("SELECT status FROM payment_submissions WHERE id=? LIMIT 1 FOR UPDATE");
    $submissionLock->execute([(int)$tx['submission_id']]);
    if ((string)$submissionLock->fetchColumn() !== 'pending') {
        $db->rollBack();
        $finish('وضعیت درخواست پرداخت با تراکنش بانکی هم‌خوانی ندارد؛ با پشتیبانی تماس بگیرید.');
    }

    $ref = (string)($verified['RetrivalRefNo'] ?? '');
    $trace = (string)($verified['SystemTraceNo'] ?? '');
    $transactionUpdate = $db->prepare("
        UPDATE sadad_gateway_transactions
        SET status='verified', verify_res_code=?, retrieval_ref_no=?, system_trace_no=?,
            verified_amount_rials=?, verify_payload=?, callback_payload=?, verified_at=NOW(), updated_at=NOW()
        WHERE id=? AND status='pending'
    ");
    $transactionUpdate->execute([
        $verifyCode, $ref, $trace, $verifiedRials,
        json_encode($verified, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        json_encode($callbackEvidence, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        (int)$tx['id']
    ]);
    if ($transactionUpdate->rowCount() !== 1) {
        throw new RuntimeException('ثبت وضعیت تأیید تراکنش سداد ناموفق بود.');
    }

    $submissionUpdate = $db->prepare("
        UPDATE payment_submissions
        SET status='verified', reference_no=?, updated_at=NOW()
        WHERE id=? AND status='pending'
    ");
    $submissionUpdate->execute([
        $ref !== '' ? $ref : $trace,
        (int)$tx['submission_id']
    ]);
    if ($submissionUpdate->rowCount() !== 1) {
        throw new RuntimeException('ثبت وضعیت درخواست پرداخت سداد ناموفق بود.');
    }

    // The shared lifecycle service updates invoice/order payment states and
    // releases a fully settled order through the guarded transition graph.
    OrderLifecycleService::reconcileVerifiedPayment(
        $db,
        (int)$tx['invoice_id'],
        null,
        'sadad_callback'
    );

    $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip) VALUES (?, 'sadad_payment_verified', 'payment_submission', ?, ?)")
        ->execute([(int)$tx['user_id'], (int)$tx['submission_id'], $_SERVER['REMOTE_ADDR'] ?? null]);

    $db->commit();

    header('Location: /payment?order=' . rawurlencode((string)$tx['order_number']) . '&paid=1', true, 303);
    exit;
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('SADAD CALLBACK ERROR: ' . $e->getMessage());
    $finish('بررسی پرداخت با خطا مواجه شد. لطفاً با پشتیبانی رابطی تماس بگیرید.');
}
