-- 087_shipping_settings_schema.sql
-- انتقال DDL صفحهٔ admin/shipping-settings.php به migration رسمی.
-- اجرای مجدد بی‌خطر است؛ ستون‌ها فقط در صورت نبود اضافه می‌شوند.

CREATE TABLE IF NOT EXISTS settings (
    `key` VARCHAR(80) NOT NULL PRIMARY KEY,
    `value` TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_weights (
    product_id INT UNSIGNED NOT NULL PRIMARY KEY,
    grams_per_unit INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS shipping_zones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    province VARCHAR(60) NOT NULL,
    zone ENUM('near','far','very_far') NOT NULL DEFAULT 'far',
    UNIQUE KEY uk_province (province)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS shipping_post_tiers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    min_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    max_amount BIGINT UNSIGNED NULL,
    fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    INDEX idx_min (min_amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS shipping_free_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    rule_type ENUM('amount','unit') NOT NULL,
    threshold BIGINT UNSIGNED NOT NULL DEFAULT 0,
    unit_name VARCHAR(30) NULL,
    methods_json VARCHAR(200) NOT NULL DEFAULT '[\"all\"]',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- snapshot columns on order_shipments; safe on MySQL versions without ADD COLUMN IF NOT EXISTS.
SET @table_exists = (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_shipments'
);

SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_shipments' AND COLUMN_NAME = 'calc_mode'
);
SET @ddl = IF(@table_exists = 1 AND @col_exists = 0,
    'ALTER TABLE order_shipments ADD COLUMN calc_mode VARCHAR(20) NULL DEFAULT NULL',
    'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_shipments' AND COLUMN_NAME = 'calc_base_amount'
);
SET @ddl = IF(@table_exists = 1 AND @col_exists = 0,
    'ALTER TABLE order_shipments ADD COLUMN calc_base_amount BIGINT UNSIGNED NULL DEFAULT NULL',
    'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_shipments' AND COLUMN_NAME = 'calc_tier_min'
);
SET @ddl = IF(@table_exists = 1 AND @col_exists = 0,
    'ALTER TABLE order_shipments ADD COLUMN calc_tier_min BIGINT UNSIGNED NULL DEFAULT NULL',
    'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_shipments' AND COLUMN_NAME = 'calc_tier_max'
);
SET @ddl = IF(@table_exists = 1 AND @col_exists = 0,
    'ALTER TABLE order_shipments ADD COLUMN calc_tier_max BIGINT UNSIGNED NULL DEFAULT NULL',
    'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_shipments' AND COLUMN_NAME = 'calc_free_rule_id'
);
SET @ddl = IF(@table_exists = 1 AND @col_exists = 0,
    'ALTER TABLE order_shipments ADD COLUMN calc_free_rule_id INT UNSIGNED NULL DEFAULT NULL',
    'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Default post tiers are inserted only when the table was empty before seeding.
SET @seed_post_tiers = (SELECT COUNT(*) = 0 FROM shipping_post_tiers);
INSERT INTO shipping_post_tiers (min_amount, max_amount, fee, sort_order)
SELECT 0, 2000000, 200000, 1 WHERE @seed_post_tiers = 1;
INSERT INTO shipping_post_tiers (min_amount, max_amount, fee, sort_order)
SELECT 2000000, 4000000, 250000, 2 WHERE @seed_post_tiers = 1;
