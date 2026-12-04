CREATE TABLE `shipping_zones` (
  `id` int(10) UNSIGNED NOT NULL,
  `province` varchar(60) NOT NULL,
  `zone` enum('near','far','very_far') NOT NULL DEFAULT 'far'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `shipping_zones`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_province` (`province`);

ALTER TABLE `shipping_zones`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;
