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

-- Normalize the FK when this table already exists from an earlier test/manual run.
-- The old 077 draft used CASCADE; do not allow deletion of payment evidence.
ALTER TABLE sadad_gateway_transactions DROP FOREIGN KEY fk_sadad_submission;
ALTER TABLE sadad_gateway_transactions
    ADD CONSTRAINT fk_sadad_submission FOREIGN KEY (payment_submission_id)
    REFERENCES payment_submissions(id) ON DELETE RESTRICT;
