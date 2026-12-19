-- 089_cleanup_legacy_sms_otp_variables.sql
-- Remove historical one-time-password values from SMS logs for password reset
-- and customer mobile-number verification events. Safe to run repeatedly.

UPDATE sms_logs
SET variables = '{}'
WHERE event IN ('password_reset', 'profile_mobile_verification', 'admin_mobile_verification')
  AND variables IS NOT NULL
  AND variables <> '{}';
