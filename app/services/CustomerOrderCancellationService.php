<?php

declare(strict_types=1);

/**
 * Customer cancellation for an order that has not received verified money.
 *
 * Pending, unverified payment submissions are rejected with an audit note;
 * they are not physically deleted. Verified money or completed financial
 * activity blocks this path and must use the refund workflow.
 */
final class CustomerOrderCancellationService
{
    public static function cancelUnpaid(PDO $db, int $orderId, int $userId): array
    {
        if ($orderId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('سفارش یا مشتری معتبر نیست.');
        }

        $db->beginTransaction();
        try {
            $lock = $db->prepare("
                SELECT id, user_id, status, payment_status
                FROM orders WHERE id = ? AND user_id = ? FOR UPDATE
            ");
            $lock->execute([$orderId, $userId]);
            $order = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$order) throw new RuntimeException('سفارش پیدا نشد.');

            if ((string)$order['status'] === 'cancelled') {
                $db->commit();
                return ['cancelled'=>true,'idempotent'=>true,'released'=>0,'rejected_submissions'=>0];
            }
            if (!in_array((string)$order['status'], ['awaiting_payment','pending_review'], true)) {
                throw new RuntimeException('فقط سفارش در انتظار پرداخت یا بررسی اولیه از این مسیر قابل لغو است.');
            }

            $invLock = $db->prepare("SELECT id, paid_total, status FROM invoices WHERE order_id = ? AND user_id = ? FOR UPDATE");
            $invLock->execute([$orderId,$userId]);
            $invoices = $invLock->fetchAll(PDO::FETCH_ASSOC);
            $invoiceIds = array_map(static fn($r)=>(int)$r['id'],$invoices);

            foreach ($invoices as $invoice) {
                if ((int)$invoice['paid_total'] > 0) {
                    throw new RuntimeException('برای این سفارش وجهی در فاکتور ثبت شده است؛ لغو ساده مجاز نیست و باید از فرآیند استرداد استفاده شود.');
                }
            }

            $verified = $db->prepare("
                SELECT COUNT(*)
                FROM payment_verifications pv
                INNER JOIN invoices i ON i.id = pv.invoice_id
                WHERE i.order_id = ? AND pv.status IN ('verified','adjusted')
                  AND COALESCE(pv.verified_amount,0) > 0
            ");
            $verified->execute([$orderId]);
            if ((int)$verified->fetchColumn() > 0) {
                throw new RuntimeException('پرداخت تأییدشده برای این سفارش وجود دارد؛ از مسیر استرداد وجه استفاده کنید.');
            }

            $financial = $db->prepare("
                SELECT COUNT(*)
                FROM financial_transactions ft
                INNER JOIN invoices i ON i.id = ft.invoice_id
                WHERE i.order_id = ? AND ft.status = 'completed'
            ");
            $financial->execute([$orderId]);
            if ((int)$financial->fetchColumn() > 0) {
                throw new RuntimeException('برای این سفارش سابقه مالی قطعی وجود دارد؛ حذف یا لغو ساده مجاز نیست.');
            }

            // Reject only unverified pending submissions; preserve the evidence row.
            $pending = $db->prepare("
                UPDATE payment_submissions ps
                INNER JOIN invoices i ON i.id = ps.invoice_id
                SET ps.status = 'rejected',
                    ps.customer_note = CONCAT(LEFT(COALESCE(ps.customer_note,''), 350),
                        CASE WHEN COALESCE(ps.customer_note,'') = '' THEN '' ELSE ' | ' END,
                        'لغو سفارش توسط مشتری پیش از تأیید پرداخت'),
                    ps.updated_at = NOW()
                WHERE i.order_id = ? AND ps.user_id = ? AND ps.status = 'pending'
            ");
            $pending->execute([$orderId,$userId]);
            $rejectedCount = $pending->rowCount();

            $items = $db->prepare("
                SELECT id, product_id,
                       GREATEST(0, qty_reserved - qty_delivered - qty_cancelled) AS qty_open
                FROM order_items WHERE order_id = ? ORDER BY id FOR UPDATE
            ");
            $items->execute([$orderId]);
            $released = 0;
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $qty = (int)$item['qty_open'];
                if ($qty <= 0) continue;
                $productId = (int)$item['product_id'];
                $inv = $db->prepare("SELECT reserved FROM inventory WHERE product_id = ? FOR UPDATE");
                $inv->execute([$productId]);
                $stock = $inv->fetch(PDO::FETCH_ASSOC);
                $release = $stock ? min($qty,max(0,(int)$stock['reserved'])) : 0;
                if ($release > 0) {
                    $db->prepare("UPDATE inventory SET reserved = reserved - ? WHERE product_id = ?")
                        ->execute([$release,$productId]);
                    $db->prepare("
                        INSERT INTO stock_movements
                        (product_id,movement_type,quantity,reference_type,reference_id,order_id,order_item_id,reason,created_by,ip)
                        VALUES (?,'unreserve',?,'customer_cancel',?,?,?,?,?,?)
                    ")->execute([
                        $productId,$release,$orderId,$orderId,(int)$item['id'],
                        'آزادسازی رزرو پس از لغو سفارش پرداخت‌نشده توسط مشتری',
                        $userId,$_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
                    ]);
                    $released += $release;
                }
                $db->prepare("UPDATE order_items SET qty_cancelled = qty_cancelled + ? WHERE id = ?")
                    ->execute([$qty,(int)$item['id']]);
            }

            $db->prepare("
                UPDATE invoices
                SET status='void', voided_at=COALESCE(voided_at,NOW()),
                    void_reason=COALESCE(void_reason,'لغو سفارش توسط مشتری پیش از تأیید پرداخت')
                WHERE order_id=? AND COALESCE(paid_total,0)=0 AND status IN ('unpaid','draft')
            ")->execute([$orderId]);

            $db->prepare("
                UPDATE orders SET status='cancelled', payment_status='void',
                    fulfillment_status='cancelled', shipping_status='not_applicable',
                    cancelled_at=NOW(), cancellation_reason='لغو توسط مشتری از صفحه پرداخت؛ بدون پرداخت تأییدشده',
                    updated_at=NOW()
                WHERE id=? AND user_id=?
            ")->execute([$orderId,$userId]);

            $db->prepare("
                INSERT INTO audit_logs (user_id,action,reason,context,entity,entity_id,ip)
                VALUES (?,'order.cancelled_unpaid','لغو سفارش توسط مشتری پیش از تأیید پرداخت',?,'order',?,?)
            ")->execute([
                $userId,
                json_encode(['rejected_pending_submissions'=>$rejectedCount,'released_reserved_qty'=>$released],JSON_UNESCAPED_UNICODE),
                $orderId,$_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
            ]);

            $db->commit();
            return ['cancelled'=>true,'idempotent'=>false,'released'=>$released,'rejected_submissions'=>$rejectedCount];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
