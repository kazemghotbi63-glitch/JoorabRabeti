CREATE TABLE `order_shipments` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `method` enum('peyk','post','tipax','barbari','in_person') NOT NULL,
  `fee` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `tracking_code` varchar(100) DEFAULT NULL,
  `carrier` varchar(100) DEFAULT NULL,
  `shipped_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `return_reason` varchar(500) DEFAULT NULL,
  `delivery_date` date NOT NULL,
  `slot_label` varchar(40) NOT NULL,
  `slot_key` varchar(60) DEFAULT NULL,
  `ship_name` varchar(100) NOT NULL,
  `ship_mobile` varchar(15) NOT NULL,
  `ship_province` varchar(60) NOT NULL,
  `ship_city` varchar(60) NOT NULL,
  `ship_address` text NOT NULL,
  `ship_postal` varchar(15) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `calc_mode` varchar(20) DEFAULT NULL,
  `calc_base_amount` bigint(20) UNSIGNED DEFAULT NULL,
  `calc_tier_min` bigint(20) UNSIGNED DEFAULT NULL,
  `calc_tier_max` bigint(20) UNSIGNED DEFAULT NULL,
  `calc_free_rule_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `order_shipments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_id` (`order_id`);

ALTER TABLE `order_shipments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `order_shipments`
  ADD CONSTRAINT `order_shipments_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`);
