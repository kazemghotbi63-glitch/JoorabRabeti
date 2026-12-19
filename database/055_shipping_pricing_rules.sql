-- Rabeti Migration 055
-- Explicit shipping pricing rule tables
-- Safe to run when the tables already exist.
-- Does not overwrite or delete existing rows.

CREATE TABLE IF NOT EXISTS `shipping_post_tiers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `min_amount` bigint(20) unsigned NOT NULL DEFAULT 0,
  `max_amount` bigint(20) unsigned DEFAULT NULL,
  `fee` bigint(20) unsigned NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_min` (`min_amount`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `shipping_free_rules` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `rule_type` enum('amount','unit') NOT NULL,
  `threshold` bigint(20) unsigned NOT NULL DEFAULT 0,
  `unit_name` varchar(30) DEFAULT NULL,
  `methods_json` varchar(200) NOT NULL DEFAULT '["all"]',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

-- Verify that both tables exist.
SHOW TABLES LIKE 'shipping_post_tiers';

SHOW TABLES LIKE 'shipping_free_rules';