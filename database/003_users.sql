CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `company_name` varchar(150) DEFAULT NULL,
  `mobile` varchar(15) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `customer_type` enum('real','legal') NOT NULL DEFAULT 'real',
  `gender` enum('male','female') DEFAULT NULL,
  `national_code` varchar(15) DEFAULT NULL,
  `economic_code` varchar(20) DEFAULT NULL,
  `mobile_verified_at` datetime DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','customer') NOT NULL DEFAULT 'customer',
  `customer_group` varchar(50) NOT NULL DEFAULT 'regular',
  `total_purchased_jin` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `group_upgraded_at` datetime DEFAULT NULL,
  `user_type` enum('real','legal') NOT NULL DEFAULT 'real',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_mobile` (`mobile`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD UNIQUE KEY `uq_users_national_code` (`national_code`),
  ADD KEY `idx_customer_group` (`customer_group`);

ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;
