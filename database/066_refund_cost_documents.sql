-- Migration 066: refund/cancellation/expense evidence
CREATE TABLE IF NOT EXISTS accounting_cost_documents (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 document_number VARCHAR(50) NOT NULL UNIQUE,
 document_date DATE NOT NULL,
 cost_type ENUM('shipping','gateway_fee','packaging','other') NOT NULL,
 amount BIGINT UNSIGNED NOT NULL,
 tax_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
 vendor_name VARCHAR(180) DEFAULT NULL,
 reference_no VARCHAR(100) DEFAULT NULL,
 description VARCHAR(500) NOT NULL,
 status ENUM('draft','approved','posted','cancelled') NOT NULL DEFAULT 'draft',
 journal_id BIGINT UNSIGNED DEFAULT NULL,
 created_by INT UNSIGNED NOT NULL,
 approved_by INT UNSIGNED DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 approved_at DATETIME DEFAULT NULL,
 UNIQUE KEY uq_cost_journal(journal_id),
 CONSTRAINT fk_cost_journal FOREIGN KEY(journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT,
 CONSTRAINT fk_cost_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT fk_cost_approver FOREIGN KEY(approved_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO accounting_accounts(account_code,account_name,account_type,normal_balance,is_system)
VALUES ('1200','مالیات خرید و اعتبار مالیاتی قابل بررسی','asset','debit',1)
ON DUPLICATE KEY UPDATE account_name=IF(is_system=1,VALUES(account_name),account_name);
