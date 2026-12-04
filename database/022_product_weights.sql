CREATE TABLE `product_weights` (
  `product_id` int(10) UNSIGNED NOT NULL,
  `grams_per_unit` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `product_weights`
  ADD PRIMARY KEY (`product_id`);
