<?php

declare(strict_types=1);

/**
 * OrderLifecycleService — تنها مسیر مجاز تغییر چرخهٔ سفارش (لغو/پیشرفت)
 *
 * ═══════════════════════════════════════════════════════════════════
 * رفع یافته‌های ۱ و ۲ گزارش بازبینی:
 *
 * ۱) دو مسیر موازی لغو سفارش با رفتار متفاوت بود (orders.php بدون
 *    تراکنش/قفل/idempotency؛ order-detail.php تراکنشی). اکنون هر دو
 *    صفحه فقط این سرویس را صدا می‌زنند. لغو کاملاً idempotent است:
 *    قفل `FOR UPDATE` روی سفارش، آزادسازی «فقط رزرو باقی‌ماندهٔ» هر
 *    قلم (qty_reserved - qty_delivered - qty_cancelled) و صفر کردن
 *    همان مقدار روی قلم، با الجاقفل شدن inventory. لغو تکراری عملاً
 *    هیچ اثری روی موجودی ندارد (qty_open = 0 → هیچ ردیفی).
 *
 * ۲) وضعیت ارسال دیگر وضعیت مالی را تعیین نمی‌کند؛ رسیدن به shipped/
 *    delivered هرگز payment_status را به paid تبدیل نمی‌کند. لغو سفارشِ
 *    دارای دریافتِ تأییدشده، خودکار سند تعهد عودت (credit note) با
 *    مبلغ دریافتیِ تأییدشده می‌سازد و فاکتور را به‌درستی reconcile
 *    می‌کند. لغو سفارش تحویل‌شده مجاز نیست (باید مسیر مرجوعی طی شود).
 * ═══════════════════════════════════════════════════════════════════
 *
 * این کلاس stateless است؛ PDO به‌عنوان ورودی گرفته می‌شود.
 */

require_once __DIR__ . '/SalesCommissionService.php';

final class OrderLifecycleService
{
    /** کمکی برای جلوگیری از وابستگی دایره‌ای با RefundService در pending refund. */
    private static function pendingRefundPayableSafe(PDO $db, int $invoiceId): int
    {
        // Fail closed: a database error must never make an outstanding refund
        // liability disappear from the order's payment/fulfillment guard.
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

    /** wrapper برای guard مالی — بدون نیاز به لود RefundService. */
    private static function guardRefundPayable(PDO $db, int $invoiceId): int
    {
        return self::pendingRefundPayableSafe($db, $invoiceId);
    }

    /** وضعیت‌هایی که لغو فیزیکی سفارش از آن‌ها مجاز است (پیش از تحویل). */
    private const CANCELLABLE_STATUSES = [
        'awaiting_payment',
        'pending_review',
        'processing',
        'packed',
    ];

    /** وضعیت‌های «پیشرفت» مجاز برای انبار/مالی (بدون شاخهٔ لغو). */
    private const ADVANCE_GRAPH = [
        'awaiting_payment' => ['pending_review', 'processing'],
        'pending_review'   => ['processing'],
        'processing'        => ['packed'],
        'packed'            => ['shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari', 'shipped'],
        'shipped-pik'       => ['delivered'],
        'shipped-post'      => ['delivered'],
        'shipped-tipax'     => ['delivered'],
        'shipped-barbari'   => ['delivered'],
        'shipped'           => ['delivered'],
    ];

    /**
     * لغو سفارش — تنها مسیر رسمی لغو (idempotent + تراکنشی + قفل).
     *
     * مراحل داخل یک تراکنش:
     *  ۱) قفل سفارش FOR UPDATE (جلوگیری از لغو/پیشرفت هم‌زمان).
     *  ۲) اگر قبلاً cancelled → خروج idempotent بدون هیچ تغییر.
     *  ۳) بررسی مجاز بودن لغو (تحویل‌شده لغو نمی‌شود؛ مرجوعی لازم است).
     *  ۴) آزادسازی فقط رزرو باقی‌ماندهٔ هر قلم (qty_open) — یک‌بار.
     *  ۵) بروزرسانی status / fulfilment / shipping / cancelled_at.
     *  ۶) اگر پولی تأییدشده وجود دارد → سند تعهد عودت (credit note)
     *     به‌صورت financial_transaction ثبت و فاکتور reconcile می‌شود.
     *
     * @param PDO   $db
     * @param int   $orderId
     * @param int   $adminId
     * @param string $reason      دلیل لغو (الزامی، از فرم/تلفن ثبت می‌شود)
     * @param bool  $phoneRequest آیا درخواست تلفنی مشتری است؟
     * @return array{status:string, paid_back:int, credit_note_txn:int|null, idempotent:bool}
     */
    public static function cancel(
        PDO $db,
        int $orderId,
        int $adminId,
        string $reason,
        bool $phoneRequest = false
    ): array {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('دلیل لغو سفارش الزامی است (نام مشتری / شماره تماس / شرح درخواست).');
        }

        $db->beginTransaction();
        try {
            /* ۱) قفل سفارش */
            $stmt = $db->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                $db->rollBack();
                throw new RuntimeException("سفارش {$orderId} یافت نشد.");
            }

            /* ۲) idempotency — لغوی دوباره بی‌اثر است */
            if ($order['status'] === 'cancelled') {
                $db->rollBack();
                return [
                    'status'       => 'cancelled',
                    'paid_back'    => 0,
                    'credit_note'  => null,
                    'idempotent'   => true,
                ];
            }

            /* ۳) لغو پس از خروج از انبار مجاز نیست — مسیر مرجوعی است */
            if (!in_array($order['status'], self::CANCELLABLE_STATUSES, true)) {
                $db->rollBack();
                throw new RuntimeException(
                    'لغو سفارش در وضعیت «' . $order['status'] . '» مجاز نیست. ' .
                        'سفارش ارسال‌شده یا تحویل‌شده فقط از مسیر مرجوعی کالا و سند بستانکاری قابل تسویه است.'
                );
            }

            $now = date('Y-m-d H:i:s');
            $fullReason = $reason . ($phoneRequest ? ' | منبع: درخواست تلفنی مشتری' : ' | منبع: پنل مدیریت');

            /* ۴) آزادسازی فقط رزرو باقی‌ماندهٔ اقلام — یک‌بار و idempotent */
            $items = $db->prepare("
                SELECT oi.id, oi.product_id, oi.qty_reserved, oi.qty_delivered, oi.qty_cancelled,
                       inv.reserved AS inv_reserved
                FROM order_items oi
                LEFT JOIN inventory inv ON inv.product_id = oi.product_id
                WHERE oi.order_id = ?
                ORDER BY oi.id ASC
                FOR UPDATE
            ");
            $items->execute([$orderId]);

            $releasedTotal = 0;
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $it) {
                /* فقط رزرو واقعاً باز — رزرو مصرف‌شده در تحویل یا قبلاً آزادشده دیده نمی‌شود */
                $qtyOpen = max(
                    0,
                    (int)$it['qty_reserved']
                        - (int)$it['qty_delivered']
                        - (int)$it['qty_cancelled']
                );
                if ($qtyOpen <= 0) {
                    continue;
                }

                /* الجاقفل inventory و آزادسازی سقف‌دار (هرگز زیر صفر نمی‌رود) */
                $invStmt = $db->prepare("SELECT reserved FROM inventory WHERE product_id = ? FOR UPDATE");
                $invStmt->execute([(int)$it['product_id']]);
                $invRow = $invStmt->fetch(PDO::FETCH_ASSOC);

                $releaseQty = $qtyOpen;
                if ($invRow) {
                    $releaseQty = min($qtyOpen, max(0, (int)$invRow['reserved']));
                    $db->prepare("UPDATE inventory SET reserved = reserved - ? WHERE product_id = ?")
                        ->execute([$releaseQty, (int)$it['product_id']]);
                }

                if ($releaseQty > 0) {
                    $db->prepare("
                        INSERT INTO stock_movements
                        (product_id, movement_type, quantity, reference_type, reference_id,
                         order_id, order_item_id, reason, created_by, ip)
                        VALUES (?, 'unreserve', ?, 'order_cancel', ?, ?, ?, ?, ?, ?)
                    ")->execute([
                        (int)$it['product_id'],
                        $releaseQty,
                        $orderId,
                        $orderId,
                        (int)$it['id'],
                        'آزادسازی رزرو پس از لغو سفارش: ' . mb_substr($reason, 0, 180),
                        $adminId,
                        $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                    ]);
                    $releasedTotal += $releaseQty;
                }

                /* قلم: رزرو صفر نمی‌شود؛ qty_cancelled نشان می‌دهد این مقدار از چرخه خارج شده است */
                $db->prepare("
                    UPDATE order_items
                    SET qty_cancelled = qty_cancelled + ?
                    WHERE id = ?
                ")->execute([$qtyOpen, (int)$it['id']]);
            }

            /* ۵) وضعیت‌های سفارش */
            $db->prepare("
                UPDATE orders
                SET status = 'cancelled',
                    payment_status = CASE
                        WHEN payment_status IN ('paid','overpaid','refunded_partially') THEN payment_status
                        ELSE 'void'
                    END,
                    fulfillment_status = 'cancelled',
                    shipping_status = 'not_applicable',
                    cancelled_at = ?,
                    cancellation_reason = ?,
                    updated_at = NOW()
                WHERE id = ?
            ")->execute([$now, $fullReason, $orderId]);

            /* ۶) تعهد عودت (credit note) برای پول دریافتیِ تأییدشده */
            $creditNoteTxn = null;
            $paidBack = 0;

            $invStmt = $db->prepare("SELECT * FROM invoices WHERE order_id = ? LIMIT 1 FOR UPDATE");
            $invStmt->execute([$orderId]);
            $invoice = $invStmt->fetch(PDO::FETCH_ASSOC);

            if ($invoice) {
                $paid = self::grossVerifiedPaid($db, (int)$invoice['id']);
                $alreadyRefunded = self::refundedTotal($db, (int)$invoice['id']);

                if ($paid > 0) {
                    $paidBack = max(0, $paid - $alreadyRefunded);
                }

                if ($paidBack > 0) {
                    /* فاکتور لغو‌شده با دریافت پول → بستانکار می‌شود */
                    $db->prepare("
                        UPDATE invoices
                        SET status = 'void',
                            reconciliation_type = 'creditor',
                            reconciliation_amount = ?
                        WHERE id = ?
                    ")->execute([$paidBack, (int)$invoice['id']]);

                    $orderNumber = (string)$order['order_number'];
                    $db->prepare("
                        INSERT INTO financial_transactions
                        (invoice_id, user_id, type, amount, method,
                         document_no, reference_no, description, status,
                         created_by, created_at, completed_at)
                        VALUES (?,?, 'refund_payable', ?, 'cash',
                                ?, NULL, ?, 'pending', ?, NOW(), NULL)
                    ")->execute([
                        (int)$invoice['id'],
                        (int)$invoice['user_id'],
                        $paidBack,
                        'credit_note:' . $orderNumber,
                        'credit_note | لغو سفارش ' . $orderNumber
                            . ' | دریافتی تأییدشده: ' . $paid
                            . ' | عودت‌شدهٔ قبلی: ' . $alreadyRefunded
                            . ' | منبع: ' . ($phoneRequest ? 'درخواست تلفنی' : 'پنل'),
                        $adminId,
                    ]);
                    $creditNoteTxn = (int)$db->lastInsertId();
                } else {
                    /* بدون پول → فقط فاکتور void */
                    $db->prepare("
                        UPDATE invoices
                        SET status = 'void',
                            reconciliation_type = 'settled',
                            reconciliation_amount = 0
                        WHERE id = ?
                    ")->execute([(int)$invoice['id']]);
                }
            }

            /* audit — با دلیل کامل و منبع */
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'order.cancelled', ?, ?, 'order', ?, ?)
            ")->execute([
                $adminId,
                $fullReason,
                json_encode([
                    'released_reserved' => $releasedTotal,
                    'paid_back'         => $paidBack,
                    'credit_note_txn'   => $creditNoteTxn,
                    'phone_request'      => $phoneRequest,
                ], JSON_UNESCAPED_UNICODE),
                $orderId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            $db->commit();

            return [
                'status'      => 'cancelled',
                'paid_back'   => $paidBack,
                'credit_note' => $creditNoteTxn,
                'idempotent'  => false,
                'released'    => $releasedTotal,
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Reconcile invoice totals from verified payment evidence and synchronize
     * the order's independent payment state. The caller may already own a
     * transaction (Sadad callback/cron/admin finance); in that case this
     * method participates in it instead of opening a nested transaction.
     *
     * @return array{paid:int,total:int,remaining:int,type:string,amount:int,status:string,order_id:int|null,order_transitioned_to_processing:bool}
     */
    public static function reconcileVerifiedPayment(
        PDO $db,
        int $invoiceId,
        ?int $actorUserId = null,
        string $source = 'payment'
    ): array {
        if ($invoiceId <= 0) {
            throw new InvalidArgumentException('شناسه فاکتور معتبر نیست.');
        }

        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        }

        try {
            // Use the same lock order as advance(): order first, then invoice.
            // This avoids an invoice/order lock inversion with warehouse transitions.
            $invoiceLookup = $db->prepare("
                SELECT id, order_id
                FROM invoices
                WHERE id = ?
                LIMIT 1
            ");
            $invoiceLookup->execute([$invoiceId]);
            $invoiceReference = $invoiceLookup->fetch(PDO::FETCH_ASSOC);
            if (!$invoiceReference) {
                throw new RuntimeException('فاکتور برای تطبیق مالی پیدا نشد.');
            }

            $orderId = $invoiceReference['order_id'] !== null
                ? (int)$invoiceReference['order_id']
                : null;
            $order = null;
            if ($orderId !== null && $orderId > 0) {
                $orderStmt = $db->prepare("
                    SELECT status, payment_status
                    FROM orders
                    WHERE id = ?
                    LIMIT 1
                    FOR UPDATE
                ");
                $orderStmt->execute([$orderId]);
                $order = $orderStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            $invoiceStmt = $db->prepare("
                SELECT id, order_id, total
                FROM invoices
                WHERE id = ?
                LIMIT 1
                FOR UPDATE
            ");
            $invoiceStmt->execute([$invoiceId]);
            $invoice = $invoiceStmt->fetch(PDO::FETCH_ASSOC);
            if (!$invoice) {
                throw new RuntimeException('فاکتور برای تطبیق مالی پیدا نشد.');
            }

            $grossPaid = self::grossVerifiedPaid($db, $invoiceId);
            $refunded = self::refundedTotal($db, $invoiceId);
            $netPaid = max(0, $grossPaid - $refunded);
            $total = max(0, (int)$invoice['total']);
            $remaining = $total - $netPaid;

            $invoiceStatus = ($total > 0 && $netPaid >= $total)
                ? 'paid'
                : ($netPaid > 0 ? 'partial' : 'unpaid');
            $reconciliationType = $remaining > 0
                ? 'debtor'
                : ($remaining < 0 ? 'creditor' : 'settled');
            $reconciliationAmount = abs($remaining);

            $db->prepare("
                UPDATE invoices
                SET paid_total = ?, status = ?, reconciliation_type = ?, reconciliation_amount = ?
                WHERE id = ?
            ")->execute([
                $netPaid,
                $invoiceStatus,
                $reconciliationType,
                $reconciliationAmount,
                $invoiceId,
            ]);

            $transitioned = false;

            if ($orderId !== null && $orderId > 0 && $order) {
                    $paymentStatus = match ($invoiceStatus) {
                        'paid' => ($reconciliationType === 'creditor' ? 'overpaid' : 'paid'),
                        'partial' => 'partially_paid',
                        default => ((string)$order['status'] === 'cancelled' ? 'void' : 'unpaid'),
                    };

                    $db->prepare("
                        UPDATE orders
                        SET payment_status = ?, updated_at = NOW()
                        WHERE id = ?
                    ")->execute([$paymentStatus, $orderId]);

                    $canReleaseToFulfilment = $invoiceStatus === 'paid'
                        && in_array((string)$order['status'], ['awaiting_payment', 'pending_review'], true)
                        && ($netPaid - self::guardRefundPayable($db, $invoiceId)) >= $total;

                    if ($canReleaseToFulfilment) {
                        $transition = self::advance(
                            $db,
                            $orderId,
                            'processing',
                            $actorUserId,
                            $source === 'sadad_callback' || $source === 'sadad_reconciliation'
                                ? 'تأیید خودکار پرداخت سداد'
                                : 'تأیید مالی فاکتور',
                            [
                                'source' => $source,
                                'invoice_id' => $invoiceId,
                            ]
                        );
                        $transitioned = empty($transition['idempotent']);
                    }
            }

            if ($ownsTransaction) {
                $db->commit();
            }

            return [
                'paid' => $netPaid,
                'total' => $total,
                'remaining' => $remaining,
                'type' => $reconciliationType,
                'amount' => $reconciliationAmount,
                'status' => $invoiceStatus,
                'order_id' => $orderId,
                'order_transitioned_to_processing' => $transitioned,
            ];
        } catch (Throwable $e) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * پیشرفت وضعیت سفارش (بدون لغو — لغو فقط از cancel()).
     *
     * نکته‌های رفع یافتهٔ ۲:
     *  - رسیدن به shipped/delivered هرگز payment_status را دست نمی‌زند.
     *  - رفتن به processing/packed فقط با پول (guard مالی) ممکن است.
     */
    public static function advance(
        PDO $db,
        int $orderId,
        string $to,
        ?int $adminId = null,
        string $auditReason = 'تغییر وضعیت',
        array $auditContext = []
    ): array {
        $to = trim($to);
        if ($to === '' || $to === 'cancelled') {
            throw new InvalidArgumentException('برای لغو از دکمهٔ «لغو سفارش» و ثبت دلیل استفاده کنید.');
        }

        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        }

        try {
            $stmt = $db->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                throw new RuntimeException("سفارش {$orderId} یافت نشد.");
            }

            $from = (string)$order['status'];

            /* idempotency */
            if ($from === $to) {
                if ($ownsTransaction) {
                    $db->commit();
                }
                return ['from' => $from, 'to' => $to, 'idempotent' => true];
            }

            $allowed = self::ADVANCE_GRAPH[$from] ?? null;
            if ($allowed === null || !in_array($to, $allowed, true)) {
                throw new RuntimeException(
                    "انتقال وضعیت سفارش از «{$from}» به «{$to}» مجاز نیست."
                );
            }

            /* هر انتقال به processing/packed فقط با پوشش کامل فاکتور مجاز است. */
            if (in_array($to, ['processing', 'packed'], true)) {
                $invStmt = $db->prepare("SELECT * FROM invoices WHERE order_id = ? LIMIT 1 FOR UPDATE");
                $invStmt->execute([$orderId]);
                $inv = $invStmt->fetch(PDO::FETCH_ASSOC);
                if ($inv && (int)$inv['total'] > 0) {
                    $paid = self::grossVerifiedPaid($db, (int)$inv['id'])
                        - self::refundedTotal($db, (int)$inv['id'])
                        - self::guardRefundPayable($db, (int)$inv['id']);
                    if ($paid < (int)$inv['total']) {
                        throw new RuntimeException(
                            'تأیید مالی هنوز کامل نشده است (دریافتی تأییدشده: '
                                . number_format($paid)
                                . ' از ' . number_format((int)$inv['total']) . ').'
                        );
                    }
                }
            }

            [$fulfillment, $shipping, $method] = self::deriveSubStatuses($to);

            $db->prepare("
                UPDATE orders
                SET status = ?,
                    fulfillment_status = ?,
                    shipping_status = ?,
                    shipping_method = COALESCE(?, shipping_method),
                    updated_at = NOW()
                WHERE id = ?
            ")->execute([$to, $fulfillment, $shipping, $method, $orderId]);

            /* ارسال واقعی نیازمند اپراتور انبار معتبر است. */
            if (self::isShippedState($to) && !self::isShippedState($from)) {
                if ($adminId === null || $adminId <= 0) {
                    throw new RuntimeException('برای ثبت ارسال واقعی، شناسه اپراتور انبار الزامی است.');
                }
                self::shipReservedStock($db, $orderId, $adminId);
            }

            if ($to === 'delivered') {
                SalesCommissionService::accrueIfReady($db, $orderId);
            }

            $context = array_merge(
                ['from' => $from, 'to' => $to],
                $auditContext
            );
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, ?, ?, ?, 'order', ?, ?)
            ")->execute([
                $adminId,
                'order.status.' . $to,
                $auditReason,
                json_encode($context, JSON_UNESCAPED_UNICODE),
                $orderId,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            if ($ownsTransaction) {
                $db->commit();
            }

            return ['from' => $from, 'to' => $to, 'idempotent' => false];
        } catch (Throwable $e) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /* ═════════════════════════ helpers ═════════════════════════ */

    private static function isShippedState(string $s): bool
    {
        return str_starts_with($s, 'shipped');
    }

    private static function deriveSubStatuses(string $to): array
    {
        $fulfillment = match ($to) {
            'processing'          => 'processing',
            'packed'              => 'packed',
            'delivered'           => 'completed',
            'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari', 'shipped'
            => 'packed',
            'pending_review'      => 'pending',
            default               => 'pending',
        };

        $shipping = match ($to) {
            'packed'              => 'ready',
            'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari', 'shipped'
            => 'in_transit',
            'delivered'           => 'delivered',
            default               => 'not_ready',
        };

        $method = match ($to) {
            'shipped-pik'     => 'peyk',
            'shipped-post'    => 'post',
            'shipped-tipax'   => 'tipax',
            'shipped-barbari' => 'barbari',
            default           => null,
        };

        return [$fulfillment, $shipping, $method];
    }

    /** خروج رزرو از انبار هنگام ارسال — فقط اقلام با رزرو باز. */
    private static function shipReservedStock(PDO $db, int $orderId, int $adminId): void
    {
        $items = $db->prepare("
            SELECT id, product_id, qty_reserved, qty_delivered, qty_cancelled
            FROM order_items
            WHERE order_id = ?
            ORDER BY id ASC
            FOR UPDATE
        ");
        $items->execute([$orderId]);

        foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $it) {
            $qtyOpen = max(
                0,
                (int)$it['qty_reserved'] - (int)$it['qty_delivered'] - (int)$it['qty_cancelled']
            );
            if ($qtyOpen <= 0) {
                continue;
            }

            $invStmt = $db->prepare("
                SELECT qty_physical, reserved, unsellable
                FROM inventory
                WHERE product_id = ?
                FOR UPDATE
            ");
            $invStmt->execute([(int)$it['product_id']]);
            $inv = $invStmt->fetch(PDO::FETCH_ASSOC);
            if (!$inv) {
                throw new RuntimeException(
                    'رکورد موجودی محصول ' . (int)$it['product_id'] . ' وجود ندارد؛ ارسال سفارش متوقف شد.'
                );
            }

            $physical = max(0, (int)$inv['qty_physical']);
            $reserved = max(0, (int)$inv['reserved']);
            $unsellable = max(0, (int)$inv['unsellable']);

            // Never mark an order as shipped when its full outstanding reservation
            // cannot be fulfilled. Partial stock deduction would create a false shipment.
            if ($physical < ($reserved + $unsellable)) {
                throw new RuntimeException(
                    'موجودی محصول ' . (int)$it['product_id']
                    . ' ناسازگار است: موجودی فیزیکی از مجموع رزروها و کالای غیرقابل‌فروش کمتر است.'
                );
            }
            if ($reserved < $qtyOpen) {
                throw new RuntimeException(
                    'رزرو موجودی محصول ' . (int)$it['product_id']
                    . ' کافی نیست؛ ارسال کامل سفارش ممکن نیست.'
                );
            }
            if (($physical - $unsellable) < $qtyOpen) {
                throw new RuntimeException(
                    'موجودی قابل‌ارسال محصول ' . (int)$it['product_id']
                    . ' برای کل مقدار سفارش کافی نیست.'
                );
            }

            $qty = $qtyOpen;

            if ($qty > 0) {
                $db->prepare("
                    UPDATE inventory
                    SET qty_physical = qty_physical - ?, reserved = reserved - ?
                    WHERE product_id = ?
                ")->execute([$qty, $qty, (int)$it['product_id']]);

                $db->prepare("
                    INSERT INTO stock_movements
                    (product_id, movement_type, quantity, reference_type, reference_id,
                     order_id, order_item_id, reason, created_by, ip)
                    VALUES (?, 'ship', ?, 'order_ship', ?, ?, ?, ?, ?, ?)
                ")->execute([
                    (int)$it['product_id'],
                    $qty,
                    $orderId,
                    $orderId,
                    (int)$it['id'],
                    'خروج کالا با ارسال سفارش',
                    $adminId,
                    $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                ]);

                $db->prepare("
                    UPDATE order_items SET qty_shipped = qty_shipped + ? WHERE id = ?
                ")->execute([$qty, (int)$it['id']]);
            }
        }
    }

    /** بررسی وجود جدول اختیاری درگاه، بدون ایجاد خطای SQL در نصب‌هایی که هنوز migration آن را اجرا نکرده‌اند. */
    private static function tableExists(PDO $db, string $tableName): bool
    {
        static $cache = [];
        if (array_key_exists($tableName, $cache)) {
            return $cache[$tableName];
        }

        try {
            $stmt = $db->prepare("
                SELECT COUNT(*)
                FROM information_schema.tables
                WHERE table_schema = DATABASE() AND table_name = ?
            ");
            $stmt->execute([$tableName]);
            $cache[$tableName] = (int)$stmt->fetchColumn() > 0;
        } catch (Throwable $e) {
            // Fail closed for optional gateway data; manual verification remains usable.
            $cache[$tableName] = false;
        }
        return $cache[$tableName];
    }

    /** مجموع دریافت‌های تأییدشدهٔ یک فاکتور (بدون عودت‌ها). */
    public static function grossVerifiedPaid(PDO $db, int $invoiceId): int
    {
        $stmt = $db->prepare("
            SELECT COALESCE(SUM(v.verified_amount), 0)
            FROM payment_verifications v
            INNER JOIN payment_submissions ps ON ps.id = v.payment_submission_id
            WHERE ps.invoice_id = ? AND v.invoice_id=ps.invoice_id AND ps.method<>'online' AND ps.status='verified' AND v.status IN ('verified','adjusted')
        ");
        $stmt->execute([$invoiceId]);
        $manualVerified = (int)$stmt->fetchColumn();

        // Some local/older installations have not applied migration 093 yet.
        // In that case only manual verified payments can be counted; online
        // Sadad payments become available after the gateway ledger is installed.
        if (!self::tableExists($db, 'sadad_gateway_transactions')) {
            return $manualVerified;
        }

        // Successful Sadad settlements are independently verified by the bank's Verify API.
        $gateway = $db->prepare("
            SELECT COALESCE(SUM(gt.amount_toman), 0)
            FROM sadad_gateway_transactions gt
            INNER JOIN payment_submissions ps ON ps.id = gt.payment_submission_id
            WHERE ps.invoice_id = ? AND ps.method='online' AND ps.status='verified' AND gt.status='verified' AND gt.verify_res_code IN (0,100) AND gt.verified_at IS NOT NULL AND COALESCE(gt.token,'')<>'' AND gt.verified_amount_rials>0 AND gt.verified_amount_rials=gt.amount_rials AND gt.amount_rials=gt.amount_toman*10 AND gt.amount_toman=ps.claimed_amount
        ");
        $gateway->execute([$invoiceId]);
        return $manualVerified + (int)$gateway->fetchColumn();
    }

    public static function refundedTotal(PDO $db, int $invoiceId): int
    {
        $stmt = $db->prepare("
        SELECT COALESCE(SUM(amount), 0)
        FROM financial_transactions
        WHERE invoice_id = ?
          AND type IN ('refund', 'creditor_settlement')
          AND status = 'completed'
    ");
        $stmt->execute([$invoiceId]);
        return (int)$stmt->fetchColumn();
    }
}
