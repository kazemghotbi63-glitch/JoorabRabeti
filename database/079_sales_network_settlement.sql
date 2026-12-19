-- Rabeti 079: immutable order-time network snapshot and controlled marketer withdrawals.
-- Snapshot levels preserve the exact upline chain at order creation; missing/inactive levels are not redistributed.

CREATE TABLE IF NOT EXISTS order_sales_network_snapshots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id INT UNSIGNED NOT NULL,
    marketer_id INT UNSIGNED NOT NULL,
    level_no SMALLINT UNSIGNED NOT NULL COMMENT '0 = direct seller; 1+ = upline distance',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_order_sales_network_level (order_id, level_no),
    KEY idx_order_sales_network_marketer (marketer_id, order_id),
    CONSTRAINT fk_order_sales_network_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_sales_network_marketer FOREIGN KEY (marketer_id) REFERENCES marketer_profiles(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS marketer_withdrawal_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    marketer_id INT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    iban VARCHAR(34) NOT NULL,
    account_holder VARCHAR(150) NOT NULL,
    status ENUM('pending','approved','rejected','paid') NOT NULL DEFAULT 'pending',
    admin_note VARCHAR(500) DEFAULT NULL,
    payment_reference VARCHAR(120) DEFAULT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT UNSIGNED DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    paid_by INT UNSIGNED DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_marketer_withdrawal_status (status, requested_at),
    KEY idx_marketer_withdrawal_owner (marketer_id, status, requested_at),
    CONSTRAINT fk_marketer_withdrawal_owner FOREIGN KEY (marketer_id) REFERENCES marketer_profiles(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_marketer_withdrawal_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_marketer_withdrawal_payer FOREIGN KEY (paid_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_marketer_withdrawal_amount CHECK (amount > 0),
    CONSTRAINT chk_marketer_withdrawal_iban CHECK (CHAR_LENGTH(iban) BETWEEN 26 AND 34)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Narrow, high-entropy access grant for a buyer-OTP-verified assisted order.
-- It grants access to one order only and expires with the checkout payment window.
CREATE TABLE IF NOT EXISTS order_customer_access_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    created_by_marketer_id INT UNSIGNED NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_order_customer_access_token_hash (token_hash),
    KEY idx_order_customer_access_token_order (order_id,expires_at),
    CONSTRAINT fk_order_customer_access_token_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_customer_access_token_marketer FOREIGN KEY (created_by_marketer_id) REFERENCES marketer_profiles(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
