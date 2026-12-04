CREATE TABLE `sms_verification_codes` (
  `id` int(10) UNSIGNED NOT NULL,
  `mobile` varchar(15) NOT NULL,
  `code_hash` char(64) NOT NULL,
  `purpose` varchar(30) NOT NULL DEFAULT 'register',
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `sms_verification_codes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_mobile_purpose` (`mobile`,`purpose`,`created_at`);

ALTER TABLE `sms_verification_codes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;
