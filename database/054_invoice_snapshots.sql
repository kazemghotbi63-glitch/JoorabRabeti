-- Rabeti Migration 054: immutable invoice party and line snapshots
-- Requires Migration 053 (company_tax_profiles, company_business_locations).
-- Existing invoices are deliberately NOT backfilled from mutable current profiles.
-- MySQL 8.0+ / MariaDB 10.5+.

CREATE TABLE IF NOT EXISTS `invoice_party_snapshots` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` int unsigned NOT NULL,
  `party_role` enum('seller','buyer') NOT NULL,
  `taxpayer_type` enum('individual','legal','partnership','foreign','consumer') NOT NULL DEFAULT 'individual',
  `legal_name` varchar(190) DEFAULT NULL,
  `full_name` varchar(150) DEFAULT NULL,
  `national_code` varchar(20) DEFAULT NULL,
  `economic_code` varchar(30) DEFAULT NULL,
  `national_id` varchar(20) DEFAULT NULL,
  `registration_no` varchar(40) DEFAULT NULL,
  `mobile` varchar(20) DEFAULT NULL,
  `province` varchar(60) DEFAULT NULL,
  `city` varchar(60) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `postal_code` varchar(15) DEFAULT NULL,
  `verification_status` varchar(32) NOT NULL DEFAULT 'unverified',
  `captured_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoice_party_role` (`invoice_id`,`party_role`),
  CONSTRAINT `fk_invoice_party_snapshot_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` int unsigned NOT NULL,
  `source_order_item_id` int unsigned DEFAULT NULL,
  `product_id` int unsigned DEFAULT NULL,
  `product_code` varchar(30) NOT NULL,
  `product_name` varchar(200) NOT NULL,
  `quantity` int unsigned NOT NULL,
  `unit_name` varchar(40) DEFAULT NULL,
  `unit_price` bigint unsigned NOT NULL DEFAULT 0,
  `gross_amount` bigint unsigned NOT NULL DEFAULT 0,
  `discount_amount` bigint unsigned NOT NULL DEFAULT 0,
  `taxable_base` bigint unsigned NOT NULL DEFAULT 0,
  `vat_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `vat_amount` bigint unsigned NOT NULL DEFAULT 0,
  `line_total` bigint unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoice_source_order_item` (`invoice_id`,`source_order_item_id`),
  KEY `idx_invoice_items_product` (`product_id`),
  CONSTRAINT `fk_invoice_items_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'invoice_party_snapshots' AS table_name, COUNT(*) AS rows_count FROM invoice_party_snapshots
UNION ALL
SELECT 'invoice_items', COUNT(*) FROM invoice_items;
