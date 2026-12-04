CREATE TABLE `refund_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `request_number` varchar(30) NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `type` enum('cancel_before_ship','return_after_ship','overpayment','cancelled_order') NOT NULL,
  `reason` text NOT NULL,
  `iban` varchar(30) DEFAULT NULL,
  `account_holder` varchar(100) DEFAULT NULL,
  `account_number` varchar(30) DEFAULT NULL,
  `bank_name` varchar(60) DEFAULT NULL,
  `refund_amount` int(10) UNSIGNED NOT NULL,
  `paid_total` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `vat_refund_amount` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('pending','approved','partially_paid','paid','rejected','refunded','cancelled_by_customer') NOT NULL DEFAULT 'pending',
  `admin_note` text DEFAULT NULL,
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `refunded_at` datetime DEFAULT NULL,
  `refund_reference` varchar(100) DEFAULT NULL,
  `tax_credit_note_number` varchar(30) DEFAULT NULL,
  `tax_credit_note_at` datetime DEFAULT NULL,
  `tax_system_tracking_id` varchar(100) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `amount` int(10) UNSIGNED GENERATED ALWAYS AS (`refund_amount`) STORED COMMENT 'legacy alias',
  `sheba` varchar(30) GENERATED ALWAYS AS (`iban`) STORED COMMENT 'legacy alias'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `refund_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `request_number` (`request_number`),
  ADD KEY `idx_rr_order` (`order_id`),
  ADD KEY `idx_rr_user` (`user_id`),
  ADD KEY `idx_rr_invoice` (`invoice_id`),
  ADD KEY `idx_rr_status` (`status`),
  ADD KEY `fk_rr_reviewer` (`reviewed_by`),
  ADD KEY `idx_refund_requests_order_status` (`order_id`,`status`);

ALTER TABLE `refund_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `refund_requests`
  ADD CONSTRAINT `fk_rr_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  ADD CONSTRAINT `fk_rr_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  ADD CONSTRAINT `fk_rr_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_rr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
