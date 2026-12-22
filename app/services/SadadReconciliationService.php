<?php
declare(strict_types=1);

/**
 * Bank-side reconciliation for Sadad transactions whose callback verification
 * was interrupted. The verifier is injected so the full state machine can be
 * exercised against a local test database without contacting the real bank.
 */
final class SadadReconciliationService
{
    /**
     * @param callable(string):array $verify Bank Verify API adapter.
     * @return array{pending:int,verified:int,failed:int,errors:int}
     */
    public static function run(PDO $db, callable $verify, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $stmt = $db->prepare("
            SELECT gt.*, ps.id AS submission_id, ps.user_id,
                   i.id AS invoice_id
            FROM sadad_gateway_transactions gt
            INNER JOIN payment_submissions ps ON ps.id = gt.payment_submission_id
            INNER JOIN invoices i ON i.id = ps.invoice_id
            WHERE gt.status = 'pending' AND ps.status='pending' AND ps.method='online'
              AND COALESCE(gt.token,'')<>''
              AND gt.created_at < NOW() - INTERVAL 5 MINUTE
              AND gt.created_at > NOW() - INTERVAL 24 HOUR
            ORDER BY gt.id ASC
            LIMIT {$limit}
        ");
        $stmt->execute();
        $pending = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $summary = [
            'pending' => count($pending),
            'verified' => 0,
            'failed' => 0,
            'errors' => 0,
        ];

        foreach ($pending as $tx) {
            try {
                $response = $verify((string)$tx['token']);
                if (!is_array($response)) {
                    throw new RuntimeException('Sadad Verify returned a non-array response.');
                }

                $verifyCode = (int)($response['ResCode'] ?? -999);
                if (!in_array($verifyCode, [0, 100], true)) {
                    if (self::markFailed($db, $tx, $verifyCode, $response)) {
                        $summary['failed']++;
                    }
                    continue;
                }

                $verifiedOrderId = (int)($response['OrderId'] ?? 0);
                $verifiedRials = (int)($response['Amount'] ?? 0);
                if (
                    $verifiedOrderId !== (int)$tx['sadad_order_id'] ||
                    $verifiedRials !== (int)$tx['amount_rials']
                ) {
                    if (self::markFailed($db, $tx, $verifyCode, $response)) {
                        $summary['failed']++;
                    }
                    continue;
                }

                if (self::markVerified($db, $tx, $verifyCode, $verifiedRials, $response)) {
                    $summary['verified']++;
                }
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                // Temporary transport/API/database errors remain pending for a later retry.
                error_log('SADAD REVERIFY ' . (int)$tx['id'] . ' FAILED: ' . $e->getMessage());
                $summary['errors']++;
            }
        }

        return $summary;
    }

    private static function lockPendingTransaction(PDO $db, int $transactionId): bool
    {
        $lock = $db->prepare("
            SELECT status
            FROM sadad_gateway_transactions
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ");
        $lock->execute([$transactionId]);
        return (string)$lock->fetchColumn() === 'pending';
    }

    /**
     * Lock order and invoice before the payment submission. This matches the
     * finance center and OrderLifecycleService lock order and prevents
     * invoice/order/submission deadlocks during concurrent verification.
     */
    private static function lockOrderAndInvoice(PDO $db, int $invoiceId): void
    {
        $lookup = $db->prepare("SELECT order_id FROM invoices WHERE id = ? LIMIT 1");
        $lookup->execute([$invoiceId]);
        $orderId = $lookup->fetchColumn();
        if ($orderId === false) {
            throw new RuntimeException('Invoice not found during Sadad reconciliation.');
        }

        if ($orderId !== null) {
            $order = $db->prepare("SELECT id FROM orders WHERE id = ? LIMIT 1 FOR UPDATE");
            $order->execute([(int)$orderId]);
            if ($order->fetchColumn() === false) {
                throw new RuntimeException('Order not found during Sadad reconciliation.');
            }
        }

        $invoice = $db->prepare("SELECT id FROM invoices WHERE id = ? LIMIT 1 FOR UPDATE");
        $invoice->execute([$invoiceId]);
        if ($invoice->fetchColumn() === false) {
            throw new RuntimeException('Invoice not found during Sadad reconciliation.');
        }
    }

    private static function lockPendingSubmission(PDO $db, int $submissionId): bool
    {
        $lock = $db->prepare("
            SELECT status
            FROM payment_submissions
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ");
        $lock->execute([$submissionId]);
        $status = $lock->fetchColumn();
        if ($status === false) {
            throw new RuntimeException('Sadad payment submission no longer exists.');
        }
        if ((string)$status !== 'pending') {
            throw new RuntimeException('Sadad payment submission is not pending during reconciliation.');
        }
        return true;
    }

    private static function markFailed(PDO $db, array $tx, int $verifyCode, array $response): bool
    {
        $db->beginTransaction();
        try {
            if (!self::lockPendingTransaction($db, (int)$tx['id'])) {
                $db->commit();
                return false;
            }
            self::lockPendingSubmission($db, (int)$tx['submission_id']);

            $payload = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $update = $db->prepare("
                UPDATE sadad_gateway_transactions
                SET status='verify_failed', verify_res_code=?, verify_payload=?, updated_at=NOW()
                WHERE id=? AND status='pending'
            ");
            $update->execute([$verifyCode, $payload, (int)$tx['id']]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Sadad transaction state changed while marking verification failure.');
            }

            $db->prepare("
                UPDATE payment_submissions
                SET status='rejected', updated_at=NOW()
                WHERE id=? AND status='pending'
            ")->execute([(int)$tx['submission_id']]);

            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private static function markVerified(
        PDO $db,
        array $tx,
        int $verifyCode,
        int $verifiedRials,
        array $response
    ): bool {
        $db->beginTransaction();
        try {
            // Callback and cron use the same lock order, making the transition idempotent.
            if (!self::lockPendingTransaction($db, (int)$tx['id'])) {
                $db->commit();
                return false;
            }
            self::lockOrderAndInvoice($db, (int)$tx['invoice_id']);
            self::lockPendingSubmission($db, (int)$tx['submission_id']);

            $reference = (string)($response['RetrivalRefNo'] ?? '');
            $trace = (string)($response['SystemTraceNo'] ?? '');
            $payload = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            $update = $db->prepare("
                UPDATE sadad_gateway_transactions
                SET status='verified', verify_res_code=?, retrieval_ref_no=?, system_trace_no=?,
                    verified_amount_rials=?, verify_payload=?, verified_at=NOW(), updated_at=NOW()
                WHERE id=? AND status='pending'
            ");
            $update->execute([
                $verifyCode,
                $reference,
                $trace,
                $verifiedRials,
                $payload,
                (int)$tx['id'],
            ]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Sadad transaction state changed while recording verification.');
            }

            $submission = $db->prepare("
                UPDATE payment_submissions
                SET status='verified', reference_no=?, updated_at=NOW()
                WHERE id=? AND status='pending'
            ");
            $submission->execute([
                $reference !== '' ? $reference : $trace,
                (int)$tx['submission_id'],
            ]);
            if ($submission->rowCount() !== 1) {
                throw new RuntimeException('Sadad submission state changed while recording verification.');
            }

            OrderLifecycleService::reconcileVerifiedPayment(
                $db,
                (int)$tx['invoice_id'],
                null,
                'sadad_reconciliation'
            );

            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'sadad_payment_reverified', 'payment_submission', ?, NULL)
            ")->execute([(int)$tx['user_id'], (int)$tx['submission_id']]);

            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
