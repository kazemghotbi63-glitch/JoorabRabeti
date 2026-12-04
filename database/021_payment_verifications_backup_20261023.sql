CREATE TABLE `payment_verifications_backup_20261023` (
  `id` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `payment_submission_id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED NOT NULL,
  `verified_amount` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('verified','rejected','adjusted') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'verified',
  `note` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `verified_by` int(10) UNSIGNED NOT NULL,
  `verified_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
