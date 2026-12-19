CREATE TABLE `custom_order_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `custom_order_id` int(10) UNSIGNED NOT NULL,
  `product_type` varchar(32) NOT NULL,
  `color` varchar(64) DEFAULT NULL,
  `qty` int(10) UNSIGNED NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `sort_order` smallint(5) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `custom_order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_coi_order` (`custom_order_id`);

ALTER TABLE `custom_order_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `custom_order_items`
  ADD CONSTRAINT `fk_coi_order` FOREIGN KEY (`custom_order_id`) REFERENCES `custom_orders` (`id`) ON DELETE CASCADE;
