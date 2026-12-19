<?php

declare(strict_types=1);

require_once __DIR__ . '/SalesCommissionService.php';

/**
 * Rabeti Phase 059 — bank refund instruction workflow.
 *
 * "Issued" means an instruction was prepared for bank execution.
 * It is NOT a completed cash movement. Only confirmInstruction(),
 * after an operator verifies the actual bank transfer, inserts the
 * completed financial transaction and updates the refund request.
 */
final class RefundPaymentInstructionService
{
    private const METHODS = ['sheba', 'card_to_card', 'cash', 'online'];

    public static function issueInstruction(
        PDO $db,
        int $refundRequestId,
        int $amount,
        string $method,
        int $adminId
    ): array {
        if ($refundRequestId <= 0 || $amount <= 0 || $adminId <= 0) {
            throw new InvalidArgumentException('اطلاعات درخواست، مبلغ یا کاربر معتبر نیست.');
        }
        if (!in_array($method, self::METHODS, true)) {
            throw new InvalidArgumentException('روش پرداخت معتبر نیست.');
        }

        $db->beginTransaction();
        try {
            $q = $db->prepare("
                SELECT rr.*, i.invoice_number, i.status AS invoice_status,
                       o.order_number
                FROM refund_requests rr
                INNER JOIN invoices i ON i.id = rr.invoice_id
                INNER JOIN orders o ON o.id = rr.order_id
                WHERE rr.id = ?
                FOR UPDATE
            ");
            $q->execute([$refundRequestId]);
            $request = $q->fetch(PDO::FETCH_ASSOC);
            if (!$request) {
                throw new RuntimeException('درخواست استرداد پیدا نشد.');
            }
            if (!in_array((string)$request['status'], ['pending','approved','partially_paid'], true)) {
                throw new RuntimeException('وضعیت درخواست اجازه صدور دستور پرداخت نمی‌دهد.');
            }

            $requestedMethod = (string)($request['refund_method'] ?? 'sheba');
            if ($method !== $requestedMethod) {
                throw new RuntimeException('روش دستور پرداخت باید مطابق روش دریافت انتخاب‌شده توسط مشتری باشد.');
            }
            if ($method === 'sheba' && empty($request['iban'])) {
                throw new RuntimeException('شماره شبای مقصد در درخواست مشتری ثبت نشده است.');
            }
            if ($method === 'card_to_card' && empty($request['card_number'])) {
                throw new RuntimeException('شماره کارت مقصد در درخواست مشتری ثبت نشده است.');
            }
            if ($method === 'cash' && (!empty($request['iban']) || !empty($request['card_number']))) {
                throw new RuntimeException('درخواست نقدی نباید اطلاعات مقصد بانکی داشته باشد.');
            }

            $paidByLedger = self::paidForRequest($db, $refundRequestId);
            $requested = (int)$request['refund_amount'];
            $remainingRequest = max(0, $requested - $paidByLedger);
            if ($remainingRequest <= 0) {
                throw new RuntimeException('این درخواست قبلاً به‌طور کامل تسویه شده است.');
            }
            if ($amount > $remainingRequest) {
                throw new RuntimeException('مبلغ دستور از مانده درخواست بیشتر است: ' . number_format($remainingRequest));
            }

            $pendingQ = $db->prepare("
                SELECT COALESCE(SUM(amount),0)
                FROM refund_payment_instructions
                WHERE refund_request_id = ? AND status = 'issued'
            ");
            $pendingQ->execute([$refundRequestId]);
            $alreadyIssued = (int)$pendingQ->fetchColumn();
            if ($amount + $alreadyIssued > $remainingRequest) {
                throw new RuntimeException(
                    'با احتساب دستورهای پرداخت صادرشده، مبلغ از مانده درخواست بیشتر می‌شود. مانده آزاد: '
                    . number_format(max(0, $remainingRequest - $alreadyIssued))
                );
            }

            $number = 'RPI-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $ins = $db->prepare("
                INSERT INTO refund_payment_instructions (
                    instruction_number, refund_request_id, invoice_id, user_id, amount,
                    destination_bank_name, destination_account_holder, destination_iban,
                    destination_account_number, destination_card_number,
                    method, status, issued_by, issued_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'issued', ?, NOW())
            ");
            $ins->execute([
                $number,
                $refundRequestId,
                (int)$request['invoice_id'],
                (int)$request['user_id'],
                $amount,
                $request['bank_name'] ?: null,
                $request['account_holder'] ?: null,
                $request['iban'] ?: null,
                $request['account_number'] ?: null,
                $request['card_number'] ?: null,
                $method,
                $adminId,
            ]);
            $id = (int)$db->lastInsertId();

            if ((string)$request['status'] === 'pending') {
                $db->prepare("UPDATE refund_requests SET status = 'approved', reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'")
                    ->execute([$adminId, $refundRequestId]);
            }

            $audit = $db->prepare("
                INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'refund.instruction.issued', ?, ?, 'refund_request', ?, ?)
            ");
            $audit->execute([
                $adminId,
                'صدور دستور پرداخت استرداد',
                json_encode([
                    'instruction_id' => $id,
                    'instruction_number' => $number,
                    'amount' => $amount,
                    'method' => $method,
                    'refund_request_id' => $refundRequestId,
                    'destination_card_number' => $request['card_number'] ?: null,
                ], JSON_UNESCAPED_UNICODE),
                $refundRequestId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            $db->commit();
            return ['id' => $id, 'instruction_number' => $number, 'amount' => $amount];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Confirm only after the actual bank movement is verified.
     * This is the only method in this service that creates a completed
     * refund financial transaction.
     */
    public static function confirmInstruction(
        PDO $db,
        int $instructionId,
        string $bankDocumentNo,
        string $bankReferenceNo,
        int $adminId
    ): array {
        $bankDocumentNo = trim($bankDocumentNo);
        $bankReferenceNo = trim($bankReferenceNo);
        if ($instructionId <= 0 || $adminId <= 0) {
            throw new InvalidArgumentException('شناسه دستور یا کاربر معتبر نیست.');
        }
        if ($bankDocumentNo === '' && $bankReferenceNo === '') {
            throw new InvalidArgumentException('شماره سند بانکی یا رسید تحویل نقدی / شماره پیگیری الزامی است.');
        }

        $db->beginTransaction();
        try {
            $q = $db->prepare("
                SELECT rpi.*, rr.refund_amount, rr.status AS request_status,
                       rr.paid_total AS request_paid_total,
                       i.invoice_number, i.total AS invoice_total, i.status AS invoice_status
                FROM refund_payment_instructions rpi
                INNER JOIN refund_requests rr ON rr.id = rpi.refund_request_id
                INNER JOIN invoices i ON i.id = rpi.invoice_id
                WHERE rpi.id = ?
                FOR UPDATE
            ");
            $q->execute([$instructionId]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('دستور پرداخت پیدا نشد.');
            if ((string)$row['status'] !== 'issued') {
                throw new RuntimeException('این دستور قبلاً تعیین تکلیف شده و قابل تأیید مجدد نیست.');
            }
            $isCashHandover = (string)($row['method'] ?? '') === 'cash';

            $requestId = (int)$row['refund_request_id'];
            $requestPaid = self::paidForRequest($db, $requestId);
            $requestRemaining = max(0, (int)$row['refund_amount'] - $requestPaid);
            $amount = (int)$row['amount'];
            if ($amount <= 0 || $amount > $requestRemaining) {
                throw new RuntimeException('مبلغ دستور با مانده واقعی درخواست سازگار نیست.');
            }

            // Global invoice ceiling: completed refunds cannot exceed verified receipts.
            $grossQ = $db->prepare("
                SELECT COALESCE(SUM(v.verified_amount),0)
                FROM payment_verifications v
                INNER JOIN payment_submissions ps ON ps.id = v.payment_submission_id
                WHERE ps.invoice_id = ? AND v.status IN ('verified','adjusted')
            ");
            $grossQ->execute([(int)$row['invoice_id']]);
            $grossPaid = (int)$grossQ->fetchColumn();

            $refundedQ = $db->prepare("
                SELECT COALESCE(SUM(amount),0)
                FROM financial_transactions
                WHERE invoice_id = ? AND type IN ('refund','creditor_settlement')
                  AND status = 'completed'
            ");
            $refundedQ->execute([(int)$row['invoice_id']]);
            $alreadyRefunded = (int)$refundedQ->fetchColumn();
            if ($alreadyRefunded + $amount > $grossPaid) {
                throw new RuntimeException(
                    'تأیید این پرداخت باعث عودت بیش از کل دریافتی تأییدشده می‌شود. مانده سقف: '
                    . number_format(max(0, $grossPaid - $alreadyRefunded))
                );
            }

            // Create the actual ledger transaction only at this confirmation step.
            $ft = $db->prepare("
                INSERT INTO financial_transactions (
                    invoice_id, user_id, type, amount, method, document_no,
                    reference_no, description, status, created_by, created_at,
                    completed_at, refund_request_id
                ) VALUES (?, ?, 'refund', ?, ?, ?, ?, ?, 'completed', ?, NOW(), NOW(), ?)
            ");
            $ft->execute([
                (int)$row['invoice_id'],
                (int)$row['user_id'],
                $amount,
                (string)$row['method'],
                $bankDocumentNo !== '' ? $bankDocumentNo : null,
                $bankReferenceNo !== '' ? $bankReferenceNo : null,
                ($isCashHandover ? 'تحویل نقدی' : 'استرداد بانکی') . ' | دستور ' . $row['instruction_number']
                    . ' | استرداد درخواست #' . $requestId
                    . ' | فاکتور ' . $row['invoice_number'],
                $adminId,
                $requestId,
            ]);
            $transactionId = (int)$db->lastInsertId();
            SalesCommissionService::reverseForRefund($db, (int)$row['invoice_id'], $transactionId);

            $upd = $db->prepare("
                UPDATE refund_payment_instructions
                SET status = 'confirmed', confirmed_by = ?, confirmed_at = NOW(),
                    bank_document_no = ?, bank_reference_no = ?,
                    financial_transaction_id = ?
                WHERE id = ? AND status = 'issued'
            ");
            $upd->execute([
                $adminId,
                $bankDocumentNo !== '' ? $bankDocumentNo : null,
                $bankReferenceNo !== '' ? $bankReferenceNo : null,
                $transactionId,
                $instructionId,
            ]);
            if ($upd->rowCount() !== 1) {
                throw new RuntimeException('دستور پرداخت هم‌زمان تغییر کرده است؛ عملیات لغو شد.');
            }

            $newPaid = $requestPaid + $amount;
            $newStatus = $newPaid >= (int)$row['refund_amount'] ? 'paid' : 'partially_paid';
            $rq = $db->prepare("
                UPDATE refund_requests
                SET paid_total = ?, status = ?,
                    refunded_at = CASE WHEN ? = 'paid' THEN NOW() ELSE refunded_at END,
                    refund_reference = ?
                WHERE id = ?
            ");
            $rq->execute([
                $newPaid,
                $newStatus,
                $newStatus,
                $bankReferenceNo !== '' ? $bankReferenceNo : $bankDocumentNo,
                $requestId,
            ]);

            // Keep invoice reconciliation synchronized with the single ledger source.
            $allRefundedQ = $db->prepare("
                SELECT COALESCE(SUM(amount),0)
                FROM financial_transactions
                WHERE invoice_id = ? AND type IN ('refund','creditor_settlement')
                  AND status = 'completed'
            ");
            $allRefundedQ->execute([(int)$row['invoice_id']]);
            $allRefunded = (int)$allRefundedQ->fetchColumn();
            $effectiveTotal = (string)$row['invoice_status'] === 'void'
                ? 0 : (int)$row['invoice_total'];
            $remainingCreditor = max(0, $grossPaid - $allRefunded - $effectiveTotal);
            $invoiceUpdate = $db->prepare("
                UPDATE invoices
                SET paid_total = GREATEST(0, ?),
                    reconciliation_type = ?,
                    reconciliation_amount = ?
                WHERE id = ?
            ");
            $invoiceUpdate->execute([
                $grossPaid - $allRefunded,
                $remainingCreditor > 0 ? 'creditor' : 'settled',
                $remainingCreditor,
                (int)$row['invoice_id'],
            ]);

            $audit = $db->prepare("
                INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'refund.instruction.confirmed', ?, ?, 'refund_request', ?, ?)
            ");
            $audit->execute([
                $adminId,
                $isCashHandover ? 'تأیید تحویل واقعی وجه نقد به مشتری' : 'تأیید انتقال واقعی وجه در بانک',
                json_encode([
                    'instruction_id' => $instructionId,
                    'financial_transaction_id' => $transactionId,
                    'amount' => $amount,
                    'request_paid_total' => $newPaid,
                    'request_status' => $newStatus,
                    'bank_document_no' => $bankDocumentNo,
                    'bank_reference_no' => $bankReferenceNo,
                ], JSON_UNESCAPED_UNICODE),
                $requestId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            $db->commit();
            return [
                'transaction_id' => $transactionId,
                'request_status' => $newStatus,
                'request_paid_total' => $newPaid,
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    private static function paidForRequest(PDO $db, int $requestId): int
    {
        $q = $db->prepare("
            SELECT COALESCE(SUM(amount),0)
            FROM financial_transactions
            WHERE refund_request_id = ? AND type = 'refund' AND status = 'completed'
        ");
        $q->execute([$requestId]);
        return (int)$q->fetchColumn();
    }
}
