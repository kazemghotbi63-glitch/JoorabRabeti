-- Store password-reset codes as one-way hashes.
-- Existing outstanding plaintext codes are invalidated during rollout.
ALTER TABLE password_resets
    ADD COLUMN code_hash VARCHAR(255) NULL AFTER code;

UPDATE password_resets
SET used_at = NOW(), code = NULL
WHERE used_at IS NULL;

ALTER TABLE password_resets
    MODIFY code VARCHAR(6) NULL;
