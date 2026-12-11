-- Rabeti Migration 092: optional customer birth date for account profile
-- Additive and safe: does not rewrite existing customer data.
SET @rabeti_has_birth_date := (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE()
    AND table_name = 'users'
    AND column_name = 'birth_date'
);
SET @rabeti_birth_date_ddl := IF(
  @rabeti_has_birth_date = 0,
  'ALTER TABLE users ADD COLUMN birth_date DATE NULL DEFAULT NULL AFTER gender',
  'SELECT 1'
);
PREPARE rabeti_birth_date_stmt FROM @rabeti_birth_date_ddl;
EXECUTE rabeti_birth_date_stmt;
DEALLOCATE PREPARE rabeti_birth_date_stmt;
