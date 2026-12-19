CREATE TABLE `payment_verifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `payment_submission_id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED NOT NULL,
  `verified_amount` int(10) UNSIGNED DEFAULT 0,
  `status` enum('verified','rejected','adjusted') NOT NULL DEFAULT 'verified',
  `note` varchar(500) DEFAULT NULL,
  `verified_by` int(10) UNSIGNED NOT NULL,
  `verified_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `payment_verifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pv_submission` (`payment_submission_id`),
  ADD KEY `idx_pv_invoice` (`invoice_id`),
  ADD KEY `idx_pv_invoice_status` (`invoice_id`,`status`),
  ADD KEY `idx_pv_user` (`verified_by`),
  ADD KEY `idx_pv_created` (`verified_at`);

ALTER TABLE `payment_verifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `payment_verifications`
  ADD CONSTRAINT `fk_pv_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pv_submission` FOREIGN KEY (`payment_submission_id`) REFERENCES `payment_submissions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pv_user` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`);
