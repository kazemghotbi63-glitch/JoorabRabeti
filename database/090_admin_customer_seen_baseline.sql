-- Baseline for the admin new-customer seen counter.
-- Existing customers are considered seen at migration time; subsequent signups
-- remain unread until an administrator explicitly marks them as seen.
INSERT INTO settings (`key`, `value`)
VALUES ('admin.customers_last_seen_at', NOW())
ON DUPLICATE KEY UPDATE `key` = VALUES(`key`);
