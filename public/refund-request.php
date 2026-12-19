<?php
declare(strict_types=1);

/* Customer refund request. A request records a payable obligation; it does not
 * claim that money has already been transferred to the customer. */
$__bp = [__DIR__ . '/../sock-b2b/config/bootstrap.php', __DIR__ . '/../config/bootstrap.php'];
foreach ($__bp as $__b) {
    if (is_file($__b)) { require_once $__b; break; }
}
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/app/services/OrderLifecycleService.php';

if (!is_customer_logged_in()) {
    header('Location: ' . (is_admin_logged_in() ? '/admin' : '/'));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /account-orders');
    exit;
}
verify_csrf();

$db = db();
$userId = (int)($_SESSION['customer_id'] ?? 0);
$invoiceNumber = trim((string)($_POST['invoice_number'] ?? ''));
$iban = strtoupper(preg_replace('/\s+/', '', (string)($_POST['sheba'] ?? '')));
$holder = trim((string)($_POST['account_holder'] ?? ''));

// Iranian IBAN: normalize and validate length + ISO 13616 mod-97 checksum.
if (preg_match('/^\d{24}$/', $iban)) $iban = 'IR' . $iban;
if (!preg_match('/^IR\d{24}$/', $iban)) {
    header('Location: /account-orders?refund_error=shaba'); exit;
}
$rearranged = substr($iban, 4) . substr($iban, 0, 4);
$numeric = '';
foreach (str_split($rearranged) as $ch) $numeric .= ctype_alpha($ch) ? (string)(ord($ch) - 55) : $ch;
$remainder = 0;
foreach (str_split($numeric) as $digit) $remainder = (($remainder * 10) + (int)$digit) % 97;
if ($remainder !== 1 || $holder === '') {
    header('Location: /account-orders?refund_error=shaba'); exit;
}

$stmt = $db->prepare("
    SELECT i.id, i.order_id, i.total, i.status AS invoice_status, o.status AS order_status
    FROM invoices i
    INNER JOIN orders o ON o.id = i.order_id
    WHERE i.invoice_number = ? AND i.user_id = ?
    LIMIT 1
");
$stmt->execute([$invoiceNumber, $userId]);
$invoice = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$invoice) { header('Location: /account-orders'); exit; }

$paid = OrderLifecycleService::grossVerifiedPaid($db, (int)$invoice['id']);
$refunded = OrderLifecycleService::refundedTotal($db, (int)$invoice['id']);
$effectiveTotal = $invoice['invoice_status'] === 'void' ? 0 : (int)$invoice['total'];
$refundable = max(0, $paid - $refunded - $effectiveTotal);
if ($refundable <= 0) { header('Location: /account-orders'); exit; }

$chk = $db->prepare("SELECT COUNT(*) FROM refund_requests WHERE invoice_id = ? AND status IN ('pending','approved','partially_paid')");
$chk->execute([(int)$invoice['id']]);
if ((int)$chk->fetchColumn() > 0) { header('Location: /account-orders?refund=pending'); exit; }

$type = in_array($invoice['order_status'], ['cancelled', 'expired'], true) || $invoice['invoice_status'] === 'void'
    ? 'cancelled_order' : 'overpayment';
$requestNumber = 'RF-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
$reason = $type === 'cancelled_order' ? 'درخواست استرداد مانده وجه سفارش لغوشده' : 'درخواست استرداد اضافه‌پرداخت';

$db->beginTransaction();
try {
    // Re-check the outstanding amount under invoice lock to avoid concurrent duplicate requests.
    $lock = $db->prepare('SELECT id FROM invoices WHERE id = ? FOR UPDATE');
    $lock->execute([(int)$invoice['id']]);
    if (!$lock->fetchColumn()) throw new RuntimeException('فاکتور یافت نشد.');
    $dup = $db->prepare("SELECT COUNT(*) FROM refund_requests WHERE invoice_id = ? AND status IN ('pending','approved','partially_paid')");
    $dup->execute([(int)$invoice['id']]);
    if ((int)$dup->fetchColumn() > 0) throw new RuntimeException('برای این فاکتور درخواست استرداد باز وجود دارد.');

    $insert = $db->prepare("
        INSERT INTO refund_requests
          (request_number, order_id, invoice_id, user_id, type, reason, iban, account_holder, refund_amount, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
    ");
    $insert->execute([
        $requestNumber, (int)$invoice['order_id'], (int)$invoice['id'], $userId,
        $type, $reason, $iban, $holder, $refundable,
    ]);
    $requestId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip) VALUES (?, 'refund.requested', ?, ?, 'refund', ?, ?)")
        ->execute([
            $userId, $reason,
            json_encode(['invoice_id' => (int)$invoice['id'], 'amount' => $refundable, 'request_number' => $requestNumber], JSON_UNESCAPED_UNICODE),
            $requestId, $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('REFUND REQUEST ERROR: ' . $e->getMessage());
    header('Location: /account-orders?refund_error=failed'); exit;
}

header('Location: /account-orders?refund=ok');
exit;
