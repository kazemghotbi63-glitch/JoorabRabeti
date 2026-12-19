CREATE TABLE `invoices` (
  `id` int(10) UNSIGNED NOT NULL,
  `invoice_number` varchar(30) NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `total` int(10) UNSIGNED NOT NULL,
  `vat_rate` decimal(5,2) NOT NULL DEFAULT 10.00,
  `vat_amount` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `paid_total` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('unpaid','partial','paid','void') NOT NULL DEFAULT 'unpaid',
  `voided_at` datetime DEFAULT NULL,
  `void_reason` varchar(500) DEFAULT NULL,
  `credit_note_number` varchar(30) DEFAULT NULL,
  `credit_note_at` datetime DEFAULT NULL,
  `tax_system_tracking_id` varchar(100) DEFAULT NULL,
  `reconciliation_type` enum('settled','debtor','creditor') NOT NULL DEFAULT 'settled',
  `reconciliation_amount` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `issued_at` datetime NOT NULL DEFAULT current_timestamp(),
  `due_date` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_invoices_number` (`invoice_number`),
  ADD UNIQUE KEY `uq_invoices_order` (`order_id`),
  ADD KEY `idx_invoices_user` (`user_id`),
  ADD KEY `idx_invoices_status` (`status`),
  ADD KEY `idx_invoices_reconciliation` (`reconciliation_type`,`reconciliation_amount`),
  ADD KEY `idx_invoices_user_status` (`user_id`,`status`),
  ADD KEY `idx_invoices_due_date` (`due_date`,`status`);

ALTER TABLE `invoices`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `invoices`
  ADD CONSTRAINT `fk_invoices_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  ADD CONSTRAINT `fk_invoices_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
