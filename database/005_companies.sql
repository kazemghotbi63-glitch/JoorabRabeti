CREATE TABLE `companies` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `customer_group` varchar(50) NOT NULL DEFAULT 'regular',
  `credit_limit` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `payment_terms` varchar(30) NOT NULL DEFAULT 'prepaid',
  `due_days` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `internal_notes` text DEFAULT NULL,
  `status` enum('pending','active','suspended','rejected') NOT NULL DEFAULT 'pending',
  `approved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `total_purchased_jin` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `group_upgraded_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `companies`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `companies`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;
