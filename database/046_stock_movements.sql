CREATE TABLE `stock_movements` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `product_id` int(10) UNSIGNED NOT NULL,
  `movement_type` varchar(40) NOT NULL,
  `quantity` int(11) NOT NULL,
  `balance_physical` int(11) NOT NULL DEFAULT 0,
  `balance_reserved` int(11) NOT NULL DEFAULT 0,
  `balance_unsellable` int(11) NOT NULL DEFAULT 0,
  `reference_type` varchar(40) DEFAULT NULL,
  `reference_id` int(10) UNSIGNED DEFAULT NULL,
  `order_id` int(10) UNSIGNED DEFAULT NULL,
  `order_item_id` int(10) UNSIGNED DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `stock_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sm_product` (`product_id`,`created_at`),
  ADD KEY `idx_sm_type` (`movement_type`,`created_at`),
  ADD KEY `idx_sm_order` (`order_id`),
  ADD KEY `idx_sm_reference` (`reference_type`,`reference_id`),
  ADD KEY `idx_sm_created` (`created_at`),
  ADD KEY `fk_sm_creator` (`created_by`);

ALTER TABLE `stock_movements`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `stock_movements`
  ADD CONSTRAINT `fk_sm_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_sm_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_sm_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);
