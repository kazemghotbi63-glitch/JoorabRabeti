-- Rabeti Phase 060 — read-only schema/data checks
-- No schema migration is required by this phase.
-- Select sock_b2b before running.

SELECT 'order_lifecycle_columns' AS check_name, COUNT(*) AS found_count
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND table_name = 'orders'
  AND column_name IN ('payment_status','fulfillment_status','shipping_status','cancelled_at','cancellation_reason')
UNION ALL
SELECT 'payment_submission_status_column', COUNT(*)
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND table_name = 'payment_submissions'
  AND column_name IN ('status','customer_note','updated_at')
UNION ALL
SELECT 'invoice_void_columns', COUNT(*)
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND table_name = 'invoices'
  AND column_name IN ('status','voided_at','void_reason')
UNION ALL
SELECT 'stock_movement_audit_columns', COUNT(*)
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND table_name = 'stock_movements'
  AND column_name IN ('movement_type','reference_type','order_id','order_item_id','created_by','ip');

-- After a test cancellation, inspect preserved payment submissions and audit history:
-- SELECT ps.id, ps.status, ps.customer_note, ps.updated_at
-- FROM payment_submissions ps JOIN invoices i ON i.id=ps.invoice_id
-- WHERE i.order_id = <TEST_ORDER_ID> ORDER BY ps.id DESC;
--
-- SELECT * FROM audit_logs
-- WHERE entity='order' AND entity_id=<TEST_ORDER_ID>
-- ORDER BY id DESC;
