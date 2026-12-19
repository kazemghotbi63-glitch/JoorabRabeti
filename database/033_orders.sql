CREATE TABLE `orders` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_number` varchar(20) NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED DEFAULT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'awaiting_payment',
  `payment_expires_at` datetime DEFAULT NULL,
  `shipping_method` enum('peyk','post','tipax','barbari','in_person') DEFAULT NULL,
  `subtotal` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `discount_total` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `shipping_fee` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `total` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `shipping_name` varchar(100) DEFAULT NULL,
  `shipping_mobile` varchar(15) DEFAULT NULL,
  `shipping_province` varchar(60) DEFAULT NULL,
  `shipping_city` varchar(60) DEFAULT NULL,
  `shipping_address` text DEFAULT NULL,
  `shipping_postal` varchar(15) DEFAULT NULL,
  `customer_note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `cancelled_at` datetime DEFAULT NULL,
  `cancellation_reason` varchar(500) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_number` (`order_number`),
  ADD KEY `idx_orders_user` (`user_id`,`status`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `idx_orders_payment_expiry` (`status`,`payment_expires_at`);

ALTER TABLE `orders`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);
