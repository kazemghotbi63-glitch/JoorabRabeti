-- Rabeti Phase 061 — read-only SQL diagnostics
-- Select the target sock_b2b database before running.
-- This script contains SELECT statements only; it performs no DDL/DML.

-- 1) Refund totals must not exceed verified receipts.
SELECT i.id invoice_id, i.invoice_number, i.order_id,
       COALESCE(v.gross_paid,0) gross_verified_paid,
       COALESCE(r.refunded,0) completed_refunds,
       COALESCE(r.refunded,0)-COALESCE(v.gross_paid,0) excess_refund
FROM invoices i
LEFT JOIN (
  SELECT invoice_id,SUM(verified_amount) gross_paid
  FROM payment_verifications
  WHERE status IN ('verified','adjusted')
  GROUP BY invoice_id
) v ON v.invoice_id=i.id
LEFT JOIN (
  SELECT invoice_id,SUM(amount) refunded
  FROM financial_transactions
  WHERE type IN ('refund','creditor_settlement') AND status='completed'
  GROUP BY invoice_id
) r ON r.invoice_id=i.id
WHERE COALESCE(r.refunded,0)>COALESCE(v.gross_paid,0);

-- 2) Cancelled/expired orders must not retain pending payment submissions.
SELECT o.id order_id,o.order_number,ps.id payment_submission_id,ps.status
FROM orders o
JOIN invoices i ON i.order_id=o.id
JOIN payment_submissions ps ON ps.invoice_id=i.id
WHERE o.status IN ('cancelled','expired') AND ps.status='pending';

-- 3) Closed orders must not retain open reserved quantities.
SELECT o.id order_id,o.order_number,oi.id order_item_id,oi.product_id,
       GREATEST(0,oi.qty_reserved-oi.qty_delivered-oi.qty_cancelled) open_reserved
FROM orders o
JOIN order_items oi ON oi.order_id=o.id
WHERE o.status IN ('cancelled','expired')
  AND GREATEST(0,oi.qty_reserved-oi.qty_delivered-oi.qty_cancelled)>0;

-- 4) Refund requests must not be overpaid or marked paid while still short.
SELECT id,request_number,refund_amount,paid_total,status
FROM refund_requests
WHERE paid_total>refund_amount OR (status='paid' AND paid_total<refund_amount);

-- 5) Return quantities must match the corresponding return stock movements.
-- Run only when return_status, return_qty and reference_type/reference_id exist.
SELECT rr.id refund_request_id,rr.return_qty,rr.return_status,
       COALESCE(sm.movement_qty,0) stock_movement_qty
FROM refund_requests rr
LEFT JOIN (
  SELECT reference_id,SUM(quantity) movement_qty
  FROM stock_movements
  WHERE reference_type='refund'
    AND movement_type IN ('return_sellable','return_unsellable')
  GROUP BY reference_id
) sm ON sm.reference_id=rr.id
WHERE rr.return_status IN ('received_sellable','received_unsellable')
  AND rr.return_qty<>COALESCE(sm.movement_qty,0);

-- 6) Confirmed refund payment instructions must link to their completed financial transaction.
-- Run only after Migration 056 has created refund_payment_instructions.
SELECT id,instruction_number,amount,status,financial_transaction_id
FROM refund_payment_instructions
WHERE (status='confirmed' AND financial_transaction_id IS NULL)
   OR (status='issued' AND financial_transaction_id IS NOT NULL);
