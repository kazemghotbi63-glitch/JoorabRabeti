-- ثبت حساب‌های ساخته‌شده خودکار از مسیر خرید مهمان
ALTER TABLE users
    ADD COLUMN is_guest TINYINT(1) NOT NULL DEFAULT 0 AFTER mobile_verified_at;
