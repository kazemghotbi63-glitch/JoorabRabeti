-- Rabeti 091: distinguish a marketer from an assistant working under that marketer.
-- Existing profiles remain marketers. Assistant sales are attributed to the parent marketer;
-- the assistant is recorded only as the order operator (entered_by_marketer_id).
-- Both additions are guarded so the migration can be safely re-run after an interrupted deployment.

SET @rabeti_has_profile_type := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'marketer_profiles'
      AND COLUMN_NAME = 'profile_type'
);
SET @rabeti_profile_type_ddl := IF(
    @rabeti_has_profile_type = 0,
    'ALTER TABLE marketer_profiles ADD COLUMN profile_type ENUM(''marketer'',''assistant'') NOT NULL DEFAULT ''marketer'' AFTER referral_code',
    'SELECT 1'
);
PREPARE rabeti_profile_type_stmt FROM @rabeti_profile_type_ddl;
EXECUTE rabeti_profile_type_stmt;
DEALLOCATE PREPARE rabeti_profile_type_stmt;

SET @rabeti_has_profile_type_idx := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'marketer_profiles'
      AND INDEX_NAME = 'idx_marketer_profile_type_status'
);
SET @rabeti_profile_type_idx_ddl := IF(
    @rabeti_has_profile_type_idx = 0,
    'ALTER TABLE marketer_profiles ADD KEY idx_marketer_profile_type_status (profile_type, status, parent_marketer_id)',
    'SELECT 1'
);
PREPARE rabeti_profile_type_idx_stmt FROM @rabeti_profile_type_idx_ddl;
EXECUTE rabeti_profile_type_idx_stmt;
DEALLOCATE PREPARE rabeti_profile_type_idx_stmt;
