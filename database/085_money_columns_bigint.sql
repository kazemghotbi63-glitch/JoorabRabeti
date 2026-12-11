-- ═══════════════════════════════════════════════════════════════
--  085_money_columns_bigint.sql
--  F-06: ارتقای ستون‌های مبلغ هستهٔ مالی به BIGINT UNSIGNED
--        (سقف int(10) حدود ۴.۳ میلیارد تومان — جداول نوتر و درگاه BIGINT هستند)
--  + NOT NULL کردن verified_amount با backfill صفر
--  + F-27: تغییر CASCADE به RESTRICT روی زنجیرهٔ اثبات پرداخت
--  توجه: هر MODIFY روی کلون تست و در ساعل کم‌ترافیک اجرا شود؛ اجرای دوباره بی‌خطاست.
-- ═══════════════════════════════════════════════════════════════

-- orders (033)
ALTER TABLE `orders`
  MODIFY `subtotal`       BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `discount_total` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `shipping_fee`   BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `total`          BIGINT UNSIGNED NOT NULL DEFAULT 0;

-- order_items (043)
ALTER TABLE `order_items`
  MODIFY `base_unit_price` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `discount_amount` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `unit_price`      BIGINT UNSIGNED NOT NULL,
  MODIFY `line_total`      BIGINT UNSIGNED NOT NULL;

-- invoices (042)
ALTER TABLE `invoices`
  MODIFY `total`                 BIGINT UNSIGNED NOT NULL,
  MODIFY `vat_amount`            BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `paid_total`            BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `reconciliation_amount` BIGINT UNSIGNED NOT NULL DEFAULT 0;

-- payment_verifications (051) — ابتدا backfill، سپس NOT NULL
UPDATE `payment_verifications` SET `verified_amount` = 0 WHERE `verified_amount` IS NULL;
ALTER TABLE `payment_verifications`
  MODIFY `verified_amount` BIGINT UNSIGNED NOT NULL DEFAULT 0;

-- payment_verification_history (049)
ALTER TABLE `payment_verification_history`
  MODIFY `old_amount` BIGINT UNSIGNED NULL DEFAULT NULL,
  MODIFY `new_amount` BIGINT UNSIGNED NULL DEFAULT NULL;

-- financial_transactions (047)
ALTER TABLE `financial_transactions`
  MODIFY `amount` BIGINT UNSIGNED NOT NULL;

-- refund_requests (050) — ستون generated هم هم‌نوع می‌شود
ALTER TABLE `refund_requests`
  MODIFY `refund_amount`     BIGINT UNSIGNED NOT NULL,
  MODIFY `paid_total`        BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `vat_refund_amount` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `amount`            BIGINT UNSIGNED GENERATED ALWAYS AS (`refund_amount`) STORED COMMENT 'legacy alias';

-- payment_submissions (048)
ALTER TABLE `payment_submissions`
  MODIFY `claimed_amount` BIGINT UNSIGNED NOT NULL;

-- order_shipments (044)
ALTER TABLE `order_shipments`
  MODIFY `fee` BIGINT UNSIGNED NOT NULL DEFAULT 0;

-- companies (005)
ALTER TABLE `companies`
  MODIFY `credit_limit` BIGINT UNSIGNED NOT NULL DEFAULT 0;

-- products (031)
ALTER TABLE `products`
  MODIFY `base_price` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  MODIFY `cost_price` BIGINT UNSIGNED NULL DEFAULT NULL;

-- product_prices (039)
ALTER TABLE `product_prices`
  MODIFY `price` BIGINT UNSIGNED NOT NULL;

-- F-27: حذف سفارشی نباید تاریخچهٔ مالی را پاک کند — CASCADE → RESTRICT
ALTER TABLE `payment_verifications` DROP FOREIGN KEY `fk_pv_invoice`;
ALTER TABLE `payment_verifications`
  ADD CONSTRAINT `fk_pv_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT;

ALTER TABLE `payment_verifications` DROP FOREIGN KEY `fk_pv_submission`;
ALTER TABLE `payment_verifications`
  ADD CONSTRAINT `fk_pv_submission` FOREIGN KEY (`payment_submission_id`) REFERENCES `payment_submissions` (`id`) ON DELETE RESTRICT;
