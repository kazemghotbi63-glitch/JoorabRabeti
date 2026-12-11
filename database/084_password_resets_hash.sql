-- ═══════════════════════════════════════════════════════════════
--  084_password_resets_hash.sql
--  F-02: ذخیرهٔ هش سازگار با password_hash به‌جای متن ساده و نگه‌داشتن ستون legacy token به‌صورت nullable
--  نکتهٔ استقرار: ابتدا کد جدید (config/auth.php، public/api/forgot-password.php،
--  public/account-profile.php) مستقر شود، سپس این مایگریسیون اجرا شود.
--  کدهای متنیِ در انتظارِ قدیمی باطل و پاک می‌شوند تا هیچ OTP متن‌ساده‌ای معتبر نماند.
--  الگوی idempotent مطابق 053/076 — اجرای دوباره بی‌خطا است.
-- ═══════════════════════════════════════════════════════════════

-- ۱) افزودن ستون code_hash (اگر نیست)
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'password_resets'
      AND COLUMN_NAME = 'code_hash'
);
SET @ddl = IF(@col_exists = 0,
    'ALTER TABLE `password_resets` ADD COLUMN `code_hash` VARCHAR(255) NULL DEFAULT NULL AFTER `code`',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ۲) ستون code متن‌ساده nullable می‌شود و دیگر پر نمی‌شود
SET @ddl = 'ALTER TABLE `password_resets` MODIFY `code` VARCHAR(6) NULL DEFAULT NULL';
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ۳) ستون legacy token فقط nullable می‌شود و حذف نمی‌شود؛
--    تا اگر نسخه‌های قدیمی کد (قبل از استقرار کامل patch) هنوز رکورد درج می‌کنند، نشکنند.
--    حذف نهایی token برای اسپرینت بعدی (بعد از اطمینان از استقرار کامل کد جدید).
SET @ddl = 'ALTER TABLE `password_resets` MODIFY `token` VARCHAR(64) NULL DEFAULT NULL';
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ۴) ابطال و پاک‌سازی کدهای متنی قدیمی (پنجرهٔ ۱۰/۳۰ دقیقه‌ای — بی‌خطر است)
UPDATE `password_resets` SET `used_at` = NOW() WHERE `code` IS NOT NULL AND `used_at` IS NULL;
UPDATE `password_resets` SET `code` = NULL WHERE `code` IS NOT NULL;
