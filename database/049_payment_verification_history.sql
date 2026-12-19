CREATE TABLE `payment_verification_history` (
  `id` int(10) UNSIGNED NOT NULL,
  `payment_id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED NOT NULL,
  `old_amount` int(10) UNSIGNED DEFAULT NULL,
  `new_amount` int(10) UNSIGNED DEFAULT NULL,
  `old_status` enum('pending','verified','rejected','adjusted') DEFAULT NULL,
  `new_status` enum('pending','verified','rejected','adjusted') DEFAULT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `changed_by` int(10) UNSIGNED NOT NULL,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ip` varchar(45) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `payment_verification_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pvh_payment` (`payment_id`),
  ADD KEY `idx_pvh_invoice` (`invoice_id`),
  ADD KEY `idx_pvh_changed_by` (`changed_by`),
  ADD KEY `idx_pvh_changed_at` (`changed_at`);

ALTER TABLE `payment_verification_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `payment_verification_history`
  ADD CONSTRAINT `fk_pvh_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_pvh_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE;
