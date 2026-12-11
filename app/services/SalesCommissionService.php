<?php
declare(strict_types=1);

require_once __DIR__ . '/SalesCommissionCalculator.php';
require_once __DIR__ . '/OrderLifecycleService.php';

/**
 * Commission accrual/reversal and immutable order-time upline snapshots.
 * All mutating methods participate in the caller's transaction.
 */
final class SalesCommissionService
{
    public static function snapshotOrderChain(PDO $db, int $orderId, int $directMarketerId): void
    {
        if ($orderId < 1 || $directMarketerId < 1) return;

        $stmt = $db->prepare("SELECT user_id, parent_marketer_id, status FROM marketer_profiles WHERE user_id=? FOR UPDATE");
        $stmt->execute([$directMarketerId]);
        $direct = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$direct || $direct['status'] !== 'active') {
            throw new RuntimeException('بازاریاب معرف در زمان ثبت سفارش فعال نیست.');
        }

        $insert = $db->prepare("INSERT INTO order_sales_network_snapshots (order_id, marketer_id, level_no) VALUES (?,?,?)");
        $insert->execute([$orderId, $directMarketerId, 0]);

        $seen = [$directMarketerId => true];
        $parentId = (int)($direct['parent_marketer_id'] ?? 0);
        for ($level = 1; $level <= 10 && $parentId > 0; $level++) {
            if (isset($seen[$parentId])) {
                throw new RuntimeException('چرخه در ساختار زیرمجموعه بازاریابان شناسایی شد.');
            }
            $seen[$parentId] = true;
            $stmt->execute([$parentId]);
            $ancestor = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$ancestor) break;
            if ($ancestor['status'] === 'active') {
                $insert->execute([$orderId, $parentId, $level]);
            }
            $parentId = (int)($ancestor['parent_marketer_id'] ?? 0);
        }
    }

    /** Call while the order transaction is open. Idempotent by unique order/beneficiary/level. */
    public static function accrueIfReady(PDO $db, int $orderId): bool
    {
        $stmt = $db->prepare("SELECT o.id,o.status,o.sales_marketer_id,o.commission_plan_id,o.subtotal,o.discount_total,i.id AS invoice_id,i.total AS invoice_total FROM orders o LEFT JOIN invoices i ON i.order_id=o.id WHERE o.id=? LIMIT 1 FOR UPDATE");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order || $order['status'] !== 'delivered' || (int)$order['sales_marketer_id'] < 1 || (int)$order['commission_plan_id'] < 1 || (int)$order['invoice_id'] < 1) return false;

        $base = max(0, (int)$order['subtotal'] - (int)$order['discount_total']);
        if ($base < 1) return false;
        $paid = OrderLifecycleService::grossVerifiedPaid($db, (int)$order['invoice_id'])
            - OrderLifecycleService::refundedTotal($db, (int)$order['invoice_id']);
        if ($paid < (int)$order['invoice_total']) return false;

        $exists = $db->prepare("SELECT COUNT(*) FROM sales_commissions WHERE order_id=?");
        $exists->execute([$orderId]);
        if ((int)$exists->fetchColumn() > 0) return true;

        $planStmt = $db->prepare("SELECT id,direct_rate_bps,upline_cap_bps FROM commission_plans WHERE id=? LIMIT 1");
        $planStmt->execute([(int)$order['commission_plan_id']]);
        $plan = $planStmt->fetch(PDO::FETCH_ASSOC);
        if (!$plan || (int)$plan['direct_rate_bps'] !== 500 || (int)$plan['upline_cap_bps'] > 500) {
            throw new RuntimeException('نسخه طرح پورسانت سفارش معتبر نیست.');
        }

        $chainStmt = $db->prepare("SELECT marketer_id,level_no FROM order_sales_network_snapshots WHERE order_id=? ORDER BY level_no ASC");
        $chainStmt->execute([$orderId]);
        $chainRows = $chainStmt->fetchAll(PDO::FETCH_ASSOC);
        $directSnapshotValid = false;
        $uplineIds = [];
        foreach ($chainRows as $row) {
            $level = (int)$row['level_no'];
            if ($level === 0 && (int)$row['marketer_id'] === (int)$order['sales_marketer_id']) {
                $directSnapshotValid = true;
            } elseif ($level > 0 && $level <= 10) {
                $uplineIds[$level - 1] = (int)$row['marketer_id'];
            }
        }
        if (!$directSnapshotValid) {
            throw new RuntimeException('تصویر زمان ثبت از زنجیره بازاریابی سفارش ناقص است؛ پورسانت محاسبه نشد.');
        }
        $maxLevel = $uplineIds ? max(array_keys($uplineIds)) : -1;
        $orderedUplines = [];
        for ($i = 0; $i <= $maxLevel; $i++) $orderedUplines[$i] = (int)($uplineIds[$i] ?? 0);

        $ratesStmt = $db->prepare("SELECT level_no,rate_bps FROM commission_plan_levels WHERE plan_id=? AND is_active=1");
        $ratesStmt->execute([(int)$plan['id']]);
        $rates = [];
        foreach ($ratesStmt->fetchAll(PDO::FETCH_ASSOC) as $row) $rates[(int)$row['level_no']] = (int)$row['rate_bps'];

        $result = SalesCommissionCalculator::calculate($base, (int)$order['sales_marketer_id'], $orderedUplines, $rates);
        $insertCommission = $db->prepare("INSERT INTO sales_commissions (order_id,marketer_id,plan_id,level_no,eligible_base_amount,rate_bps,amount,status,eligible_at) VALUES (?,?,?,?,?,?,?,'eligible',NOW())");
        $insertWallet = $db->prepare("INSERT INTO marketer_wallet_entries (marketer_id,commission_id,entry_type,amount,idempotency_key,description) VALUES (?,?,'commission_credit',?,?,?)");
        foreach ($result['allocations'] as $allocation) {
            $insertCommission->execute([$orderId,$allocation['marketer_id'],(int)$plan['id'],$allocation['level_no'],$base,$allocation['rate_bps'],$allocation['amount']]);
            $commissionId = (int)$db->lastInsertId();
            $insertWallet->execute([
                $allocation['marketer_id'],
                $commissionId,
                $allocation['amount'],
                'commission:' . $commissionId . ':credit',
                'پورسانت سفارش تحویل‌شده ' . $orderId . '، سطح ' . $allocation['level_no'],
            ]);
        }
        return true;
    }

    /** Reverse commission proportionally to cumulative completed refunds; ledger entries are compensating and idempotent. */
    public static function reverseForRefund(PDO $db, int $invoiceId, int $refundTransactionId): void
    {
        $stmt = $db->prepare("SELECT o.id FROM orders o JOIN invoices i ON i.order_id=o.id WHERE i.id=? LIMIT 1 FOR UPDATE");
        $stmt->execute([$invoiceId]);
        $orderId = (int)$stmt->fetchColumn();
        if ($orderId < 1) return;

        $refundStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM financial_transactions WHERE invoice_id=? AND type IN ('refund','creditor_settlement') AND status='completed'");
        $refundStmt->execute([$invoiceId]);
        $cumulativeRefund = (int)$refundStmt->fetchColumn();
        if ($cumulativeRefund < 1) return;

        $commissions = $db->prepare("SELECT id,marketer_id,eligible_base_amount,rate_bps,amount,status FROM sales_commissions WHERE order_id=? AND status IN ('eligible','paid') FOR UPDATE");
        $commissions->execute([$orderId]);
        $walletReversals = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM marketer_wallet_entries WHERE commission_id=? AND entry_type='reversal_debit'");
        $insert = $db->prepare("INSERT INTO marketer_wallet_entries (marketer_id,commission_id,entry_type,amount,idempotency_key,description,created_by) VALUES (?,?,'reversal_debit',?,?,?,?)");
        $update = $db->prepare("UPDATE sales_commissions SET status='reversed', reversed_at=NOW() WHERE id=?");
        foreach ($commissions->fetchAll(PDO::FETCH_ASSOC) as $commission) {
            $base = (int)$commission['eligible_base_amount'];
            $original = (int)$commission['amount'];
            if ($base < 1 || $original < 1) continue;
            $refundedBase = min($base, $cumulativeRefund);
            $rateBps = (int)$commission['rate_bps'];
            $target = intdiv($refundedBase, 10000) * $rateBps
                + intdiv(($refundedBase % 10000) * $rateBps, 10000);
            $walletReversals->execute([(int)$commission['id']]);
            $already = (int)$walletReversals->fetchColumn();
            $delta = min($original - $already, max(0, $target - $already));
            if ($delta > 0) {
                $insert->execute([
                    (int)$commission['marketer_id'],
                    (int)$commission['id'],
                    $delta,
                    'commission:' . (int)$commission['id'] . ':refund:' . $refundTransactionId,
                    'برگشت متناسب پورسانت بابت عودت فاکتور ' . $invoiceId,
                    null,
                ]);
            }
            if ($target >= $original) $update->execute([(int)$commission['id']]);
        }
    }
}
