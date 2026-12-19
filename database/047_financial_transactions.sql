CREATE TABLE `financial_transactions` (
  `id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `type` enum('creditor_settlement','refund','refund_payable') NOT NULL,
  `amount` int(10) UNSIGNED NOT NULL,
  `method` enum('sheba','card_to_card','cash','online') NOT NULL,
  `document_no` varchar(100) DEFAULT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `status` enum('pending','completed','cancelled') NOT NULL DEFAULT 'completed',
  `created_by` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL,
  `refund_request_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `financial_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_financial_invoice` (`invoice_id`),
  ADD KEY `idx_financial_user` (`user_id`),
  ADD KEY `idx_financial_type` (`type`),
  ADD KEY `idx_financial_status` (`status`),
  ADD KEY `idx_financial_created` (`created_at`),
  ADD KEY `fk_financial_creator` (`created_by`),
  ADD KEY `idx_ft_invoice_type` (`invoice_id`,`type`,`status`),
  ADD KEY `idx_ft_refund_request` (`refund_request_id`),
  ADD KEY `idx_fin_tx_refund_balance` (`invoice_id`,`type`,`status`);

ALTER TABLE `financial_transactions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `financial_transactions`
  ADD CONSTRAINT `fk_financial_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_financial_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  ADD CONSTRAINT `fk_financial_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
