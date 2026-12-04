-- Rabeti Migration 073 — Customer refund destination choices
-- Additive only. Existing refund requests default to their historical Sheba route.
-- No customer, order, payment, invoice, or accounting records are deleted or rewritten.

ALTER TABLE `refund_requests`
  ADD COLUMN `refund_method` ENUM('sheba','card_to_card','cash')
    NOT NULL DEFAULT 'sheba' AFTER `bank_name`,
  ADD COLUMN `card_number` VARCHAR(30) DEFAULT NULL AFTER `refund_method`;

SELECT 'refund_requests' AS table_name,
       COUNT(*) AS rows_count,
       SUM(refund_method = 'sheba') AS legacy_sheba_defaulted
FROM refund_requests;
