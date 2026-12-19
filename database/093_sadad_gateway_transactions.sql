-- Rabeti Migration 093: Sadad IPG transaction ledger.
-- Amounts are stored in both site Toman and Sadad Rial.
-- Keep gateway evidence when a payment submission is removed: financial history is RESTRICTed.
CREATE TABLE IF NOT EXISTS sadad_gateway_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_submission_id INT(10) UNSIGNED NOT NULL,
    sadad_order_id BIGINT UNSIGNED NOT NULL,
    amount_toman BIGINT UNSIGNED NOT NULL,
    amount_rials BIGINT UNSIGNED NOT NULL,
    token VARCHAR(200) DEFAULT NULL,
    status ENUM('pending','verified','failed','verify_failed') NOT NULL DEFAULT 'pending',
    request_payload JSON DEFAULT NULL,
    callback_payload JSON DEFAULT NULL,
    verify_payload JSON DEFAULT NULL,
    callback_res_code INT DEFAULT NULL,
    verify_res_code INT DEFAULT NULL,
    retrieval_ref_no VARCHAR(100) DEFAULT NULL,
    system_trace_no VARCHAR(100) DEFAULT NULL,
    verified_amount_rials BIGINT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    verified_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sadad_submission (payment_submission_id),
    UNIQUE KEY uq_sadad_order (sadad_order_id),
    UNIQUE KEY uq_sadad_token (token),
    KEY idx_sadad_status (status),
    CONSTRAINT fk_sadad_submission FOREIGN KEY (payment_submission_id)
        REFERENCES payment_submissions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Normalize the FK whether the table is newly created, already RESTRICTed,
-- or created by a legacy pre-release schema with CASCADE. Do not assume the constraint exists.
SET @rabeti_sadad_fk_exists := (
    SELECT COUNT(*)
    FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'sadad_gateway_transactions'
      AND CONSTRAINT_NAME = 'fk_sadad_submission'
);
SET @rabeti_sadad_fk_drop_sql := IF(
    @rabeti_sadad_fk_exists > 0,
    'ALTER TABLE sadad_gateway_transactions DROP FOREIGN KEY fk_sadad_submission',
    'SELECT 1'
);
PREPARE rabeti_sadad_fk_drop FROM @rabeti_sadad_fk_drop_sql;
EXECUTE rabeti_sadad_fk_drop;
DEALLOCATE PREPARE rabeti_sadad_fk_drop;

ALTER TABLE sadad_gateway_transactions
    ADD CONSTRAINT fk_sadad_submission FOREIGN KEY (payment_submission_id)
    REFERENCES payment_submissions(id) ON DELETE RESTRICT;
