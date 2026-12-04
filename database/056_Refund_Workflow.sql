-- Rabeti Migration 056
-- Refund consent evidence + bank refund payment instructions
-- Compatible with MySQL 8.0+ / MariaDB 10.5+
-- No information_schema queries
-- Does not delete or overwrite existing rows

/* ============================================================
   PART A — Refund consent evidence
   ============================================================ */

ALTER TABLE `refund_requests`
  ADD COLUMN `declaration_version` varchar(20) DEFAULT NULL AFTER `reason`,
  ADD COLUMN `declaration_text` longtext DEFAULT NULL AFTER `declaration_version`,
  ADD COLUMN `consented_at` datetime DEFAULT NULL AFTER `declaration_text`,
  ADD COLUMN `consented_ip` varchar(45) DEFAULT NULL AFTER `consented_at`,
  ADD COLUMN `consented_user_agent` varchar(500) DEFAULT NULL AFTER `consented_ip`,
  ADD COLUMN `consent_method` varchar(32) DEFAULT NULL AFTER `consented_user_agent`,
  ADD COLUMN `source_payment_submission_id` int(10) unsigned DEFAULT NULL AFTER `consent_method`;

ALTER TABLE `refund_requests`
  ADD KEY `idx_rr_source_payment_submission` (`source_payment_submission_id`);

ALTER TABLE `refund_requests`
  ADD CONSTRAINT `fk_rr_source_payment_submission`
    FOREIGN KEY (`source_payment_submission_id`)
    REFERENCES `payment_submissions` (`id`)
    ON DELETE SET NULL;


/* ============================================================
   PART B — Bank refund payment instructions
   ============================================================ */

CREATE TABLE IF NOT EXISTS `refund_payment_instructions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `instruction_number` varchar(30) NOT NULL,
  `refund_request_id` int(10) unsigned NOT NULL,
  `invoice_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,

  `amount` bigint(20) unsigned NOT NULL,

  `destination_bank_name` varchar(60) DEFAULT NULL,
  `destination_account_holder` varchar(100) DEFAULT NULL,
  `destination_iban` varchar(30) DEFAULT NULL,
  `destination_account_number` varchar(30) DEFAULT NULL,
  `destination_card_number` varchar(30) DEFAULT NULL,

  `method` enum('sheba','card_to_card','cash','online')
    NOT NULL DEFAULT 'sheba',

  `status` enum('issued','confirmed','cancelled')
    NOT NULL DEFAULT 'issued',

  `issued_by` int(10) unsigned NOT NULL,
  `issued_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP(),

  `confirmed_by` int(10) unsigned DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,

  `bank_document_no` varchar(100) DEFAULT NULL,
  `bank_reference_no` varchar(100) DEFAULT NULL,

  `financial_transaction_id` int(10) unsigned DEFAULT NULL,

  `cancellation_reason` varchar(500) DEFAULT NULL,

  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP()
    ON UPDATE CURRENT_TIMESTAMP(),

  PRIMARY KEY (`id`),

  UNIQUE KEY `uq_rpi_instruction_number` (`instruction_number`),
  UNIQUE KEY `uq_rpi_financial_transaction` (`financial_transaction_id`),

  KEY `idx_rpi_request_status` (`refund_request_id`,`status`),
  KEY `idx_rpi_invoice_status` (`invoice_id`,`status`),
  KEY `idx_rpi_user_created` (`user_id`,`created_at`),
  KEY `idx_rpi_issued_by` (`issued_by`),
  KEY `idx_rpi_confirmed_by` (`confirmed_by`),

  CONSTRAINT `fk_rpi_refund_request`
    FOREIGN KEY (`refund_request_id`)
    REFERENCES `refund_requests` (`id`)
    ON DELETE RESTRICT,

  CONSTRAINT `fk_rpi_invoice`
    FOREIGN KEY (`invoice_id`)
    REFERENCES `invoices` (`id`)
    ON DELETE RESTRICT,

  CONSTRAINT `fk_rpi_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE RESTRICT,

  CONSTRAINT `fk_rpi_issued_by`
    FOREIGN KEY (`issued_by`)
    REFERENCES `users` (`id`)
    ON DELETE RESTRICT,

  CONSTRAINT `fk_rpi_confirmed_by`
    FOREIGN KEY (`confirmed_by`)
    REFERENCES `users` (`id`)
    ON DELETE RESTRICT,

  CONSTRAINT `fk_rpi_financial_transaction`
    FOREIGN KEY (`financial_transaction_id`)
    REFERENCES `financial_transactions` (`id`)
    ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


/* ============================================================
   PART C — Verification
   ============================================================ */

DESCRIBE `refund_requests`;

SHOW TABLES LIKE 'refund_payment_instructions';

DESCRIBE `refund_payment_instructions`;