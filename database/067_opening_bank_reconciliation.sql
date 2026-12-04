-- Migration 067: opening balance batches and bank reconciliation
CREATE TABLE IF NOT EXISTS accounting_opening_batches (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 batch_number VARCHAR(40) NOT NULL UNIQUE,
 effective_date DATE NOT NULL,
 description VARCHAR(500) NOT NULL,
 status ENUM('draft','approved','posted','cancelled') NOT NULL DEFAULT 'draft',
 journal_id BIGINT UNSIGNED DEFAULT NULL,
 created_by INT UNSIGNED NOT NULL,
 approved_by INT UNSIGNED DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 approved_at DATETIME DEFAULT NULL,
 UNIQUE KEY uq_opening_journal(journal_id),
 CONSTRAINT fk_opening_journal FOREIGN KEY(journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT,
 CONSTRAINT fk_opening_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_opening_approver FOREIGN KEY(approved_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS accounting_opening_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 batch_id BIGINT UNSIGNED NOT NULL,
 account_id INT UNSIGNED NOT NULL,
 debit BIGINT UNSIGNED NOT NULL DEFAULT 0,
 credit BIGINT UNSIGNED NOT NULL DEFAULT 0,
 note VARCHAR(300) DEFAULT NULL,
 CONSTRAINT fk_opening_line_batch FOREIGN KEY(batch_id) REFERENCES accounting_opening_batches(id) ON DELETE RESTRICT,
 CONSTRAINT fk_opening_line_account FOREIGN KEY(account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CHECK ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS accounting_bank_reconciliations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 reconciliation_number VARCHAR(40) NOT NULL UNIQUE,
 account_id INT UNSIGNED NOT NULL,
 period_from DATE NOT NULL,
 period_to DATE NOT NULL,
 statement_closing_balance BIGINT NOT NULL,
 ledger_closing_balance BIGINT NOT NULL,
 difference_amount BIGINT NOT NULL,
 status ENUM('draft','matched','review_required','closed') NOT NULL DEFAULT 'draft',
 statement_reference VARCHAR(120) DEFAULT NULL,
 notes VARCHAR(1000) DEFAULT NULL,
 created_by INT UNSIGNED NOT NULL,
 closed_by INT UNSIGNED DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 closed_at DATETIME DEFAULT NULL,
 CONSTRAINT fk_bankrec_account FOREIGN KEY(account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT fk_bankrec_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_bankrec_closer FOREIGN KEY(closed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
