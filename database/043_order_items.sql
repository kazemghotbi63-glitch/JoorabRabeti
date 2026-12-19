CREATE TABLE `order_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `product_id` int(10) UNSIGNED DEFAULT NULL,
  `product_code` varchar(30) NOT NULL,
  `product_name` varchar(200) NOT NULL,
  `qty` int(10) UNSIGNED NOT NULL,
  `qty_reserved` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `qty_supplied_from_stock` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `qty_to_produce` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `qty_ready` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `qty_delivered` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `qty_cancelled` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `base_unit_price` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `group_discount_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tier_discount_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `discount_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `discount_source` enum('none','group','tier') NOT NULL DEFAULT 'none',
  `discount_amount` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `unit_price` int(10) UNSIGNED NOT NULL,
  `line_total` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `idx_oi_to_produce` (`qty_to_produce`);

ALTER TABLE `order_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  ADD CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);
