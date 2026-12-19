-- Guest checkout identity marker and secure storage for one-time verification hashes.
-- Migration number 076 follows the existing 075_site_analytics.sql migration.
ALTER TABLE users
    ADD COLUMN is_guest TINYINT(1) NOT NULL DEFAULT 0 AFTER mobile_verified_at;

ALTER TABLE sms_verification_codes
    MODIFY code_hash VARCHAR(255) NOT NULL;
