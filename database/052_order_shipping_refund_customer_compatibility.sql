-- Rabeti migration 052
-- Target: the live sock_b2b schema supplied by the owner (51 tables).
-- MySQL 8.0 / MariaDB 10.5+; run ONCE after taking a full database backup.
-- This file is intentionally outside database/** per AGENTS.md.
-- No tables or historical business rows are deleted.

-- 1) Order lifecycle dimensions used by current services/admin screens.
ALTER TABLE `orders`
  ADD COLUMN `payment_status` varchar(32) NOT NULL DEFAULT 'unpaid' AFTER `status`,
  ADD COLUMN `fulfillment_status` varchar(32) NOT NULL DEFAULT 'pending' AFTER `payment_status`,
  ADD COLUMN `shipping_status` varchar(32) NOT NULL DEFAULT 'not_ready' AFTER `fulfillment_status`;

-- 2) Preserve carrier contact and pickup details without misusing tracking_code.
ALTER TABLE `order_shipments`
  ADD COLUMN `carrier_contact_name` varchar(100) DEFAULT NULL AFTER `carrier`,
  ADD COLUMN `carrier_contact_mobile` varchar(20) DEFAULT NULL AFTER `carrier_contact_name`,
  ADD COLUMN `pickup_store_name` varchar(150) DEFAULT NULL AFTER `carrier_contact_mobile`,
  ADD COLUMN `pickup_store_code` varchar(60) DEFAULT NULL AFTER `pickup_store_name`;

-- 3) Distinguish warehouse dispatch from customer delivery.
ALTER TABLE `order_items`
  ADD COLUMN `qty_shipped` int(10) unsigned NOT NULL DEFAULT 0 AFTER `qty_reserved`;

-- Backfill from existing shipment records. In the previous implementation qty_delivered
-- was sometimes set at dispatch time. Restore the distinction where the shipment row
-- proves dispatch occurred but delivery has not been confirmed.
UPDATE `order_items` oi
JOIN `orders` o ON o.id = oi.order_id
LEFT JOIN `order_shipments` s ON s.order_id = o.id
SET oi.qty_shipped = CASE
      WHEN s.shipped_at IS NOT NULL THEN GREATEST(oi.qty_shipped, oi.qty_reserved)
      ELSE oi.qty_shipped
    END,
    oi.qty_delivered = CASE
      WHEN s.delivered_at IS NOT NULL OR o.status = 'delivered'
        THEN GREATEST(oi.qty_delivered, oi.qty_shipped, oi.qty_reserved)
      WHEN s.shipped_at IS NOT NULL
        THEN 0
      ELSE oi.qty_delivered
    END;

-- 4) Refund item-level traceability and warehouse return lifecycle.
ALTER TABLE `refund_requests`
  ADD COLUMN `order_item_id` int(10) unsigned DEFAULT NULL AFTER `user_id`,
  ADD COLUMN `return_status` varchar(32) NOT NULL DEFAULT 'not_requested' AFTER `status`,
  ADD COLUMN `return_reason` varchar(500) DEFAULT NULL AFTER `return_status`,
  ADD COLUMN `return_qty` int(10) unsigned NOT NULL DEFAULT 0 AFTER `return_reason`,
  ADD COLUMN `return_received_at` datetime DEFAULT NULL AFTER `return_qty`,
  ADD KEY `idx_refund_order_item_return` (`order_item_id`, `return_status`),
  ADD CONSTRAINT `fk_refund_order_item` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE SET NULL;

-- 5) A company account may represent an individual shopkeeper or a legal entity.
-- Existing rows are preserved. Existing linked legal customers are backfilled as legal_entity.
ALTER TABLE `companies`
  ADD COLUMN `account_type` enum('individual_business','legal_entity','partnership','foreign_business')
    NOT NULL DEFAULT 'individual_business' AFTER `name`;

UPDATE `companies` c
JOIN `company_users` cu ON cu.company_id = c.id
JOIN `users` u ON u.id = cu.user_id
SET c.account_type = 'legal_entity'
WHERE u.customer_type = 'legal';

-- 6) Backfill new order state dimensions from the existing canonical order status.
UPDATE `orders`
SET payment_status = CASE
      WHEN status = 'void' THEN 'void'
      WHEN status IN ('paid') THEN 'paid'
      ELSE payment_status
    END,
    fulfillment_status = CASE
      WHEN status IN ('processing') THEN 'processing'
      WHEN status IN ('packed','shipped','shipped-pik','shipped-post','shipped-tipax','shipped-barbari') THEN 'packed'
      WHEN status = 'delivered' THEN 'completed'
      WHEN status IN ('cancelled','expired') THEN 'cancelled'
      ELSE fulfillment_status
    END,
    shipping_status = CASE
      WHEN status IN ('shipped','shipped-pik','shipped-post','shipped-tipax','shipped-barbari') THEN 'in_transit'
      WHEN status = 'delivered' THEN 'delivered'
      WHEN status IN ('cancelled','expired') THEN 'not_applicable'
      WHEN status = 'packed' THEN 'ready'
      ELSE shipping_status
    END;

-- Reconcile payment state from invoice state (the order status is operational, not financial).
UPDATE `orders` o
LEFT JOIN `invoices` i ON i.order_id = o.id
SET o.payment_status = CASE
  WHEN i.id IS NULL THEN o.payment_status
  WHEN i.status = 'void' THEN 'void'
  WHEN i.status = 'paid' AND i.reconciliation_type = 'creditor' THEN 'overpaid'
  WHEN i.status = 'paid' THEN 'paid'
  WHEN i.status = 'partial' THEN 'partially_paid'
  ELSE 'unpaid'
END;

-- Verification queries. Review the results before deploying the matching PHP files.
SELECT 'orders_missing_lifecycle_values' AS check_name, COUNT(*) AS issue_count
FROM `orders`
WHERE payment_status IS NULL OR fulfillment_status IS NULL OR shipping_status IS NULL
UNION ALL
SELECT 'refunds_with_orphan_order_item', COUNT(*)
FROM `refund_requests` r
LEFT JOIN `order_items` oi ON oi.id = r.order_item_id
WHERE r.order_item_id IS NOT NULL AND oi.id IS NULL;
