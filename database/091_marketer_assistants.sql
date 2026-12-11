-- Rabeti 091: distinguish a marketer from an assistant working under that marketer.
-- Existing profiles remain marketers. Assistant sales are attributed to the parent marketer;
-- the assistant is recorded only as the order operator (entered_by_marketer_id).
ALTER TABLE marketer_profiles
    ADD COLUMN profile_type ENUM('marketer','assistant') NOT NULL DEFAULT 'marketer' AFTER referral_code,
    ADD KEY idx_marketer_profile_type_status (profile_type, status, parent_marketer_id);
