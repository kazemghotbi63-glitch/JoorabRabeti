CREATE TABLE `product_tier_discounts` (
  `id` int(10) UNSIGNED NOT NULL,
  `product_id` int(10) UNSIGNED NOT NULL,
  `min_qty` int(10) UNSIGNED NOT NULL,
  `discount_percent` decimal(5,2) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

ALTER TABLE `product_tier_discounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_product_qty` (`product_id`,`min_qty`),
  ADD KEY `idx_product` (`product_id`);

ALTER TABLE `product_tier_discounts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `product_tier_discounts`
  ADD CONSTRAINT `fk_ptd_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE;
