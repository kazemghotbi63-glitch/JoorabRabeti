-- Rabeti Migration 072 — Database-driven rotating announcement bar
-- Additive only: creates a new content table and inserts default settings.
-- Existing orders, products, shipping rules, and financial records are untouched.

CREATE TABLE IF NOT EXISTS `announcement_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `message` VARCHAR(300) NOT NULL,
  `icon` VARCHAR(24) NOT NULL DEFAULT 'sparkles',
  `link_url` VARCHAR(500) DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `starts_at` DATETIME DEFAULT NULL,
  `ends_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_announcement_schedule` (`is_active`, `sort_order`, `starts_at`, `ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preserve administrator choices on re-run.
INSERT INTO `settings` (`key`, `value`)
VALUES
  ('site_announce_enabled', '1'),
  ('site_announce_interval_ms', '5000'),
  ('site_announce_style', 'premium'),
  ('site_announce_position', 'top')
ON DUPLICATE KEY UPDATE `key` = VALUES(`key`);

-- No announcement is seeded intentionally: administrators must enter and verify
-- the exact commercial message (especially shipping thresholds) before enabling it.
