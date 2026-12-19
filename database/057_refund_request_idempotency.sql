-- ============================================================
-- Rabeti Migration 057
-- Customer refund-request idempotency and audit metadata
-- Compatible with MySQL 8.0+ / MariaDB 10.5+
-- No information_schema queries
-- Does not delete or overwrite existing rows
-- ============================================================

-- Run this migration with the target database selected.
-- Do not use USE sock_b2b if your hosted database is jorabr_Rabeti.


-- 1. Add request source, customer request token and timestamp

ALTER TABLE `refund_requests`
    ADD COLUMN `request_source` VARCHAR(24)
        NOT NULL DEFAULT 'customer'
        AFTER `reason`,

    ADD COLUMN `customer_request_token` CHAR(64)
        DEFAULT NULL
        AFTER `request_source`,

    ADD COLUMN `requested_at` DATETIME
        DEFAULT NULL
        AFTER `customer_request_token`;


-- 2. Add unique index for idempotency and request filtering

ALTER TABLE `refund_requests`
    ADD UNIQUE KEY `uq_refund_customer_request_token`
        (`customer_request_token`),

    ADD KEY `idx_refund_request_source_status`
        (`request_source`, `status`, `created_at`);


-- 3. Verification

SHOW COLUMNS FROM `refund_requests`;

SHOW INDEX FROM `refund_requests`;