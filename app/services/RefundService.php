<?php

declare(strict_types=1);

require_once __DIR__ . '/OrderLifecycleService.php';

/**
 * RefundService — تنها مسیر مجاز ثبت عودت وجه
 *
 * ═══════════════════════════════════════════════════════════════════
 * رفع یافته‌های ۴ و ۵ گزارش بازبینی:
 *
 * ۴) «دو محاسبهٔ بستانکاری با هم اختلاف دارند»: صفحهٔ بستانکاران فقط
 *    type='refund' یا creditor_settlement با description LIKE 'refund:%'
 *    را کم می‌کرد، درحالی‌که مرکز مالی همهٔ creditor_settlementها را کم
 *    می‌کرد → امکان بیش‌عودت. اکنون فقط یک تابع refundedTotal() وجود
 *    دارد که «همهٔ تراکنش‌های عودتی تکمیل‌شده» را کم می‌کند و هر دو
 *    صفحه از همان می‌خوانند. هیچ تفسیری از متن description انجام
 *    نمی‌شود (نوع تراکنش معیار است).
 *
 * ۵) «درخواست عودت با پرداخت جزئی paid می‌شود»: اکنون refund_requests
 *    وضعیت‌های pending/approved/partially_paid/paid/rejected را دارد
 *    (migration مرجع) و remaining_amount نگه‌داری می‌شود. هر تراکنش
 *    عودت به درخواستِ مشخص وصل است (refund_request_id) و درخواست
 *    فقط وقتی «paid» می‌شود که ماندهٔ آن صفر شود.
 * ═══════════════════════════════════════════════════════════════════
 */

final class RefundService
{
    /** روش‌های مجاز عودت — با ENUM مرجع (migration 100) سازگار. */
    public const ALLOWED_METHODS = ['sheba', 'card_to_card', 'cash', 'online'];

    /**
     * ماندهٔ قابل عودت یک فاکتور — محاسبهٔ واحد در کل سیستم.
     *
     * creditor = grossPaid(verified+adjusted) − refunded(completed) − total
     * (برای فاکتور لغو‌شده، total در تراکنش void عملاً از دفتر خارج
     * می‌شود و کل دریافتی قابل عودت است.)
     */
    public static function remainingRefundable(PDO $db, int $invoiceId): array
    {
        $stmt = $db->prepare("SELECT * FROM invoices WHERE id = ? LIMIT 1");
        $stmt->execute([$invoiceId]);
        $inv = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            return ['ok' => false, 'msg' => 'فاکتور پیدا نشد.'];
        }

        $grossPaid = OrderLifecycleService::grossVerifiedPaid($db, $invoiceId);
        $refunded  = OrderLifecycleService::refundedTotal($db, $invoiceId);

        /* تعهد عودتِ pending (credit note) هنوز «پول در دست راستِ شرکت»
         * محسوب می‌شود و تسویه‌اش یک‌بار مجاز است — از مانده کم نمی‌شود.
         * جلوگیری از بیش‌عودت را سقف grossPaid + سقف completed فراهم می‌کند. */

        /* برای فاکتور باطل، کل دریافتیِ باقی‌مانده قابل عودت است */
        $effectiveTotal = ((string)$inv['status'] === 'void') ? 0 : (int)$inv['total'];

        $creditor  = $grossPaid - $refunded - $effectiveTotal;
        $remaining = max(0, $creditor);

        return [
            'ok'         => true,
            'invoice'    => $inv,
            'gross_paid' => $grossPaid,
            'refunded'   => $refunded,
            'total'      => (int)$inv['total'],
            'creditor'   => $creditor,
            'remaining'  => $remaining,
        ];
    }

    /** جمع تعهدهای عودت هنوز تسویه‌نشده (refund_payable با status=pending). */
    public static function pendingRefundPayable(PDO $db, int $invoiceId): int
    {
        // Fail closed: callers must roll back if pending refund liabilities cannot be read.
        $stmt = $db->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM financial_transactions
            WHERE invoice_id = ?
              AND type = 'refund_payable'
              AND status = 'pending'
        ");
        $stmt->execute([$invoiceId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * ثبت عودت — تنها مسیر رسمی (تراکنشی + قفل فاکتور + سقف مانده).
     *
     * @param PDO $db
     * @param int $invoiceId
     * @param int $amount        مبلغ عودت (ریال/تومان)
     * @param string $method     یکی از ALLOWED_METHODS
     * @param string $documentNo شماره سند یا پیگیری (الزامی)
     * @param string $referenceNo
     * @param int  $adminId
     * @param int|null $refundRequestId درخواست عودت مشتری (اگر وجود دارد)
     * @param string $note
     * @return array{txn:int, remaining:int, request_status:string|null}
     */
    public static function registerRefund(
        PDO $db,
        int $invoiceId,
        int $amount,
        string $method,
        string $documentNo,
        string $referenceNo,
        int $adminId,
        ?int $refundRequestId = null,
        string $note = ''
    ): array {
        if ($adminId <= 0) {
            throw new InvalidArgumentException('شناسه مدیر ثبت‌کننده نامعتبر است.');
        }
        if ($refundRequestId !== null && $refundRequestId <= 0) {
            throw new InvalidArgumentException('شناسه درخواست عودت نامعتبر است.');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('مبلغ عودت باید بیشتر از صفر باشد.');
        }
        if (!in_array($method, self::ALLOWED_METHODS, true)) {
            throw new InvalidArgumentException('روش عودت نامعتبر است.');
        }
        if (trim($documentNo) === '' && trim($referenceNo) === '') {
            throw new InvalidArgumentException('ثبت شماره سند یا شماره پیگیری برای عودت الزامی است.');
        }

        $db->beginTransaction();
        try {
            /* قفل فاکتور — جلوگیری از عودت هم‌زمان/دوباره */
            $stmt = $db->prepare("SELECT * FROM invoices WHERE id = ? FOR UPDATE");
            $stmt->execute([$invoiceId]);
            $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$invoice) {
                $db->rollBack();
                throw new RuntimeException('فاکتور پیدا نشد.');
            }

            $calc = self::remainingRefundable($db, $invoiceId);
            if (!$calc['ok']) {
                $db->rollBack();
                throw new RuntimeException($calc['msg'] ?? 'خطا در محاسبه بستانکاری.');
            }
            if ($calc['remaining'] <= 0) {
                $db->rollBack();
                throw new RuntimeException('این فاکتور بستانکاری قابل عودت ندارد.');
            }
            if ($amount > $calc['remaining']) {
                $db->rollBack();
                throw new RuntimeException(
                    'مبلغ عودت بیشتر از ماندهٔ بستانکاری است. مانده: '
                    . number_format($calc['remaining'])
                );
            }

            /* درخواست عودت — قفل و اتصال تراکنش به درخواست */
            $requestStatus = null;
            $requestRow = null;
            if ($refundRequestId !== null && $refundRequestId > 0) {
                $reqStmt = $db->prepare("
                    SELECT * FROM refund_requests WHERE id = ? FOR UPDATE
                ");
                $reqStmt->execute([$refundRequestId]);
                $requestRow = $reqStmt->fetch(PDO::FETCH_ASSOC);

                if (
                    !$requestRow
                    || (int)$requestRow['invoice_id'] !== $invoiceId
                    || (int)($requestRow['user_id'] ?? 0) !== (int)($invoice['user_id'] ?? 0)
                    || !in_array((string)($requestRow['status'] ?? ''), ['pending', 'approved', 'partially_paid'], true)
                    || (int)($requestRow['refund_amount'] ?? 0) <= 0
                    || (int)($requestRow['paid_total'] ?? 0) < 0
                    || (int)($requestRow['paid_total'] ?? 0) >= (int)($requestRow['refund_amount'] ?? 0)
                ) {
                    $db->rollBack();
                    throw new RuntimeException('درخواست عودت پیدا نشد، به این مشتری/فاکتور تعلق ندارد یا در وضعیت قابل پرداخت نیست.');
                }
            } elseif ($refundRequestId === null) {
                /* اگر شناسه داده نشد، درخواست pending فاکتور را پیدا و قفل کن */
                $reqStmt = $db->prepare("
                    SELECT * FROM refund_requests
                    WHERE invoice_id = ? AND status IN ('pending','approved','partially_paid')
                    ORDER BY id DESC LIMIT 1 FOR UPDATE
                ");
                $reqStmt->execute([$invoiceId]);
                $requestRow = $reqStmt->fetch(PDO::FETCH_ASSOC);
            }

            /* سند عودت — نوع یکنواخت 'refund' */
            $db->prepare("
                INSERT INTO financial_transactions
                (invoice_id, user_id, type, amount, method,
                 document_no, reference_no, description, status,
                 created_by, created_at, completed_at, refund_request_id)
                VALUES (?,?, 'refund', ?, ?, ?, ?, ?, 'completed', ?, NOW(), NOW(), ?)
            ")->execute([
                $invoiceId,
                (int)$invoice['user_id'],
                $amount,
                $method,
                $documentNo !== '' ? $documentNo : null,
                $referenceNo !== '' ? $referenceNo : null,
                'refund | invoice=' . $invoice['invoice_number']
                    . ' | request=' . ($requestRow['id'] ?? '-')
                    . ($note !== '' ? ' | ' . $note : ''),
                $adminId,
                $requestRow['id'] ?? null,
            ]);
            $txnId = (int)$db->lastInsertId();
            SalesCommissionService::reverseForRefund($db, $invoiceId, $txnId);

            /* اگر credit note (تعهد عودتِ pending) برای این فاکتور هست و
             * مجموع عودت‌های ثبت‌شده آن را پوشش می‌دهد → تعهد تسویه شود
             * تا دوباره قابل استفاده نشود (جلوگیری از بیش‌عودت موازی) */
            $pendingNotesTotal = self::pendingRefundPayable($db, $invoiceId);
            $refundedSoFar = OrderLifecycleService::refundedTotal($db, $invoiceId);
            if ($pendingNotesTotal > 0 && $refundedSoFar >= $pendingNotesTotal) {
                $db->prepare("
                    UPDATE financial_transactions
                    SET status = 'completed', completed_at = NOW(),
                        reference_no = COALESCE(reference_no, ?)
                    WHERE invoice_id = ? AND type = 'refund_payable' AND status = 'pending'
                ")->execute(['settled by txn#' . $txnId, $invoiceId]);
            }

            /* وضعیت درخواست — فقط با تسویهٔ کاملِ ماندهٔ همان درخواست paid می‌شود */
            if ($requestRow) {
                $reqAmount = (int)$requestRow['refund_amount'];
                $alreadyPaidForRequest = (int)($requestRow['paid_total'] ?? 0);
                if ($amount > max(0, $reqAmount - $alreadyPaidForRequest)) {
                    $db->rollBack();
                    throw new RuntimeException('مبلغ پرداختی از مانده درخواست استرداد بیشتر است.');
                }
                $reqPaid = $alreadyPaidForRequest + $amount;

                if ($reqPaid >= $reqAmount) {
                    $requestStatus = 'paid';
                    $db->prepare("
                        UPDATE refund_requests
                        SET status = 'paid', paid_total = ?, refunded_at = NOW(),
                            admin_note = CONCAT(COALESCE(admin_note,''), ?)
                        WHERE id = ?
                    ")->execute([
                        $reqPaid,
                        'سند عودت #' . $txnId . ' | تسویه کامل',
                        (int)$requestRow['id'],
                    ]);
                } else {
                    $requestStatus = 'partially_paid';
                    $db->prepare("
                        UPDATE refund_requests
                        SET status = 'partially_paid', paid_total = ?
                        WHERE id = ?
                    ")->execute([$reqPaid, (int)$requestRow['id']]);
                }
            }

            /* هم‌خوانی فاکتور از همان محاسبهٔ واحد */
            $newCalc = self::remainingRefundable($db, $invoiceId);
            $db->prepare("
                UPDATE invoices
                SET reconciliation_type = ?,
                    reconciliation_amount = ?,
                    paid_total = GREATEST(0, ?)
                WHERE id = ?
            ")->execute([
                $newCalc['remaining'] > 0 ? 'creditor' : 'settled',
                $newCalc['remaining'],
                $newCalc['gross_paid'] - $newCalc['refunded'],
                $invoiceId,
            ]);

            /* audit */
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'refund.registered', ?, ?, 'invoice', ?, ?)
            ")->execute([
                $adminId,
                'ثبت عودت ' . number_format($amount) . ' به روش ' . $method,
                json_encode([
                    'txn'        => $txnId,
                    'amount'     => $amount,
                    'method'     => $method,
                    'request'    => $requestRow['id'] ?? null,
                    'remaining'  => $newCalc['remaining'],
                ], JSON_UNESCAPED_UNICODE),
                $invoiceId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            $db->commit();

            return [
                'txn'             => $txnId,
                'remaining'       => $newCalc['remaining'],
                'request_status'  => $requestStatus,
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
