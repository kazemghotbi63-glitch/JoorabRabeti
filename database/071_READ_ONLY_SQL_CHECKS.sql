-- Rabeti Phase 071 — read-only final security/data checks
-- Select the correct database first. These statements do not modify data.

-- 1) Active administrator accounts (review least privilege manually)
SELECT id,full_name,mobile,role,is_active,last_login_at
FROM users WHERE role='admin' ORDER BY id;

-- 2) Posted accounting journals that do not balance
SELECT id,journal_number,journal_date,total_debit,total_credit
FROM accounting_journals
WHERE status='posted' AND total_debit<>total_credit;

-- 3) Journal lines whose parent journal or account is missing
SELECT l.id,l.journal_id,l.account_id
FROM accounting_journal_lines l
LEFT JOIN accounting_journals j ON j.id=l.journal_id
LEFT JOIN accounting_accounts a ON a.id=l.account_id
WHERE j.id IS NULL OR a.id IS NULL;

-- 4) Repeated source keys (should be prevented by unique index)
SELECT source_type,source_id,COUNT(*) occurrences
FROM accounting_journals
WHERE source_id IS NOT NULL
GROUP BY source_type,source_id
HAVING COUNT(*)>1;

-- 5) Completed refunds without ledger entry
SELECT ft.id,ft.invoice_id,ft.amount,ft.completed_at
FROM financial_transactions ft
LEFT JOIN accounting_journals j
 ON j.source_type='refund_payment' AND j.source_id=CONCAT('refund:',ft.id)
WHERE ft.type='refund' AND ft.status='completed' AND j.id IS NULL;

-- 6) Confirmed refund instructions without linked transaction
SELECT id,instruction_number,refund_request_id,amount,status
FROM refund_payment_instructions
WHERE status='confirmed' AND financial_transaction_id IS NULL;

-- 7) Check existence of potentially sensitive files under document root manually.
-- Do not SELECT secrets or credentials from .env.
