-- Rabeti Phase 062 prerequisite check — SELECT only
SELECT 'refund_requests_required_fields' AS check_name, COUNT(*) AS found_count
FROM information_schema.columns
WHERE table_schema=DATABASE() AND table_name='refund_requests'
  AND column_name IN ('id','request_number','invoice_id','order_id','user_id','iban','account_holder','account_number','bank_name','refund_amount','paid_total','status','reviewed_by','reviewed_at','refunded_at','refund_reference')
UNION ALL
SELECT 'refund_payment_instructions_table',COUNT(*)
FROM information_schema.tables
WHERE table_schema=DATABASE() AND table_name='refund_payment_instructions'
UNION ALL
SELECT 'refund_payment_instructions_columns',COUNT(*)
FROM information_schema.columns
WHERE table_schema=DATABASE() AND table_name='refund_payment_instructions'
  AND column_name IN ('id','instruction_number','refund_request_id','invoice_id','user_id','amount','destination_bank_name','destination_account_holder','destination_iban','destination_account_number','destination_card_number','method','status','issued_by','issued_at','confirmed_by','confirmed_at','bank_document_no','bank_reference_no','financial_transaction_id','cancellation_reason')
UNION ALL
SELECT 'financial_transactions_required_fields',COUNT(*)
FROM information_schema.columns
WHERE table_schema=DATABASE() AND table_name='financial_transactions'
  AND column_name IN ('id','invoice_id','user_id','type','amount','method','document_no','reference_no','description','status','created_by','created_at','completed_at','refund_request_id')
UNION ALL
SELECT 'audit_logs_required_fields',COUNT(*)
FROM information_schema.columns
WHERE table_schema=DATABASE() AND table_name='audit_logs'
  AND column_name IN ('user_id','action','reason','context','entity','entity_id','ip');
