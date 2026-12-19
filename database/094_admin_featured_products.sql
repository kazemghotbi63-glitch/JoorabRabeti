-- Rabeti: manager-curated product flag for Smart Cart.
-- Run once after the existing product schema migrations.
ALTER TABLE `products`
  ADD COLUMN `is_admin_featured` TINYINT(1) NOT NULL DEFAULT 0
    COMMENT 'Manager-selected product for Smart Cart priority; not a sales metric'
    AFTER `is_active`,
  ADD KEY `idx_products_admin_featured` (`is_admin_featured`, `is_active`, `status`);
