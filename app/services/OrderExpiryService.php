<?php

declare(strict_types=1);

/**
 * Expire/cancel unpaid orders without deleting financial or audit history.
 * Orders are retained as immutable business records; only their lifecycle
 * state and outstanding stock reservation are updated.
 */
final class OrderExpiryService
{
    public static function expireDue(PDO $db, int $limit = 100): int
    {
        $limit = max(1, min(500, $limit));
        $stmt = $db->query("
            SELECT o.id
            FROM orders o
            WHERE o.status = 'awaiting_payment'
              AND o.payment_expires_at IS NOT NULL
              AND o.payment_expires_at <= NOW()
              AND NOT EXISTS (
                  SELECT 1 FROM invoices i
                  WHERE i.order_id = o.id AND COALESCE(i.paid_total, 0) > 0
              )
              AND NOT EXISTS (
                  SELECT 1 FROM payment_submissions ps
                  JOIN invoices i ON i.id = ps.invoice_id
                  WHERE i.order_id = o.id AND ps.status IN ('pending', 'verified')
              )
            ORDER BY o.payment_expires_at ASC
            LIMIT {$limit}
        ");

        $count = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            try {
                self::closeUnpaidOrder($db, (int)$id, 0, 'expired');
                $count++;
            } catch (Throwable $e) {
                error_log('Rabeti order expiry failed for #' . (int)$id . ': ' . $e->getMessage());
            }
        }
        return $count;
    }

    /**
     * Backward-compatible method name. This no longer physically deletes data;
     * it closes the unpaid order and preserves invoices, payment evidence,
     * stock movements and audit history.
     */
    public static function purgeUnpaidOrder(PDO $db, int $orderId, int $userId): void
    {
        self::closeUnpaidOrder($db, $orderId, $userId, 'cancelled');
    }

    private static function closeUnpaidOrder(PDO $db, int $orderId, int $userId, string $targetStatus): void
    {
        if (!in_array($targetStatus, ['cancelled', 'expired'], true)) {
            throw new InvalidArgumentException('وضعیت نهایی سفارش نامعتبر است.');
        }

        $db->beginTransaction();
        try {
            $sql = "SELECT id, user_id, status FROM orders WHERE id = ?";
            $params = [$orderId];
            if ($userId > 0) {
                $sql .= " AND user_id = ?";
                $params[] = $userId;
            }
            $sql .= " FOR UPDATE";
            $lock = $db->prepare($sql);
            $lock->execute($params);
            $order = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                throw new RuntimeException('سفارش یافت نشد.');
            }
            if ($order['status'] === $targetStatus) {
                $db->rollBack();
                return;
            }
            if ($order['status'] !== 'awaiting_payment') {
                throw new RuntimeException('فقط سفارش در انتظار پرداخت قابل بستن است.');
            }

            // Re-check the financial state after locking the order. The initial
            // candidate query can become stale while a gateway callback is committing.
            $paidInvoiceCheck = $db->prepare("
                SELECT COUNT(*)
                FROM invoices
                WHERE order_id = ? AND COALESCE(paid_total, 0) > 0
            ");
            $paidInvoiceCheck->execute([$orderId]);
            if ((int)$paidInvoiceCheck->fetchColumn() > 0) {
                throw new RuntimeException('برای این سفارش مبلغی پرداخت شده است؛ انقضا مجاز نیست.');
            }

            $paymentCheck = $db->prepare("
                SELECT COUNT(*)
                FROM payment_submissions ps
                JOIN invoices i ON i.id = ps.invoice_id
                WHERE i.order_id = ? AND ps.status IN ('pending', 'verified')
            ");
            $paymentCheck->execute([$orderId]);
            if ((int)$paymentCheck->fetchColumn() > 0) {
                throw new RuntimeException('برای این سفارش مدرک پرداخت در انتظار بررسی یا تأییدشده وجود دارد.');
            }

            $items = $db->prepare("
                SELECT id, product_id,
                       GREATEST(0, qty_reserved - qty_delivered - qty_cancelled) AS qty_open
                FROM order_items
                WHERE order_id = ?
                ORDER BY id
                FOR UPDATE
            ");
            $items->execute([$orderId]);
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $qty = (int)$item['qty_open'];
                if ($qty <= 0) continue;
                $productId = (int)($item['product_id'] ?? 0);

                if ($productId > 0) {
                    $inv = $db->prepare("SELECT reserved FROM inventory WHERE product_id = ? FOR UPDATE");
                    $inv->execute([$productId]);
                    $inventory = $inv->fetch(PDO::FETCH_ASSOC);
                    if ($inventory) {
                        $release = min($qty, max(0, (int)$inventory['reserved']));
                        if ($release > 0) {
                            $db->prepare("UPDATE inventory SET reserved = reserved - ? WHERE product_id = ?")
                                ->execute([$release, $productId]);
                            $db->prepare("
                                INSERT INTO stock_movements
                                (product_id, movement_type, quantity, reference_type, reference_id,
                                 order_id, order_item_id, reason, created_by, ip)
                                VALUES (?, 'unreserve', ?, 'order_close', ?, ?, ?, ?, NULL, ?)
                            ")->execute([
                                $productId, $release, $orderId, $orderId, (int)$item['id'],
                                $targetStatus === 'expired' ? 'آزادسازی رزرو سفارش منقضی‌شده' : 'آزادسازی رزرو سفارش لغوشده',
                                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                            ]);
                        }
                    }
                }

                $db->prepare("UPDATE order_items SET qty_cancelled = qty_cancelled + ? WHERE id = ?")
                    ->execute([$qty, (int)$item['id']]);
            }

            // Keep the invoice and its evidence. An unpaid internal invoice is voided, not deleted.
            $db->prepare("
                UPDATE invoices
                SET status = 'void', voided_at = COALESCE(voided_at, NOW()),
                    void_reason = COALESCE(void_reason, ?)
                WHERE order_id = ? AND status = 'unpaid' AND COALESCE(paid_total, 0) = 0
            ")->execute([
                $targetStatus === 'expired' ? 'انقضای مهلت پرداخت' : 'لغو توسط مشتری پیش از پرداخت',
                $orderId,
            ]);

            $reason = $targetStatus === 'expired' ? 'مهلت پرداخت سفارش به پایان رسید' : 'لغو سفارش توسط مشتری پیش از پرداخت';
            $db->prepare("
                UPDATE orders
                SET status = ?, fulfillment_status = 'cancelled', shipping_status = 'not_applicable',
                    cancelled_at = NOW(), cancellation_reason = ?, updated_at = NOW()
                WHERE id = ?
            ")->execute([$targetStatus, $reason, $orderId]);

            $db->prepare("
                INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, ?, ?, ?, 'order', ?, ?)
            ")->execute([
                $userId > 0 ? $userId : null,
                $targetStatus === 'expired' ? 'order.expired' : 'order.cancelled_unpaid',
                $reason,
                json_encode(['order_id' => $orderId, 'status' => $targetStatus], JSON_UNESCAPED_UNICODE),
                $orderId,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
