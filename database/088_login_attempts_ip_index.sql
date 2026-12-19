-- 088_login_attempts_ip_index.sql
-- F-34: align the admin login-attempt query with a composite index.
-- Idempotent: the index is added only when the table exists and the index is absent.

SET @table_exists = (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'login_attempts'
);
SET @index_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'login_attempts'
      AND INDEX_NAME = 'idx_login_attempt_ip_success_created'
);
SET @ddl = IF(@table_exists = 1 AND @index_exists = 0,
    'ALTER TABLE login_attempts ADD INDEX idx_login_attempt_ip_success_created (ip, success, created_at)',
    'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
