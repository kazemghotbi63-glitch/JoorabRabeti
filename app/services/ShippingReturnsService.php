<?php
declare(strict_types=1);

require_once __DIR__ . '/OrderLifecycleService.php';

/**
 * ShippingReturnsService
 *
 * مدیریت ارسال و مرجوعی:
 *  - shipOrder(int orderId, array {carrier, tracking_code, shipped_at})
 *  - deliverOrder(int orderId, datetime deliveredAt)
 *  - markPacked / shipToCourier / shipToPost / readyForPickup / confirmDelivery
 *  - markReturnRequested(int refundRequestId, string reason)
 *  - markReturnReceived(int refundRequestId, int qty, bool sellable)
 *
 * این کلاس stateless است؛ فقط منطق و کوئری‌ها در آن نگه‌داری می‌شوند.
 */

final class ShippingReturnsService
{
    /**
     * ثبت خروج محموله از انبار و شروع ارسال.
     *
     * @param PDO   $db
     * @param int   $orderId
     * @param array{
     *   carrier?:string,
     *   tracking_code?:string,
     *   shipped_at?:string
     * } $data
     * @param int|null $adminId
     * @return bool
     * @throws RuntimeException
     */
    public static function shipOrder(
        PDO $db,
        int $orderId,
        array $data = [],
        ?int $adminId = null
    ): bool {
        $carrier      = trim((string)($data['carrier'] ?? ''));
        $trackingCode = trim((string)($data['tracking_code'] ?? ''));
        $shippedAt    = !empty($data['shipped_at']) ? $data['shipped_at'] : date('Y-m-d H:i:s');

        $db->beginTransaction();
        try {
            // قفل ردیف سفارش و shipment
            $stmt = $db->prepare("
                SELECT o.id, o.status, o.payment_status, o.fulfillment_status, o.shipping_status,
                       o.user_id,
                       s.id AS shipment_id
                FROM orders o
                LEFT JOIN order_shipments s ON s.order_id = o.id
                WHERE o.id = ?
                FOR UPDATE
            ");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();

            if (!$order) {
                $db->rollBack();
                throw new RuntimeException("سفارش یافت نشد");
            }

            // اعتبارسنجی: سفارش باید packed (آماده ارسال) باشد
            $allowed = ['packed'];
            if (!in_array($order['status'], $allowed, true)
                && $order['shipping_status'] !== 'ready'
                && $order['shipping_status'] !== 'packing') {
                $db->rollBack();
                throw new RuntimeException(
                    "سفارش در وضعیت «{$order['status']}» است؛ برای ارسال باید «packed» باشد."
                );
            }

            if (empty($order['shipment_id'])) {
                throw new RuntimeException('اطلاعات محموله برای این سفارش ثبت نشده است؛ ابتدا اطلاعات ارسال را تکمیل کنید.');
            }

            // به‌روزرسانی order_shipments
            if ($order['shipment_id']) {
                $db->prepare("
                    UPDATE order_shipments
                    SET method = COALESCE(?, method), tracking_code = ?, carrier = ?,
                        carrier_contact_name = ?, carrier_contact_mobile = ?,
                        pickup_store_name = ?, pickup_store_code = ?, shipped_at = ?
                    WHERE id = ?
                ")->execute([
                    in_array(($data['method'] ?? null), ['peyk', 'post', 'tipax', 'barbari', 'in_person'], true) ? $data['method'] : null,
                    $trackingCode !== '' ? $trackingCode : null,
                    $carrier !== '' ? $carrier : null,
                    trim((string)($data['contact_name'] ?? '')) ?: null,
                    trim((string)($data['contact_mobile'] ?? '')) ?: null,
                    trim((string)($data['pickup_store_name'] ?? '')) ?: null,
                    trim((string)($data['pickup_store_code'] ?? '')) ?: null,
                    $shippedAt,
                    (int)$order['shipment_id'],
                ]);
            }

            // به‌روزرسانی orders
            $db->prepare("
                UPDATE orders
                SET shipping_status = CASE WHEN (SELECT method FROM order_shipments WHERE order_id = ? LIMIT 1) = 'in_person' THEN 'ready' ELSE 'in_transit' END,
                    status = CASE
                        WHEN status <> 'packed' THEN status
                        WHEN (SELECT method FROM order_shipments WHERE order_id = ? LIMIT 1) = 'peyk' THEN 'shipped-pik'
                        WHEN (SELECT method FROM order_shipments WHERE order_id = ? LIMIT 1) = 'post' THEN 'shipped-post'
                        WHEN (SELECT method FROM order_shipments WHERE order_id = ? LIMIT 1) = 'tipax' THEN 'shipped-tipax'
                        WHEN (SELECT method FROM order_shipments WHERE order_id = ? LIMIT 1) = 'barbari' THEN 'shipped-barbari'
                        ELSE 'shipped'
                    END,
                    shipping_method = (SELECT method FROM order_shipments WHERE order_id = ? LIMIT 1),
                    updated_at = NOW()
                WHERE id = ?
            ")->execute([$orderId, $orderId, $orderId, $orderId, $orderId, $orderId, $orderId]);

            // آزادسازی رزرو و خروج فیزیکی کالا
            $items = $db->prepare("
                SELECT oi.id, oi.product_id, oi.qty_reserved
                FROM order_items oi
                WHERE oi.order_id = ? AND oi.qty_reserved > 0
                FOR UPDATE
            ");
            $items->execute([$orderId]);
            foreach ($items as $it) {
                // کاهش reserved و qty_physical
                $db->prepare("
                    UPDATE inventory
                    SET reserved = reserved - ?,
                        qty_physical = qty_physical - ?
                    WHERE product_id = ? AND qty_physical >= ? AND reserved >= ?
                ")->execute([
                    (int)$it['qty_reserved'],
                    (int)$it['qty_reserved'],
                    (int)$it['product_id'],
                    (int)$it['qty_reserved'],
                    (int)$it['qty_reserved'],
                ]);
                if ((int)$db->query('SELECT ROW_COUNT()')->fetchColumn() !== 1) {
                    throw new RuntimeException('موجودی فیزیکی/رزرو برای خروج این قلم کافی نیست؛ ارسال ثبت نشد.');
                }

                // خروج از انبار با تحویل به مشتری متفاوت است؛ qty_delivered فقط هنگام تحویل افزایش می‌یابد.
                $db->prepare("
                    UPDATE order_items
                    SET qty_shipped = qty_shipped + ?
                    WHERE id = ?
                ")->execute([(int)$it['qty_reserved'], (int)$it['id']]);

                // ثبت در stock_movements
                $db->prepare("
                    INSERT INTO stock_movements
                    (product_id, movement_type, quantity, reference_type, reference_id,
                     order_id, order_item_id, reason, created_by, ip)
                    VALUES (?, 'ship', ?, 'order', ?, ?, ?, ?, ?, ?)
                ")->execute([
                    (int)$it['product_id'],
                    (int)$it['qty_reserved'],
                    $orderId,
                    $orderId,
                    (int)$it['id'],
                    'خروج برای ارسال سفارش',
                    $adminId,
                    $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                ]);
            }

            // audit log
            $db->prepare("
                INSERT INTO audit_logs
                (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'order.shipped', ?, ?, 'order', ?, ?)
            ")->execute([
                $adminId,
                'ثبت ارسال سفارش',
                json_encode([
                    'tracking_code' => $trackingCode,
                    'carrier' => $carrier,
                    'shipped_at' => $shippedAt,
                ], JSON_UNESCAPED_UNICODE),
                $orderId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * ثبت تحویل سفارش به مشتری.
     *
     * @param PDO $db
     * @param int $orderId
     * @param string|null $deliveredAt
     * @param int|null $adminId
     * @return bool
     */
    public static function deliverOrder(
        PDO $db,
        int $orderId,
        ?string $deliveredAt = null,
        ?int $adminId = null
    ): bool {
        $deliveredAt = $deliveredAt ?: date('Y-m-d H:i:s');

        $db->beginTransaction();
        try {
            $lock = $db->prepare("SELECT id, status, shipping_status FROM orders WHERE id = ? FOR UPDATE");
            $lock->execute([$orderId]);
            $order = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                throw new RuntimeException('سفارش یافت نشد.');
            }
            if ($order['status'] === 'delivered' && $order['shipping_status'] === 'delivered') {
                $db->rollBack();
                return true;
            }
            if (!in_array((string)$order['shipping_status'], ['in_transit', 'ready'], true)) {
                throw new RuntimeException('تحویل فقط برای سفارش در مسیر یا آماده تحویل مجاز است.');
            }
            $db->prepare("UPDATE order_items SET qty_delivered = LEAST(qty, qty_delivered + qty_shipped) WHERE order_id = ?")
                ->execute([$orderId]);
            $db->prepare("
                UPDATE orders
                SET shipping_status = 'delivered',
                    status = 'delivered',
                    fulfillment_status = 'completed',
                    updated_at = NOW()
                WHERE id = ?
            ")->execute([$orderId]);

            $db->prepare("
                UPDATE order_shipments
                SET delivered_at = ?
                WHERE order_id = ?
            ")->execute([$deliveredAt, $orderId]);

            $db->prepare("
                INSERT INTO audit_logs
                (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'order.delivered', ?, ?, 'order', ?, ?)
            ")->execute([
                $adminId,
                'تحویل به مشتری',
                json_encode(['delivered_at' => $deliveredAt], JSON_UNESCAPED_UNICODE),
                $orderId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** بسته‌بندی سفارش؛ فقط پس از تسویه کامل تأییدشده. */
    public static function markPacked(PDO $db, int $orderId, ?int $adminId = null): array
    {
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT id, status FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) throw new RuntimeException('سفارش یافت نشد.');
            if ($order['status'] === 'packed') {
                $db->rollBack();
                return ['event' => false, 'idempotent' => true];
            }
            if ($order['status'] !== 'processing') throw new RuntimeException('فقط سفارش در حال پردازش قابل بسته‌بندی است.');
            $invoiceStmt = $db->prepare("SELECT id, total FROM invoices WHERE order_id = ? LIMIT 1 FOR UPDATE");
            $invoiceStmt->execute([$orderId]);
            $invoice = $invoiceStmt->fetch(PDO::FETCH_ASSOC);
            if (!$invoice) throw new RuntimeException('فاکتور سفارش یافت نشد.');
            $paid = OrderLifecycleService::grossVerifiedPaid($db, (int)$invoice['id']) - OrderLifecycleService::refundedTotal($db, (int)$invoice['id']);
            if ($paid < (int)$invoice['total']) throw new RuntimeException('تا زمان تأیید کامل پرداخت، بسته‌بندی سفارش مجاز نیست.');
            $db->prepare("UPDATE orders SET status='packed', fulfillment_status='packed', shipping_status='ready', updated_at=NOW() WHERE id=?")->execute([$orderId]);
            $db->prepare("INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip) VALUES (?, 'order.packed', 'بسته‌بندی سفارش', ?, 'order', ?, ?)")
                ->execute([$adminId, json_encode(['status'=>'packed'], JSON_UNESCAPED_UNICODE), $orderId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
            $db->commit();
            return ['event' => true, 'idempotent' => false];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public static function shipToCourier(PDO $db, int $orderId, array $data = [], ?int $adminId = null): bool
    {
        return self::shipOrder($db, $orderId, ['method'=>'peyk', 'carrier'=>trim((string)($data['peyk_company'] ?? 'پیک')), 'tracking_code'=>'', 'contact_name'=>trim((string)($data['peyk_name'] ?? '')), 'contact_mobile'=>trim((string)($data['peyk_mobile'] ?? ''))], $adminId);
    }

    public static function shipToPost(PDO $db, int $orderId, array $data = [], ?int $adminId = null): bool
    {
        $tracking = trim((string)($data['tracking_code'] ?? ''));
        if ($tracking === '') throw new InvalidArgumentException('کد رهگیری ارسال الزامی است.');
        return self::shipOrder($db, $orderId, ['method'=>'post', 'carrier'=>trim((string)($data['courier_company'] ?? 'پست')), 'tracking_code'=>$tracking], $adminId);
    }

    public static function readyForPickup(PDO $db, int $orderId, array $data = [], ?int $adminId = null): bool
    {
        return self::shipOrder($db, $orderId, ['method'=>'in_person', 'carrier'=>'تحویل حضوری', 'tracking_code'=>'', 'pickup_store_name'=>trim((string)($data['store_name'] ?? '')), 'pickup_store_code'=>trim((string)($data['store_code'] ?? ''))], $adminId);
    }

    public static function confirmDelivery(PDO $db, int $orderId, ?string $deliveredAt = null, ?int $adminId = null): bool
    {
        return self::deliverOrder($db, $orderId, $deliveredAt, $adminId);
    }

    /**
     * ثبت شکست ارسال (مثلاً گم شدن یا برگشت با مشتری).
     *
     * @param PDO $db
     * @param int $orderId
     * @param string $reason
     * @param int|null $adminId
     * @return bool
     */
    public static function failShipment(
        PDO $db,
        int $orderId,
        string $reason,
        ?int $adminId = null
    ): bool {
        $db->beginTransaction();
        try {
            $db->prepare("
                UPDATE orders
                SET shipping_status = 'failed',
                    updated_at = NOW()
                WHERE id = ?
            ")->execute([$orderId]);

            $db->prepare("
                UPDATE order_shipments
                SET return_reason = ?
                WHERE order_id = ?
            ")->execute([$reason, $orderId]);

            $db->prepare("
                INSERT INTO audit_logs
                (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'order.shipping_failed', ?, ?, 'order', ?, ?)
            ")->execute([
                $adminId,
                'شکست در ارسال',
                json_encode(['reason' => $reason], JSON_UNESCAPED_UNICODE),
                $orderId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * ثبت درخواست بازگشت کالا (مرجوعی).
     *
     * @param PDO $db
     * @param int $refundRequestId
     * @param string $reason
     * @param int|null $adminId
     * @return bool
     */
    public static function markReturnRequested(
        PDO $db,
        int $refundRequestId,
        string $reason,
        ?int $adminId = null
    ): bool {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('دلیل مرجوعی الزامی است.');
        }
        $stmt = $db->prepare("
            UPDATE refund_requests
            SET return_status = 'requested',
                return_reason = ?
            WHERE id = ? AND type = 'return_after_ship'
        ");
        $stmt->execute([$reason, $refundRequestId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('درخواست مرجوعی معتبر پیدا نشد.');
        }

        $db->prepare("
            INSERT INTO audit_logs
            (user_id, action, reason, context, entity, entity_id, ip)
            VALUES (?, 'refund.return_requested', ?, ?, 'refund', ?, ?)
        ")->execute([
            $adminId,
            'درخواست بازگشت کالا',
            json_encode(['reason' => $reason], JSON_UNESCAPED_UNICODE),
            $refundRequestId,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ]);

        return true;
    }

    /**
     * ثبت دریافت کالای برگشتی در انبار — نسخهٔ اصلاح‌شده (رفع یافتهٔ ۶).
     *
     * اگر $sellable=true: به qty_physical اضافه می‌شود (قابل فروش مجدد)
     * اگر $sellable=false: به unsellable اضافه می‌شود (نقص/خسارت)
     *
     * اصلاحات نسبت به نسخهٔ قبل:
     *  - دریافت تکراری رد می‌شود (وضعیت‌های received_* دوباره‌پذیر نیستند).
     *  - سقف مقدار برگشتی نسبت به مقدار تحویل‌شدهٔ همان قلم کنترل می‌شود؛
     *    مبلغ اضافه «جزئی» ثبت می‌شود و فقط همان مقدار به موجودی می‌رود.
     *  - بروزرسانی refund_requests و inventory و stock_movements در
     *    یک تراکنش واحد؛ قفل ردیف درخواست + قلم + inventory گرفته می‌شود.
     *  - existing transaction با SAVEPOINT پشتیبانی می‌شود.
     *
     * @param PDO $db
     * @param int $refundRequestId
     * @param int $qty
     * @param bool $sellable
     * @param int|null $adminId
     * @return array{applied_qty:int, partial:bool, product_id:int|null}
     */
    public static function markReturnReceived(
        PDO $db,
        int $refundRequestId,
        int $qty,
        bool $sellable,
        ?int $adminId = null
    ): array {
        if ($refundRequestId <= 0 || $adminId === null || $adminId <= 0) {
            throw new InvalidArgumentException('شناسه درخواست یا مدیر نامعتبر است.');
        }
        if ($qty <= 0) {
            throw new InvalidArgumentException("مقدار بازگشتی باید بیشتر از صفر باشد");
        }

        $own = self::txBegin($db);
        try {
            // قفل درخواست
            $stmt = $db->prepare("
                SELECT id, order_id, invoice_id, order_item_id, return_status, return_qty, type
                FROM refund_requests
                WHERE id = ?
                FOR UPDATE
            ");
            $stmt->execute([$refundRequestId]);
            $refund = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$refund) {
                throw new RuntimeException("درخواست بازگشت یافت نشد");
            }
            if ($refund['type'] !== 'return_after_ship' || !in_array((string)$refund['return_status'], ['requested', 'in_transit'], true)) {
                throw new RuntimeException('این درخواست هنوز در چرخه مجاز دریافت کالای مرجوعی نیست.');
            }

            /* دریافت تکراری رد می‌شود — وضعیت‌های received_* پایانی‌اند */
            if (in_array((string)$refund['return_status'], ['received_sellable', 'received_unsellable'], true)) {
                throw new RuntimeException(
                    "کالای برگشتی این درخواست قبلاً دریافت شده است ("
                    . (int)$refund['return_qty'] . " عدد). ثبت مجدد مجاز نیست."
                );
            }

            $productId = null;
            $appliedQty = $qty;
            $partial = false;

            // Physical returns must be tied to a concrete delivered order item.
            if (empty($refund['order_item_id'])) {
                throw new RuntimeException('درخواست مرجوعی به قلم مشخص سفارش متصل نیست؛ دریافت انبار ممکن نیست.');
            }

            $stmt = $db->prepare("
                SELECT product_id, qty_delivered, qty_cancelled
                FROM order_items
                WHERE id = ? AND order_id = ?
                FOR UPDATE
            ");
            $stmt->execute([(int)$refund['order_item_id'], (int)$refund['order_id']]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$item || (int)$item['product_id'] <= 0) {
                throw new RuntimeException('قلم سفارش یا محصول مرتبط با مرجوعی پیدا نشد.');
            }

            $productId = (int)$item['product_id'];
            /* سقف: مقدار تحویل‌شده (منهای مرجوعی‌های قبلی روی این قلم) */
            $returnedStmt = $db->prepare("
                SELECT COALESCE(SUM(return_qty), 0)
                FROM refund_requests
                WHERE order_item_id = ?
                  AND return_status IN ('received_sellable', 'received_unsellable')
            ");
            $returnedStmt->execute([(int)$refund['order_item_id']]);
            $alreadyReturned = (int)$returnedStmt->fetchColumn();
            $cap = max(0, (int)$item['qty_delivered'] - $alreadyReturned);
            if ($appliedQty > $cap) {
                $partial = true;
                $appliedQty = $cap;
                if ($appliedQty <= 0) {
                    throw new RuntimeException(
                        'مقدار درخواستی بیش از مقدار تحویل‌شدهٔ این قلم است و مقدار باقی‌مانده صفر است.'
                    );
                }
            }

            // به‌روزرسانی refund_requests — با مقدار واقعاً اعمال‌شده
            $db->prepare("
                UPDATE refund_requests
                SET return_status = ?,
                    return_received_at = NOW(),
                    return_qty = ?
                WHERE id = ?
            ")->execute([
                $sellable ? 'received_sellable' : 'received_unsellable',
                $appliedQty,
                $refundRequestId,
            ]);

            // Update physical stock and its sellable/unsellable split atomically.
            $invStmt = $db->prepare("
                SELECT qty_physical, unsellable
                FROM inventory
                WHERE product_id = ?
                FOR UPDATE
            ");
            $invStmt->execute([$productId]);
            $row = $invStmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new RuntimeException('رکورد موجودی محصول مرجوعی پیدا نشد؛ دریافت کالا ثبت نشد.');
            }

            if ($sellable) {
                $db->prepare("UPDATE inventory SET qty_physical = qty_physical + ? WHERE product_id = ?")
                    ->execute([$appliedQty, $productId]);
            } else {
                // qty_physical is total on-hand stock; unsellable is a subset.
                $db->prepare("
                    UPDATE inventory
                    SET qty_physical = qty_physical + ?,
                        unsellable = unsellable + ?
                    WHERE product_id = ?
                ")->execute([$appliedQty, $appliedQty, $productId]);
            }

            // ثبت در stock_movements
            $db->prepare("
                INSERT INTO stock_movements
                (product_id, movement_type, quantity, reference_type, reference_id,
                 order_id, order_item_id, reason, created_by, ip)
                VALUES (?, ?, ?, 'refund', ?, NULL, ?, ?, ?, ?)
            ")->execute([
                $productId,
                $sellable ? 'return_sellable' : 'return_unsellable',
                $appliedQty,
                $refundRequestId,
                (int)$refund['order_item_id'],
                $sellable
                    ? 'دریافت مرجوعی قابل فروش'
                    : 'دریافت مرجوعی غیرقابل فروش (خسارت)',
                $adminId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            // audit
            $db->prepare("
                INSERT INTO audit_logs
                (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'refund.return_received', ?, ?, 'refund', ?, ?)
            ")->execute([
                $adminId,
                $sellable ? 'مرجوعی قابل فروش دریافت شد' : 'مرجوعی غیرقابل فروش دریافت شد',
                json_encode([
                    'qty'         => $appliedQty,
                    'requested'   => $qty,
                    'partial'     => $partial,
                    'sellable'    => $sellable,
                ], JSON_UNESCAPED_UNICODE),
                $refundRequestId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            self::txCommit($db, $own);

            return [
                'applied_qty' => $appliedQty,
                'partial'     => $partial,
                'product_id'  => $productId,
            ];
        } catch (Throwable $e) {
            self::txRollback($db, $own);
            throw $e;
        }
    }

    /* ═══ مدیریت تراکنش (با پشتیبانی SAVEPOINT) ═══ */

    private static function txBegin(PDO $db): bool
    {
        if ($db->inTransaction()) {
            $db->exec('SAVEPOINT shipping_returns_tx');
            return false;
        }
        $db->beginTransaction();
        return true;
    }

    private static function txCommit(PDO $db, bool $own): void
    {
        if ($own) {
            $db->commit();
        } else {
            $db->exec('RELEASE SAVEPOINT shipping_returns_tx');
        }
    }

    private static function txRollback(PDO $db, bool $own): void
    {
        if ($own) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        } elseif ($db->inTransaction()) {
            try {
                $db->exec('ROLLBACK TO SAVEPOINT shipping_returns_tx');
                $db->exec('RELEASE SAVEPOINT shipping_returns_tx');
            } catch (Throwable $e) {
                error_log('SHIPPING RETURNS SAVEPOINT ROLLBACK FAILED: ' . $e->getMessage());
            }
        }
    }

    /**
     * رد درخواست بازگشت (کالا مشکل از سمت مشتری).
     *
     * @param PDO $db
     * @param int $refundRequestId
     * @param string $reason
     * @param int|null $adminId
     * @return bool
     */
    public static function rejectReturn(
        PDO $db,
        int $refundRequestId,
        string $reason,
        ?int $adminId = null
    ): bool {
        if ($refundRequestId <= 0 || $adminId === null || $adminId <= 0 || mb_strlen(trim($reason)) < 3) {
            throw new InvalidArgumentException('شناسه درخواست، مدیر و دلیل رد معتبر الزامی است.');
        }

        $own = self::txBegin($db);
        try {
            $stmt = $db->prepare("
                SELECT id, type, return_status
                FROM refund_requests
                WHERE id = ?
                FOR UPDATE
            ");
            $stmt->execute([$refundRequestId]);
            $refund = $stmt->fetch(PDO::FETCH_ASSOC);
            if (
                !$refund
                || $refund['type'] !== 'return_after_ship'
                || !in_array((string)$refund['return_status'], ['requested', 'in_transit'], true)
            ) {
                throw new RuntimeException('فقط درخواست مرجوعی کالای در انتظار یا در مسیر قابل رد است.');
            }

            $update = $db->prepare("
                UPDATE refund_requests
                SET return_status = 'rejected',
                    return_reason = ?
                WHERE id = ?
                  AND type = 'return_after_ship'
                  AND return_status IN ('requested', 'in_transit')
            ");
            $update->execute([trim($reason), $refundRequestId]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('وضعیت درخواست مرجوعی تغییر کرده است؛ صفحه را تازه‌سازی کنید.');
            }

            $db->prepare("
                INSERT INTO audit_logs
                (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'refund.return_rejected', ?, ?, 'refund', ?, ?)
            ")->execute([
                $adminId,
                'رد درخواست بازگشت',
                json_encode(['reason' => trim($reason)], JSON_UNESCAPED_UNICODE),
                $refundRequestId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            self::txCommit($db, $own);
            return true;
        } catch (Throwable $e) {
            self::txRollback($db, $own);
            throw $e;
        }
    }
}
