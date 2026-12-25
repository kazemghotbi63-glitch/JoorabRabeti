-- Rabeti Migration 096: Finance admin controls.
-- Additive only. Does not rewrite historical invoices, payments or accounting journals.
-- Currency amounts follow the existing application convention: integer Toman.

CREATE TABLE IF NOT EXISTS accounting_periods (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  period_code VARCHAR(24) NOT NULL,
  period_name VARCHAR(100) NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  closed_at DATETIME DEFAULT NULL,
  closed_by INT UNSIGNED DEFAULT NULL,
  reopened_at DATETIME DEFAULT NULL,
  reopened_by INT UNSIGNED DEFAULT NULL,
  reopen_reason VARCHAR(500) DEFAULT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_accounting_period_code (period_code),
  KEY idx_accounting_period_dates (period_start,period_end,status),
  CONSTRAINT fk_accounting_period_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_accounting_period_closed_by FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_accounting_period_reopened_by FOREIGN KEY (reopened_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT chk_accounting_period_dates CHECK (period_end >= period_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_bank_accounts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bank_name VARCHAR(80) NOT NULL,
  account_title VARCHAR(150) NOT NULL,
  iban_ciphertext VARBINARY(512) DEFAULT NULL,
  iban_fingerprint CHAR(64) DEFAULT NULL,
  iban_last4 CHAR(4) DEFAULT NULL,
  account_number_ciphertext VARBINARY(512) DEFAULT NULL,
  account_number_last4 CHAR(4) DEFAULT NULL,
  card_last4 CHAR(4) DEFAULT NULL,
  accounting_account_id INT UNSIGNED NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  default_guard TINYINT GENERATED ALWAYS AS (
    CASE WHEN status='active' AND is_default=1 THEN 1 ELSE NULL END
  ) STORED,
  created_by INT UNSIGNED NOT NULL,
  updated_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_finance_bank_iban_fingerprint (iban_fingerprint),
  UNIQUE KEY uq_finance_bank_single_default (default_guard),
  KEY idx_finance_bank_status_default (status,is_default),
  KEY idx_finance_bank_accounting_account (accounting_account_id),
  CONSTRAINT fk_finance_bank_gl_account FOREIGN KEY (accounting_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_finance_bank_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_finance_bank_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_tax_profile (
  id TINYINT UNSIGNED NOT NULL,
  taxpayer_type ENUM('natural_person') NOT NULL DEFAULT 'natural_person',
  full_name VARCHAR(150) DEFAULT NULL,
  trade_name VARCHAR(150) DEFAULT NULL,
  national_id_ciphertext VARBINARY(512) DEFAULT NULL,
  national_id_last4 CHAR(4) DEFAULT NULL,
  economic_number VARCHAR(30) DEFAULT NULL,
  tax_memory_id VARCHAR(100) DEFAULT NULL,
  postal_code VARCHAR(10) DEFAULT NULL,
  province VARCHAR(80) DEFAULT NULL,
  city VARCHAR(80) DEFAULT NULL,
  address VARCHAR(500) DEFAULT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  email VARCHAR(190) DEFAULT NULL,
  verification_status ENUM('incomplete','pending_review','verified') NOT NULL DEFAULT 'incomplete',
  updated_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_finance_tax_profile_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO finance_tax_profile (id,taxpayer_type,verification_status)
VALUES (1,'natural_person','incomplete')
ON DUPLICATE KEY UPDATE id=VALUES(id);

CREATE TABLE IF NOT EXISTS finance_tax_rules (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rule_code VARCHAR(40) NOT NULL,
  rule_title VARCHAR(150) NOT NULL,
  tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0.000,
  is_exempt TINYINT(1) NOT NULL DEFAULT 0,
  valid_from DATE NOT NULL,
  valid_to DATE DEFAULT NULL,
  legal_reference VARCHAR(500) DEFAULT NULL,
  status ENUM('draft','approved','disabled') NOT NULL DEFAULT 'draft',
  created_by INT UNSIGNED NOT NULL,
  approved_by INT UNSIGNED DEFAULT NULL,
  approved_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_finance_tax_rule_code_date (rule_code,valid_from),
  KEY idx_finance_tax_rule_status_dates (status,valid_from,valid_to),
  CONSTRAINT fk_finance_tax_rule_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_finance_tax_rule_approved_by FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT chk_finance_tax_rate CHECK (tax_rate >= 0 AND tax_rate <= 100),
  CONSTRAINT chk_finance_tax_dates CHECK (valid_to IS NULL OR valid_to >= valid_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_payment_incidents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  incident_number VARCHAR(40) NOT NULL,
  incident_type ENUM('sadad_debit_not_confirmed','duplicate_payment','refund_not_received','amount_mismatch','manual_payment_dispute','other') NOT NULL,
  status ENUM('open','investigating','waiting_bank','resolved','closed') NOT NULL DEFAULT 'open',
  priority ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
  customer_id INT UNSIGNED DEFAULT NULL,
  order_id INT UNSIGNED DEFAULT NULL,
  invoice_id INT UNSIGNED DEFAULT NULL,
  customer_name VARCHAR(150) DEFAULT NULL,
  customer_phone VARCHAR(30) DEFAULT NULL,
  claimed_amount BIGINT UNSIGNED DEFAULT NULL,
  claimed_at DATETIME DEFAULT NULL,
  payment_method VARCHAR(40) DEFAULT NULL,
  bank_reference VARCHAR(120) DEFAULT NULL,
  sadad_order_id VARCHAR(80) DEFAULT NULL,
  description TEXT NOT NULL,
  resolution_note TEXT DEFAULT NULL,
  created_by INT UNSIGNED NOT NULL,
  assigned_to INT UNSIGNED DEFAULT NULL,
  resolved_by INT UNSIGNED DEFAULT NULL,
  resolved_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_finance_incident_number (incident_number),
  KEY idx_finance_incident_status_priority (status,priority,created_at),
  KEY idx_finance_incident_customer (customer_id,created_at),
  KEY idx_finance_incident_order (order_id),
  KEY idx_finance_incident_invoice (invoice_id),
  CONSTRAINT fk_finance_incident_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_finance_incident_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
  CONSTRAINT fk_finance_incident_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
  CONSTRAINT fk_finance_incident_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_finance_incident_assigned_to FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_finance_incident_resolved_by FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_payment_incident_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  incident_id BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(40) NOT NULL,
  old_status VARCHAR(30) DEFAULT NULL,
  new_status VARCHAR(30) DEFAULT NULL,
  note TEXT DEFAULT NULL,
  actor_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_finance_incident_events (incident_id,created_at),
  CONSTRAINT fk_finance_incident_event_incident FOREIGN KEY (incident_id) REFERENCES finance_payment_incidents(id) ON DELETE RESTRICT,
  CONSTRAINT fk_finance_incident_event_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_admin_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_id INT UNSIGNED NOT NULL,
  action_key VARCHAR(80) NOT NULL,
  entity_type VARCHAR(60) NOT NULL,
  entity_id VARCHAR(80) DEFAULT NULL,
  before_data JSON DEFAULT NULL,
  after_data JSON DEFAULT NULL,
  reason VARCHAR(500) DEFAULT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  user_agent VARCHAR(255) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_finance_admin_audit_entity (entity_type,entity_id,created_at),
  KEY idx_finance_admin_audit_actor (actor_id,created_at),
  CONSTRAINT fk_finance_admin_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
