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
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>نتیجه پرداخت</title><body style="font-family:tahoma;max-width:640px;margin:50px auto;padding:24px;text-align:center"><h2>' . $safe . '</h2><p><a href="/account-orders">بازگشت به سفارش‌های من</a></p></body></html>';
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
        SELECT gt.*, ps.id AS submission_id, ps.status AS submission_status,
               ps.invoice_id, ps.user_id, i.total AS invoice_total,
               i.paid_total, i.order_id, o.order_number
        FROM sadad_gateway_transactions gt
        INNER JOIN payment_submissions ps ON ps.id = gt.payment_submission_id
        INNER JOIN invoices i ON i.id = ps.invoice_id
        INNER JOIN orders o ON o.id = i.order_id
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

    $ref = (string)($verified['RetrivalRefNo'] ?? '');
    $trace = (string)($verified['SystemTraceNo'] ?? '');
    $amountToman = (int)$tx['amount_toman'];

    $db->prepare("
        UPDATE sadad_gateway_transactions
        SET status='verified', verify_res_code=?, retrieval_ref_no=?, system_trace_no=?,
            verified_amount_rials=?, verify_payload=?, callback_payload=?, verified_at=NOW(), updated_at=NOW()
        WHERE id=? AND status='pending'
    ")->execute([
        $verifyCode, $ref, $trace, $verifiedRials,
        json_encode($verified, JSON_UNESCAPED_UNICODE),
        json_encode($_POST, JSON_UNESCAPED_UNICODE),
        (int)$tx['id']
    ]);

    $db->prepare("UPDATE payment_submissions SET status='verified', reference_no=?, updated_at=NOW() WHERE id=? AND status='pending'")
        ->execute([$ref !== '' ? $ref : $trace, (int)$tx['submission_id']]);

    $gross = OrderLifecycleService::grossVerifiedPaid($db, (int)$tx['invoice_id']);
    $refunded = OrderLifecycleService::refundedTotal($db, (int)$tx['invoice_id']);
    $netPaid = max(0, $gross - $refunded);
    $invoiceTotal = (int)$tx['invoice_total'];
    $invoiceStatus = $netPaid >= $invoiceTotal ? 'paid' : ($netPaid > 0 ? 'partial' : 'unpaid');
    $remaining = max(0, $invoiceTotal - $netPaid);
    $db->prepare("
        UPDATE invoices
        SET paid_total=?, status=?, reconciliation_type=?, reconciliation_amount=?
        WHERE id=?
    ")->execute([
        $netPaid,
        $invoiceStatus,
        $remaining > 0 ? 'debtor' : 'settled',
        $remaining,
        (int)$tx['invoice_id']
    ]);

    // Keep the order in financial review; the normal admin workflow advances fulfilment.
    $db->prepare("UPDATE orders SET status='pending_review', updated_at=NOW() WHERE id=? AND status='awaiting_payment'")
        ->execute([(int)$tx['order_id']]);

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
