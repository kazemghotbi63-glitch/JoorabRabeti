
-- ============================================================
-- Rabeti Migration 064 — Double-entry accounting foundation
-- Additive and repeatable: creates accounting tables and base accounts.
-- Does NOT post historical transactions or modify existing finance data.
-- Currency unit follows existing project convention (integer تومان).
-- ============================================================

CREATE TABLE IF NOT EXISTS `accounting_accounts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_code` varchar(20) NOT NULL,
  `account_name` varchar(150) NOT NULL,
  `account_type` enum('asset','liability','equity','revenue','expense') NOT NULL,
  `normal_balance` enum('debit','credit') NOT NULL,
  `parent_id` int unsigned DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_accounting_accounts_code` (`account_code`),
  KEY `idx_accounting_accounts_parent` (`parent_id`),
  CONSTRAINT `fk_accounting_accounts_parent`
    FOREIGN KEY (`parent_id`) REFERENCES `accounting_accounts` (`id`)
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `accounting_journals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `journal_number` varchar(40) NOT NULL,
  `journal_date` date NOT NULL,
  `description` varchar(500) NOT NULL,
  `source_type` varchar(40) NOT NULL DEFAULT 'manual',
  `source_id` varchar(80) DEFAULT NULL,
  `status` enum('draft','posted','reversed') NOT NULL DEFAULT 'draft',
  `total_debit` bigint unsigned NOT NULL DEFAULT 0,
  `total_credit` bigint unsigned NOT NULL DEFAULT 0,
  `created_by` int unsigned NOT NULL,
  `posted_by` int unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `posted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_accounting_journal_number` (`journal_number`),
  UNIQUE KEY `uq_accounting_source` (`source_type`,`source_id`),
  KEY `idx_accounting_journal_date_status` (`journal_date`,`status`),
  KEY `idx_accounting_journal_created_by` (`created_by`),
  CONSTRAINT `fk_accounting_journal_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_accounting_journal_poster` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `accounting_journal_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `journal_id` bigint unsigned NOT NULL,
  `account_id` int unsigned NOT NULL,
  `line_no` smallint unsigned NOT NULL,
  `description` varchar(300) DEFAULT NULL,
  `debit` bigint unsigned NOT NULL DEFAULT 0,
  `credit` bigint unsigned NOT NULL DEFAULT 0,
  `invoice_id` int unsigned DEFAULT NULL,
  `order_id` int unsigned DEFAULT NULL,
  `customer_id` int unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_accounting_journal_line` (`journal_id`,`line_no`),
  KEY `idx_accounting_lines_account` (`account_id`,`journal_id`),
  KEY `idx_accounting_lines_invoice` (`invoice_id`),
  KEY `idx_accounting_lines_order` (`order_id`),
  CONSTRAINT `fk_accounting_lines_journal` FOREIGN KEY (`journal_id`) REFERENCES `accounting_journals` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_accounting_lines_account` FOREIGN KEY (`account_id`) REFERENCES `accounting_accounts` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_accounting_lines_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_accounting_lines_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_accounting_lines_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotent seed: preserve any account already configured by the business.
INSERT INTO accounting_accounts
(account_code,account_name,account_type,normal_balance,is_system)
VALUES
('1000','صندوق','asset','debit',1),
('1010','بانک','asset','debit',1),
('1020','وجوه در راه / درگاه پرداخت','asset','debit',1),
('1100','حساب‌های دریافتنی مشتریان','asset','debit',1),
('2000','حساب‌های پرداختنی','liability','credit',1),
('2100','مالیات و عوارض پرداختنی','liability','credit',1),
('2200','بستانکاری و وجوه قابل استرداد مشتریان','liability','credit',1),
('3000','سرمایه و حقوق مالکانه','equity','credit',1),
('4000','درآمد فروش کالا','revenue','credit',1),
('4100','تخفیفات و برگشت از فروش','revenue','debit',1),
('5000','بهای تمام‌شده کالای فروش‌رفته','expense','debit',1),
('5100','هزینه ارسال و بسته‌بندی','expense','debit',1),
('5200','کارمزد درگاه و بانکی','expense','debit',1),
('5300','سایر هزینه‌های عملیاتی','expense','debit',1)
ON DUPLICATE KEY UPDATE
 account_name=IF(is_system=1,VALUES(account_name),account_name),
 account_type=IF(is_system=1,VALUES(account_type),account_type),
 normal_balance=IF(is_system=1,VALUES(normal_balance),normal_balance);

-- Verification: table existence and row counts.
-- Replaced information_schema.tables with SHOW TABLES.

SHOW TABLES LIKE 'accounting_accounts';
SHOW TABLES LIKE 'accounting_journals';
SHOW TABLES LIKE 'accounting_journal_lines';

SELECT 'accounting_accounts' AS table_name,COUNT(*) AS rows_count
FROM accounting_accounts
UNION ALL
SELECT 'accounting_journals',COUNT(*)
FROM accounting_journals
UNION ALL
SELECT 'accounting_journal_lines',COUNT(*)
FROM accounting_journal_lines;
