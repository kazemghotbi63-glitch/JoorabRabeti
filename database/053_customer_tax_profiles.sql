-- Rabeti Migration 053: customer taxpayer profiles and business locations
-- Safe additive migration: does not rewrite or delete existing customer/order data.
-- Ensures companies.account_type exists; works whether Migration 052 was already applied or not.
-- MySQL 8.0+ / MariaDB 10.5+.

SET @rabeti_has_account_type := (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'companies' AND column_name = 'account_type'
);
SET @rabeti_account_type_ddl := IF(
  @rabeti_has_account_type = 0,
  'ALTER TABLE companies ADD COLUMN account_type ENUM(''individual_business'',''legal_entity'',''partnership'',''foreign_business'') NOT NULL DEFAULT ''individual_business'' AFTER name',
  'SELECT 1'
);
PREPARE rabeti_account_type_stmt FROM @rabeti_account_type_ddl;
EXECUTE rabeti_account_type_stmt;
DEALLOCATE PREPARE rabeti_account_type_stmt;

CREATE TABLE IF NOT EXISTS `company_tax_profiles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int unsigned NOT NULL,
  `taxpayer_type` enum('individual','legal','partnership','foreign') NOT NULL DEFAULT 'individual',
  `legal_name` varchar(190) DEFAULT NULL,
  `national_code` varchar(10) DEFAULT NULL COMMENT 'شناسه شخص حقیقی مسئول حساب',
  `economic_code` varchar(20) DEFAULT NULL,
  `national_id` varchar(20) DEFAULT NULL COMMENT 'شناسه ملی شخص حقوقی',
  `registration_no` varchar(40) DEFAULT NULL,
  `verification_status` enum('unverified','format_valid','authority_verified','authority_rejected') NOT NULL DEFAULT 'unverified',
  `verification_source` varchar(100) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_company_tax_profile_company` (`company_id`),
  KEY `idx_company_tax_profile_economic` (`economic_code`),
  KEY `idx_company_tax_profile_national` (`national_code`),
  CONSTRAINT `fk_company_tax_profile_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Keep legacy legal-customer accounts classified as legal entities after adding the field.
UPDATE companies c
JOIN company_users cu ON cu.company_id = c.id AND cu.role = 'owner'
JOIN users u ON u.id = cu.user_id
SET c.account_type = 'legal_entity'
WHERE u.customer_type = 'legal' AND c.account_type = 'individual_business';

CREATE TABLE IF NOT EXISTS `company_business_locations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int unsigned NOT NULL,
  `label` varchar(100) NOT NULL DEFAULT 'نشانی اصلی',
  `province` varchar(60) DEFAULT NULL,
  `city` varchar(60) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `postal_code` varchar(10) DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_business_locations_company` (`company_id`,`is_default`),
  CONSTRAINT `fk_business_locations_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill existing customer/company links. This records the declared customer type only;
-- it does NOT claim that national/economic identifiers were verified by an authority.
INSERT INTO `company_tax_profiles`
  (`company_id`,`taxpayer_type`,`national_code`,`economic_code`,`verification_status`)
SELECT c.id,
       CASE WHEN u.customer_type = 'legal' THEN 'legal' ELSE 'individual' END,
       NULLIF(u.national_code,''), NULLIF(u.economic_code,''), 'unverified'
FROM companies c
JOIN company_users cu ON cu.company_id = c.id AND cu.role = 'owner'
JOIN users u ON u.id = cu.user_id
LEFT JOIN company_tax_profiles p ON p.company_id = c.id
WHERE p.company_id IS NULL;


CREATE TABLE IF NOT EXISTS `seller_tax_profiles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxpayer_type` enum('individual','legal','partnership','foreign') NOT NULL DEFAULT 'individual',
  `legal_name` varchar(190) DEFAULT NULL,
  `full_name` varchar(150) DEFAULT NULL,
  `national_code` varchar(20) DEFAULT NULL,
  `economic_code` varchar(30) DEFAULT NULL,
  `national_id` varchar(20) DEFAULT NULL,
  `registration_no` varchar(40) DEFAULT NULL,
  `province` varchar(60) DEFAULT NULL,
  `city` varchar(60) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `postal_code` varchar(15) DEFAULT NULL,
  `verification_status` varchar(32) NOT NULL DEFAULT 'unverified',
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_seller_tax_profile_active` (`is_active`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing order shipping addresses are intentionally not copied here:
-- they are delivery destinations, not necessarily the buyer's tax/business address.

SELECT 'company_tax_profiles' AS table_name, COUNT(*) AS rows_count FROM company_tax_profiles
UNION ALL
SELECT 'company_business_locations', COUNT(*) FROM company_business_locations
UNION ALL
SELECT 'seller_tax_profiles', COUNT(*) FROM seller_tax_profiles;
