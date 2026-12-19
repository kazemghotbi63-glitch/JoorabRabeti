-- 086_security_phase1.sql
-- بعد از استقرار کد password_hash/password_verify و پس از اجرای Migration 084 اجرا شود.
-- درخواست‌های بازِ دارای هش قبلی باطل می‌شوند تا فقط کدهای صادرشده پس از تکمیل migration sequence معتبر بمانند.
UPDATE password_resets
SET used_at = NOW()
WHERE code_hash IS NOT NULL AND used_at IS NULL;

ALTER TABLE password_resets
    MODIFY code_hash VARCHAR(255) NULL DEFAULT NULL;

-- حذف OTPهای تاریخی از لاگ پیامک؛ شماره/وضعیت ارسال در ستون‌های دیگر باقی می‌ماند.
UPDATE sms_logs
SET variables = '{}'
WHERE event = 'password_reset'
  AND variables IS NOT NULL
  AND variables <> '{}';
