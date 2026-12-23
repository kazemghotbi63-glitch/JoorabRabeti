<?php
declare(strict_types=1);
require_once __DIR__.'/AccountingJournalService.php';

/**
 * Phase 065-067 integration helpers.
 * Explicit/manual invocation only. No triggers or automatic backfill.
 */
final class AccountingIntegrationService
{
    private static function accountId(PDO $db,string $code): int {
        $s=$db->prepare("SELECT id FROM accounting_accounts WHERE account_code=? AND is_active=1");
        $s->execute([$code]);$id=(int)$s->fetchColumn();
        if(!$id)throw new RuntimeException("حساب فعال با کد {$code} پیدا نشد.");
        return $id;
    }
    private static function existing(PDO $db,string $type,string $source): int {
        $s=$db->prepare("SELECT id FROM accounting_journals WHERE source_type=? AND source_id=?");
        $s->execute([$type,$source]);return (int)$s->fetchColumn();
    }
    private static function post(PDO $db,string $type,string $source,string $date,string $desc,array $lines,int $admin): int {
        return AccountingJournalService::post($db,[
            'journal_date'=>$date,'description'=>$desc,'source_type'=>$type,'source_id'=>$source
        ],$lines,$admin);
    }

    /**
     * Run an accounting integration event in its own transaction or a savepoint
     * when the caller already owns a transaction. This makes FOR UPDATE effective.
     */
    private static function transactional(PDO $db, callable $callback, string $savepoint): int
    {
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        } else {
            $db->exec('SAVEPOINT ' . $savepoint);
        }

        try {
            $result = (int)$callback();
            if ($ownsTransaction) {
                $db->commit();
            } else {
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            return $result;
        } catch (Throwable $e) {
            if ($ownsTransaction) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } else {
                try {
                    $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                    $db->exec('RELEASE SAVEPOINT ' . $savepoint);
                } catch (Throwable $rollbackError) {
                    error_log('ACCOUNTING INTEGRATION SAVEPOINT ROLLBACK FAILED: ' . $rollbackError->getMessage());
                }
            }
            throw $e;
        }
    }

    /** Invoice recognition: Dr receivable / Cr sales / Cr VAT payable. */
    public static function postInvoice(PDO $db,int $invoiceId,int $adminId): int
    {
        if ($invoiceId <= 0 || $adminId <= 0) {
            throw new InvalidArgumentException('شناسه فاکتور یا مدیر نامعتبر است.');
        }

        return self::transactional($db, static function () use ($db, $invoiceId, $adminId): int {
            $s = $db->prepare("SELECT * FROM invoices WHERE id = ? FOR UPDATE");
            $s->execute([$invoiceId]);
            $i = $s->fetch(PDO::FETCH_ASSOC);
            if (!$i) {
                throw new RuntimeException('فاکتور پیدا نشد.');
            }
            if ($i['status'] === 'void') {
                throw new RuntimeException('فاکتور باطل‌شده قابل ثبت فروش نیست.');
            }

            $total = (int)$i['total'];
            $vat = (int)$i['vat_amount'];
            $net = $total - $vat;
            if ($total <= 0 || $vat < 0 || $net < 0) {
                throw new RuntimeException('مبالغ فاکتور معتبر نیست.');
            }

            $lines = [
                [
                    'account_id' => self::accountId($db, '1100'),
                    'debit' => $total,
                    'credit' => 0,
                    'invoice_id' => $invoiceId,
                    'order_id' => (int)$i['order_id'],
                    'customer_id' => (int)$i['user_id'],
                    'description' => 'مطالبه فاکتور ' . $i['invoice_number'],
                ],
                [
                    'account_id' => self::accountId($db, '4000'),
                    'debit' => 0,
                    'credit' => $net,
                    'invoice_id' => $invoiceId,
                    'order_id' => (int)$i['order_id'],
                    'customer_id' => (int)$i['user_id'],
                    'description' => 'درآمد فروش',
                ],
            ];
            if ($vat > 0) {
                $lines[] = [
                    'account_id' => self::accountId($db, '2100'),
                    'debit' => 0,
                    'credit' => $vat,
                    'invoice_id' => $invoiceId,
                    'order_id' => (int)$i['order_id'],
                    'customer_id' => (int)$i['user_id'],
                    'description' => 'مالیات و عوارض ثبت‌شده فاکتور',
                ];
            }

            return self::post(
                $db,
                'invoice_issue',
                (string)$invoiceId,
                substr((string)$i['issued_at'], 0, 10),
                'ثبت فروش فاکتور ' . $i['invoice_number'],
                $lines,
                $adminId
            );
        }, 'accounting_post_invoice');
    }

    /** Verified receipt: Dr bank/clearing / Cr customer receivable. */
    public static function postVerifiedPayment(PDO $db,int $verificationId,int $adminId): int
    {
        if ($verificationId <= 0 || $adminId <= 0) {
            throw new InvalidArgumentException('شناسه دریافت یا مدیر نامعتبر است.');
        }

        return self::transactional($db, static function () use ($db, $verificationId, $adminId): int {
            $s = $db->prepare("
                SELECT v.*, ps.method, ps.status AS submission_status, ps.user_id AS submission_user_id,
                       ps.invoice_id AS submission_invoice_id, ps.reference_no, i.invoice_number, i.order_id, i.user_id
                FROM payment_verifications v
                JOIN payment_submissions ps ON ps.id = v.payment_submission_id
                JOIN invoices i ON i.id = v.invoice_id
                WHERE v.id = ?
                  AND NOT EXISTS (
                    SELECT 1 FROM sadad_gateway_transactions sg
                    WHERE sg.payment_submission_id = ps.id
                  )
                FOR UPDATE
            ");
            $s->execute([$verificationId]);
            $v = $s->fetch(PDO::FETCH_ASSOC);
            if (!$v || !in_array($v['status'], ['verified', 'adjusted'], true)
                || $v['submission_status'] !== 'verified'
                || (int)$v['submission_user_id'] !== (int)$v['user_id']
                || (int)$v['submission_invoice_id'] !== (int)$v['invoice_id']) {
                throw new RuntimeException('دریافت تأییدشده یا مالکیت فاکتور معتبر نیست.');
            }

            $amount = (int)$v['verified_amount'];
            if ($amount <= 0) {
                throw new RuntimeException('مبلغ تأییدشده نامعتبر است.');
            }
            $invoiceJournal = $db->prepare("SELECT id FROM accounting_journals WHERE status='posted' AND source_type='invoice_issue' AND source_id=? LIMIT 1 FOR UPDATE");
            $invoiceJournal->execute([(string)$v['invoice_id']]);
            if (!$invoiceJournal->fetchColumn()) {
                throw new RuntimeException('ابتدا سند فروش فاکتور را در دفتر کل ثبت کنید.');
            }

            $debitCode = $v['method'] === 'online'
                ? '1020'
                : ($v['method'] === 'cash_receipt' ? '1000' : '1010');
            $lines = [
                [
                    'account_id' => self::accountId($db, $debitCode),
                    'debit' => $amount,
                    'credit' => 0,
                    'invoice_id' => (int)$v['invoice_id'],
                    'order_id' => (int)$v['order_id'],
                    'customer_id' => (int)$v['user_id'],
                    'description' => 'دریافت وجه فاکتور ' . $v['invoice_number'],
                ],
                [
                    'account_id' => self::accountId($db, '1100'),
                    'debit' => 0,
                    'credit' => $amount,
                    'invoice_id' => (int)$v['invoice_id'],
                    'order_id' => (int)$v['order_id'],
                    'customer_id' => (int)$v['user_id'],
                    'description' => 'تسویه دریافتنی مشتری',
                ],
            ];

            return self::post(
                $db,
                'payment_verification',
                (string)$verificationId,
                substr((string)$v['verified_at'], 0, 10),
                'ثبت دریافت تأییدشده ' . $v['invoice_number'],
                $lines,
                $adminId
            );
        }, 'accounting_post_verified_payment');
    }

    /**
     * Verified Sadad payment: Dr gateway clearing / Cr customer receivable.
     * Test attempts and mismatched rial/toman amounts are never posted.
     */
    public static function postVerifiedSadadTransaction(PDO $db,int $gatewayTransactionId,int $adminId): int
    {
        if ($gatewayTransactionId <= 0 || $adminId <= 0) {
            throw new InvalidArgumentException('شناسه تراکنش سداد یا مدیر نامعتبر است.');
        }

        return self::transactional($db, static function () use ($db, $gatewayTransactionId, $adminId): int {
            $lookup = $db->prepare("SELECT payment_submission_id FROM sadad_gateway_transactions WHERE id=? LIMIT 1");
            $lookup->execute([$gatewayTransactionId]);
            $submissionId = (int)$lookup->fetchColumn();
            if ($submissionId <= 0) {
                throw new RuntimeException('تراکنش سداد پیدا نشد.');
            }

            $submissionLookup = $db->prepare("SELECT invoice_id,user_id FROM payment_submissions WHERE id=? LIMIT 1");
            $submissionLookup->execute([$submissionId]);
            $submissionInfo = $submissionLookup->fetch(PDO::FETCH_ASSOC);
            if (!$submissionInfo) {
                throw new RuntimeException('درخواست پرداخت سداد پیدا نشد.');
            }
            $invoiceId = (int)$submissionInfo['invoice_id'];
            $userId = (int)$submissionInfo['user_id'];

            $orderLookup = $db->prepare("SELECT order_id,user_id FROM invoices WHERE id=? LIMIT 1");
            $orderLookup->execute([$invoiceId]);
            $invoiceInfo = $orderLookup->fetch(PDO::FETCH_ASSOC);
            $orderId = (int)($invoiceInfo['order_id'] ?? 0);
            if ($orderId <= 0 || (int)($invoiceInfo['user_id'] ?? 0) !== $userId) {
                throw new RuntimeException('سفارش یا مالک فاکتور مرتبط با پرداخت سداد معتبر نیست.');
            }

            $orderLock = $db->prepare("SELECT id,user_id FROM orders WHERE id=? LIMIT 1 FOR UPDATE");
            $orderLock->execute([$orderId]);
            $lockedOrder = $orderLock->fetch(PDO::FETCH_ASSOC);
            if (!$lockedOrder || (int)$lockedOrder['user_id'] !== $userId) {
                throw new RuntimeException('مالک سفارش با مالک درخواست پرداخت مطابقت ندارد.');
            }
            $invoiceLock = $db->prepare("SELECT id,user_id FROM invoices WHERE id=? LIMIT 1 FOR UPDATE");
            $invoiceLock->execute([$invoiceId]);
            $lockedInvoice = $invoiceLock->fetch(PDO::FETCH_ASSOC);
            if (!$lockedInvoice || (int)$lockedInvoice['user_id'] !== $userId) {
                throw new RuntimeException('مالک فاکتور با مالک درخواست پرداخت مطابقت ندارد.');
            }

            $gatewayLock = $db->prepare("SELECT * FROM sadad_gateway_transactions WHERE id=? LIMIT 1 FOR UPDATE");
            $gatewayLock->execute([$gatewayTransactionId]);
            $gateway = $gatewayLock->fetch(PDO::FETCH_ASSOC);
            $submissionLock = $db->prepare("SELECT status,method,invoice_id,user_id,claimed_amount FROM payment_submissions WHERE id=? LIMIT 1 FOR UPDATE");
            $submissionLock->execute([$submissionId]);
            $submission = $submissionLock->fetch(PDO::FETCH_ASSOC);

            if (
                !$gateway || !$submission ||
                $gateway['status'] !== 'verified' ||
                (int)($gateway['is_test'] ?? 0) !== 0 ||
                $submission['status'] !== 'verified' ||
                $submission['method'] !== 'online' ||
                (int)$submission['invoice_id'] !== $invoiceId ||
                (int)$submission['user_id'] !== $userId ||
                (int)$submission['claimed_amount'] !== (int)$gateway['amount_toman']
            ) {
                throw new RuntimeException('فقط پرداخت واقعی و تأییدشده سداد قابل سندگذاری است.');
            }

            $amountToman = (int)$gateway['amount_toman'];
            $amountRials = (int)$gateway['verified_amount_rials'];
            if ($amountToman <= 0 || $amountRials <= 0 ||
                $amountRials !== (int)$gateway['amount_rials'] ||
                $amountRials !== $amountToman * 10) {
                throw new RuntimeException('مبلغ ریالی تأییدشده با مبلغ تومانی تراکنش تطبیق ندارد.');
            }
            $invoiceJournal = $db->prepare("SELECT id FROM accounting_journals WHERE status='posted' AND source_type='invoice_issue' AND source_id=? LIMIT 1 FOR UPDATE");
            $invoiceJournal->execute([(string)$invoiceId]);
            if (!$invoiceJournal->fetchColumn()) {
                throw new RuntimeException('ابتدا سند فروش فاکتور را در دفتر کل ثبت کنید.');
            }

            $invoiceStmt = $db->prepare("SELECT invoice_number FROM invoices WHERE id=? LIMIT 1");
            $invoiceStmt->execute([$invoiceId]);
            $invoiceNumber = (string)$invoiceStmt->fetchColumn();
            $lines = [
                [
                    'account_id' => self::accountId($db, '1020'),
                    'debit' => $amountToman,
                    'credit' => 0,
                    'invoice_id' => $invoiceId,
                    'order_id' => $orderId,
                    'customer_id' => $userId,
                    'description' => 'دریافت تأییدشده سداد ' . $invoiceNumber,
                ],
                [
                    'account_id' => self::accountId($db, '1100'),
                    'debit' => 0,
                    'credit' => $amountToman,
                    'invoice_id' => $invoiceId,
                    'order_id' => $orderId,
                    'customer_id' => $userId,
                    'description' => 'تسویه دریافتنی مشتری از طریق سداد',
                ],
            ];

            return self::post(
                $db,
                'sadad_gateway_payment',
                (string)$gatewayTransactionId,
                substr((string)($gateway['verified_at'] ?? $gateway['updated_at']), 0, 10),
                'ثبت دریافت سداد فاکتور ' . $invoiceNumber,
                $lines,
                $adminId
            );
        }, 'accounting_post_sadad_payment');
    }

    /** Accrue cancellation/refund payable from an existing pending refund_payable transaction. */
    public static function postRefundPayable(PDO $db,int $transactionId,int $adminId): int
    {
        if ($transactionId <= 0 || $adminId <= 0) {
            throw new InvalidArgumentException('شناسه تعهد استرداد یا مدیر نامعتبر است.');
        }

        return self::transactional($db, static function () use ($db, $transactionId, $adminId): int {
            $s = $db->prepare("
                SELECT ft.*, i.invoice_number, i.order_id, i.user_id AS invoice_user_id,
                       rr.invoice_id AS refund_request_invoice_id,
                       COALESCE(rr.vat_refund_amount,0) AS vat_refund_amount
                FROM financial_transactions ft
                JOIN invoices i ON i.id = ft.invoice_id
                LEFT JOIN refund_requests rr ON rr.id = ft.refund_request_id
                WHERE ft.id = ?
                FOR UPDATE
            ");
            $s->execute([$transactionId]);
            $t = $s->fetch(PDO::FETCH_ASSOC);
            if (!$t || $t['type'] !== 'refund_payable' || $t['status'] !== 'pending') {
                throw new RuntimeException('فقط تعهد استرداد در انتظار قابل ثبت است.');
            }

            $amount = (int)$t['amount'];
            if ($amount <= 0) {
                throw new RuntimeException('مبلغ تعهد استرداد نامعتبر است.');
            }
            if ((int)$t['user_id'] !== (int)$t['invoice_user_id'] ||
                ($t['refund_request_invoice_id'] !== null && (int)$t['refund_request_invoice_id'] !== (int)$t['invoice_id'])) {
                throw new RuntimeException('مالک فاکتور یا درخواست مرجوعی با تعهد استرداد مطابقت ندارد.');
            }
            $invoiceJournal = $db->prepare("SELECT id FROM accounting_journals WHERE status='posted' AND source_type='invoice_issue' AND source_id=? LIMIT 1 FOR UPDATE");
            $invoiceJournal->execute([(string)$t['invoice_id']]);
            if (!$invoiceJournal->fetchColumn()) {
                throw new RuntimeException('ابتدا سند فروش فاکتور را در دفتر کل ثبت کنید.');
            }

            $vatRefund = (int)$t['vat_refund_amount'];
            if ($vatRefund < 0 || $vatRefund > $amount) {
                throw new RuntimeException('مالیات قابل برگشت از مبلغ تعهد استرداد بیشتر است؛ سندگذاری متوقف شد.');
            }
            $netRefund = $amount - $vatRefund;
            $lines = [];
            if ($netRefund > 0) {
                $lines[] = [
                    'account_id' => self::accountId($db, '4100'),
                    'debit' => $netRefund,
                    'credit' => 0,
                    'invoice_id' => (int)$t['invoice_id'],
                    'order_id' => (int)$t['order_id'],
                    'customer_id' => (int)$t['user_id'],
                    'description' => 'برگشت از فروش بدون مالیات',
                ];
            }
            if ($vatRefund > 0) {
                $lines[] = [
                    'account_id' => self::accountId($db, '2100'),
                    'debit' => $vatRefund,
                    'credit' => 0,
                    'invoice_id' => (int)$t['invoice_id'],
                    'order_id' => (int)$t['order_id'],
                    'customer_id' => (int)$t['user_id'],
                    'description' => 'برگشت مالیات و عوارض مرتبط با استرداد',
                ];
            }
            $lines[] = [
                'account_id' => self::accountId($db, '2200'),
                'debit' => 0,
                'credit' => $amount,
                'invoice_id' => (int)$t['invoice_id'],
                'order_id' => (int)$t['order_id'],
                'customer_id' => (int)$t['user_id'],
                'description' => 'بدهی استرداد به مشتری',
            ];

            return self::post(
                $db,
                'refund_payable',
                (string)$transactionId,
                substr((string)$t['created_at'], 0, 10),
                'شناسایی تعهد استرداد ' . $t['invoice_number'],
                $lines,
                $adminId
            );
        }, 'accounting_post_refund_payable');
    }

    /** Actual completed refund only; debit customer refund liability, credit bank. */
    public static function postCompletedRefund(PDO $db,int $transactionId,int $adminId): int
    {
        if ($transactionId <= 0 || $adminId <= 0) {
            throw new InvalidArgumentException('شناسه تراکنش عودت یا مدیر نامعتبر است.');
        }

        // Serialize refund journal postings per invoice. Without this lock,
        // two different refunds could both consume the same outstanding liability.
        $ownsTransaction = !$db->inTransaction();
        $savepoint = 'accounting_completed_refund';
        if ($ownsTransaction) {
            $db->beginTransaction();
        } else {
            $db->exec('SAVEPOINT ' . $savepoint);
        }

        try {
            // Resolve the invoice id, then lock the invoice row before locking the
            // refund transaction. This serializes all refund journal postings per invoice.
            $lookup = $db->prepare("SELECT invoice_id FROM financial_transactions WHERE id = ? LIMIT 1");
            $lookup->execute([$transactionId]);
            $invoiceId = (int)$lookup->fetchColumn();
            if ($invoiceId <= 0) {
                throw new RuntimeException('تراکنش عودت پیدا نشد.');
            }

            $invoiceLock = $db->prepare("SELECT id FROM invoices WHERE id = ? FOR UPDATE");
            $invoiceLock->execute([$invoiceId]);
            if (!$invoiceLock->fetchColumn()) {
                throw new RuntimeException('فاکتور مرتبط با عودت پیدا نشد.');
            }

            $transactionStmt = $db->prepare("
                SELECT ft.*, i.invoice_number, i.order_id
                FROM financial_transactions ft
                JOIN invoices i ON i.id = ft.invoice_id
                WHERE ft.id = ?
                FOR UPDATE
            ");
            $transactionStmt->execute([$transactionId]);
            $t = $transactionStmt->fetch(PDO::FETCH_ASSOC);
            if (
                !$t
                || (int)$t['invoice_id'] !== $invoiceId
                || $t['type'] !== 'refund'
                || $t['status'] !== 'completed'
            ) {
                throw new RuntimeException('فقط عودت واقعی تکمیل‌شده قابل سندگذاری است.');
            }

            $amount = (int)$t['amount'];
            if ($amount <= 0) {
                throw new RuntimeException('مبلغ عودت نامعتبر است.');
            }

            $source = 'refund:' . $transactionId;
            $existingId = self::existing($db, 'refund_payment', $source);
            if ($existingId > 0) {
                if ($ownsTransaction) {
                    $db->commit();
                } else {
                    $db->exec('RELEASE SAVEPOINT ' . $savepoint);
                }
                return $existingId;
            }

            $accrual = $db->prepare("
                SELECT COUNT(*)
                FROM accounting_journals j
                JOIN accounting_journal_lines l ON l.journal_id = j.id
                JOIN accounting_accounts a ON a.id = l.account_id
                WHERE j.status = 'posted'
                  AND j.source_type = 'refund_payable'
                  AND l.invoice_id = ?
                  AND a.account_code = '2200'
                  AND l.credit > 0
            ");
            $accrual->execute([$invoiceId]);
            if ((int)$accrual->fetchColumn() === 0) {
                throw new RuntimeException(
                    'برای این فاکتور هنوز بدهی استرداد در حساب ۲۲۰۰ شناسایی نشده است؛ ابتدا سند تعهد استرداد را ثبت کنید.'
                );
            }

            // Net posted balance in account 2200 for this invoice:
            // credits create the refund liability; debits consume it.
            $liability = $db->prepare("
                SELECT COALESCE(SUM(l.credit), 0) - COALESCE(SUM(l.debit), 0)
                FROM accounting_journals j
                JOIN accounting_journal_lines l ON l.journal_id = j.id
                JOIN accounting_accounts a ON a.id = l.account_id
                WHERE j.status = 'posted'
                  AND l.invoice_id = ?
                  AND a.account_code = '2200'
            ");
            $liability->execute([$invoiceId]);
            $outstandingLiability = max(0, (int)$liability->fetchColumn());
            if ($amount > $outstandingLiability) {
                throw new RuntimeException(
                    'مبلغ عودت از مانده تعهد ثبت‌شده در حساب ۲۲۰۰ بیشتر است. مانده قابل تسویه: '
                    . number_format($outstandingLiability)
                );
            }

            $lines = [
                [
                    'account_id' => self::accountId($db, '2200'),
                    'debit' => $amount,
                    'credit' => 0,
                    'invoice_id' => $invoiceId,
                    'order_id' => (int)$t['order_id'],
                    'customer_id' => (int)$t['user_id'],
                    'description' => 'تسویه بدهی استرداد ' . $t['invoice_number'],
                ],
                [
                    'account_id' => self::accountId($db, $t['method'] === 'cash' ? '1000' : ($t['method'] === 'online' ? '1020' : '1010')),
                    'debit' => 0,
                    'credit' => $amount,
                    'invoice_id' => $invoiceId,
                    'order_id' => (int)$t['order_id'],
                    'customer_id' => (int)$t['user_id'],
                    'description' => 'پرداخت واقعی استرداد',
                ],
            ];

            $journalId = self::post(
                $db,
                'refund_payment',
                $source,
                substr((string)($t['completed_at'] ?? $t['created_at']), 0, 10),
                'ثبت عودت تکمیل‌شده ' . $t['invoice_number'],
                $lines,
                $adminId
            );

            if ($ownsTransaction) {
                $db->commit();
            } else {
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            return $journalId;
        } catch (Throwable $e) {
            if ($ownsTransaction) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } else {
                try {
                    $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                    $db->exec('RELEASE SAVEPOINT ' . $savepoint);
                } catch (Throwable $rollbackError) {
                    error_log('ACCOUNTING REFUND SAVEPOINT ROLLBACK FAILED: ' . $rollbackError->getMessage());
                }
            }
            throw $e;
        }
    }
}
