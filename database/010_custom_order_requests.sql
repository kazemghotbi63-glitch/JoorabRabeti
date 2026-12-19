CREATE TABLE `custom_order_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `mobile` varchar(15) NOT NULL,
  `brand_name` varchar(100) DEFAULT NULL,
  `product_type` varchar(100) DEFAULT NULL,
  `qty` int(10) UNSIGNED DEFAULT NULL,
  `description` text DEFAULT NULL,
  `status` enum('new','in_review','quoted','converted','rejected') NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `custom_order_requests`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `custom_order_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;
