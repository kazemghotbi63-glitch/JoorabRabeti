CREATE TABLE `payment_submissions` (
  `id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `method` enum('sheba','card_to_card','cash_receipt','online') NOT NULL,
  `claimed_amount` int(10) UNSIGNED NOT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `receipt_path` varchar(255) DEFAULT NULL,
  `transaction_date` datetime DEFAULT NULL,
  `customer_note` varchar(500) DEFAULT NULL,
  `status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `payment_submissions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ps_invoice` (`invoice_id`),
  ADD KEY `idx_ps_user` (`user_id`),
  ADD KEY `idx_ps_status` (`status`),
  ADD KEY `idx_ps_invoice_status` (`invoice_id`,`status`),
  ADD KEY `idx_ps_created` (`created_at`);

ALTER TABLE `payment_submissions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `payment_submissions`
  ADD CONSTRAINT `fk_ps_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  ADD CONSTRAINT `fk_ps_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
