-- Migration 065: controlled accounting event integration (additive)
CREATE TABLE IF NOT EXISTS accounting_event_map (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 event_code VARCHAR(50) NOT NULL UNIQUE,
 debit_account_code VARCHAR(20) NOT NULL,
 credit_account_code VARCHAR(20) NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS accounting_event_runs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 event_code VARCHAR(50) NOT NULL,
 source_table VARCHAR(60) NOT NULL,
 source_id BIGINT UNSIGNED NOT NULL,
 journal_id BIGINT UNSIGNED DEFAULT NULL,
 status ENUM('posted','skipped','failed') NOT NULL,
 note VARCHAR(500) DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_accounting_event_source(event_code,source_table,source_id),
 KEY idx_accounting_event_journal(journal_id),
 CONSTRAINT fk_accounting_event_journal FOREIGN KEY(journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
