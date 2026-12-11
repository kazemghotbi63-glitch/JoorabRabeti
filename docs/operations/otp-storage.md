# OTP storage and cleanup (F-02)

## Deployment order

1. Deploy the application code that writes reset and mobile-verification OTPs with `password_hash()` and verifies them with `password_verify()`.
2. Run `database/migrations/084_password_resets_hash.sql`. It adds the `code_hash VARCHAR(255)` column, makes legacy plaintext columns nullable, invalidates outstanding plaintext codes and clears their values.
3. Run `database/migrations/086_security_phase1.sql`. It invalidates outstanding hashes from the previous transition and enforces the 255-character hash width.
4. Run `database/migrations/089_cleanup_legacy_sms_otp_variables.sql`. It clears historical variables for password reset, customer mobile verification and administrator mobile verification events.
5. Verify that `password_resets.code` contains no non-NULL values and that the three SMS event types have `variables = '{}'` where historical OTP payloads existed.

## Operational notes

- The application must be deployed before these migrations; do not run the migrations against an older application version that still writes plaintext codes.
- Existing pending reset/mobile-verification codes are intentionally invalidated. Users must request a fresh code after migration.
- `code_hash` stores the complete `PASSWORD_DEFAULT` output; never shorten it to 64 characters.
- The legacy `code` and `token` columns remain nullable for rollout compatibility. New application code must not write plaintext OTPs to them.
- SMS provider requests retain their original variables, but `SmsService` removes OTP and credential keys from audit-log payloads, including snake_case and camelCase names.
- The MySQL CI integration test uses synthetic OTPs and never sends an SMS or calls a live provider.