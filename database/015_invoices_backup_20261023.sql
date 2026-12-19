CREATE TABLE `invoices_backup_20261023` (
  `id` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `invoice_number` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `total` int(10) UNSIGNED NOT NULL,
  `paid_total` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('unpaid','partial','paid','void') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'unpaid',
  `reconciliation_type` enum('settled','debtor','creditor') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'settled',
  `reconciliation_amount` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `issued_at` datetime NOT NULL DEFAULT current_timestamp(),
  `due_date` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
