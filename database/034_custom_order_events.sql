CREATE TABLE `custom_order_events` (
  `id` int(10) UNSIGNED NOT NULL,
  `custom_order_id` int(10) UNSIGNED NOT NULL,
  `stage_key` varchar(32) NOT NULL,
  `actor` varchar(12) NOT NULL DEFAULT 'system',
  `note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `custom_order_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_coe_order` (`custom_order_id`,`created_at`);

ALTER TABLE `custom_order_events`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `custom_order_events`
  ADD CONSTRAINT `fk_coe_order` FOREIGN KEY (`custom_order_id`) REFERENCES `custom_orders` (`id`) ON DELETE CASCADE;
