-- Rabeti phases 068-070 — read-only diagnostics
-- Select sock_b2b first. All statements are SELECT only.

-- 1) Posted journals must balance
SELECT id,journal_number,total_debit,total_credit
FROM accounting_journals
WHERE status='posted' AND total_debit<>total_credit;

-- 2) Posted journal lines must have valid account and header
SELECT l.id,l.journal_id,l.account_id
FROM accounting_journal_lines l
LEFT JOIN accounting_journals j ON j.id=l.journal_id
LEFT JOIN accounting_accounts a ON a.id=l.account_id
WHERE j.id IS NULL OR a.id IS NULL;

-- 3) Invoices without accounting recognition
SELECT i.id,i.invoice_number,i.status,i.total,i.vat_amount
FROM invoices i
LEFT JOIN accounting_journals j
 ON j.source_type='invoice_issue' AND j.source_id=CAST(i.id AS CHAR)
WHERE i.status<>'void' AND j.id IS NULL;

-- 4) Verified receipts without journal entry
SELECT v.id verification_id,v.invoice_id,v.verified_amount,v.status,v.verified_at
FROM payment_verifications v
LEFT JOIN accounting_journals j
 ON j.source_type='payment_verification' AND j.source_id=CAST(v.id AS CHAR)
WHERE v.status IN ('verified','adjusted') AND j.id IS NULL;

-- 5) Completed refunds without ledger entry
SELECT ft.id transaction_id,ft.invoice_id,ft.amount,ft.completed_at
FROM financial_transactions ft
LEFT JOIN accounting_journals j
 ON j.source_type='refund_payment' AND j.source_id=CONCAT('refund:',ft.id)
WHERE ft.type='refund' AND ft.status='completed' AND j.id IS NULL;

-- 6) Confirmed refund instruction without linked financial transaction
SELECT id,instruction_number,refund_request_id,amount,status,financial_transaction_id
FROM refund_payment_instructions
WHERE status='confirmed' AND financial_transaction_id IS NULL;

-- 7) Approved cost documents not yet posted
SELECT id,document_number,cost_type,amount,tax_amount,status
FROM accounting_cost_documents
WHERE status='approved' AND journal_id IS NULL;

-- 8) Approved opening batches not yet posted
SELECT id,batch_number,effective_date,status
FROM accounting_opening_batches
WHERE status='approved' AND journal_id IS NULL;

-- 9) Bank reconciliation differences requiring review
SELECT id,reconciliation_number,account_id,period_from,period_to,
       statement_closing_balance,ledger_closing_balance,difference_amount,status
FROM accounting_bank_reconciliations
WHERE status='review_required' AND difference_amount<>0;

-- 10) Tax invoice data completeness (not a tax authority confirmation)
SELECT id,invoice_number,total,vat_rate,vat_amount,status,
       credit_note_number,credit_note_at,tax_system_tracking_id
FROM invoices
WHERE tax_system_tracking_id IS NULL OR tax_system_tracking_id=''
   OR (status='void' AND (credit_note_number IS NULL OR credit_note_number=''));

-- 11) Cumulative trial balance by account; only posted journals
SELECT a.account_code,a.account_name,a.account_type,
       COALESCE(SUM(l.debit),0) debit_total,
       COALESCE(SUM(l.credit),0) credit_total,
       COALESCE(SUM(l.debit-l.credit),0) net_debit
FROM accounting_accounts a
LEFT JOIN accounting_journal_lines l ON l.account_id=a.id
LEFT JOIN accounting_journals j ON j.id=l.journal_id AND j.status='posted'
GROUP BY a.id,a.account_code,a.account_name,a.account_type
ORDER BY a.account_code;
