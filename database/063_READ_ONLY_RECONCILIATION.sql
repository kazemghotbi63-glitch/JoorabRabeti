-- Rabeti Phase 063 — read-only accounting/tax reconciliation
-- Select sock_b2b first. SELECT only; no data or schema changes.

-- A) Invoice sales issued in selected period
SELECT COUNT(*) invoice_count,COALESCE(SUM(total),0) gross_sales,
       COALESCE(SUM(vat_amount),0) recorded_vat
FROM invoices
WHERE issued_at BETWEEN @from_datetime AND @to_datetime;

-- B) Orders cancelled/expired in selected period (invoice voiding evidence)
SELECT i.id,i.invoice_number,o.order_number,i.total,i.vat_amount,
       i.status invoice_status,o.status order_status,
       o.cancelled_at,i.voided_at,i.credit_note_number,i.credit_note_at,
       i.tax_system_tracking_id
FROM invoices i JOIN orders o ON o.id=i.order_id
WHERE o.status IN ('cancelled','expired')
  AND COALESCE(o.cancelled_at,i.voided_at) BETWEEN @from_datetime AND @to_datetime;

-- C) Verified receipts in their own event date
SELECT COUNT(*) receipt_count,COALESCE(SUM(verified_amount),0) verified_receipts
FROM payment_verifications
WHERE status IN ('verified','adjusted')
  AND verified_at BETWEEN @from_datetime AND @to_datetime;

-- D) Completed actual refunds (not issued payment instructions)
SELECT COUNT(*) refund_count,COALESCE(SUM(amount),0) completed_refunds
FROM financial_transactions
WHERE type='refund' AND status='completed'
  AND completed_at BETWEEN @from_datetime AND @to_datetime;

-- E) Cancelled/expired orders without a credit note number
SELECT i.id,i.invoice_number,o.order_number,i.total,i.vat_amount,
       o.cancelled_at,i.voided_at,i.credit_note_number,i.tax_system_tracking_id
FROM invoices i JOIN orders o ON o.id=i.order_id
WHERE o.status IN ('cancelled','expired')
  AND (i.credit_note_number IS NULL OR i.credit_note_number='');

-- F) Issued invoices without tax system tracking id
SELECT i.id,i.invoice_number,o.order_number,i.total,i.vat_amount,i.issued_at
FROM invoices i JOIN orders o ON o.id=i.order_id
WHERE i.tax_system_tracking_id IS NULL OR i.tax_system_tracking_id='';

-- G) Completed refund transactions with neither bank document nor bank reference
SELECT id,invoice_id,refund_request_id,amount,method,document_no,reference_no,completed_at
FROM financial_transactions
WHERE type='refund' AND status='completed'
  AND (document_no IS NULL OR document_no='')
  AND (reference_no IS NULL OR reference_no='');
