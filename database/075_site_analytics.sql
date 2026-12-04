-- ============================================================
-- Rabeti Migration 075 — first-party site analytics
-- MySQL 8.0+ / MariaDB 10.5+
-- No existing business tables or historical rows are modified.
-- Run once with the Rabeti database selected.
-- ============================================================

CREATE TABLE IF NOT EXISTS site_analytics_daily (
    visit_date DATE NOT NULL,
    page_views BIGINT UNSIGNED NOT NULL DEFAULT 0,
    unique_visitors BIGINT UNSIGNED NOT NULL DEFAULT 0,
    product_views BIGINT UNSIGNED NOT NULL DEFAULT 0,
    category_views BIGINT UNSIGNED NOT NULL DEFAULT 0,
    cart_views BIGINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (visit_date)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_analytics_visitors (
    visit_date DATE NOT NULL,
    visitor_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL
        COMMENT 'SHA-256 of a random PHP session token; not a user or IP identifier',
    first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (visit_date, visitor_hash),
    KEY idx_site_analytics_visitor_seen (first_seen_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_analytics_pages_daily (
    visit_date DATE NOT NULL,
    page_path VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    page_views BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (visit_date, page_path),
    KEY idx_site_analytics_path_date (page_path, visit_date)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- Verification
SELECT 'site_analytics_daily' AS table_name, COUNT(*) AS rows_count
FROM site_analytics_daily
UNION ALL
SELECT 'site_analytics_visitors', COUNT(*)
FROM site_analytics_visitors
UNION ALL
SELECT 'site_analytics_pages_daily', COUNT(*)
FROM site_analytics_pages_daily;
