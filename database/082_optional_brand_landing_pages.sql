-- Migration 082: make brand landing pages optional.
-- Run after 080 and 081. Existing brands with a slug retain their public pages.
-- MySQL 8.0.46 / MariaDB compatible.

ALTER TABLE brand_profiles
    MODIFY COLUMN slug VARCHAR(80) NULL,
    ADD COLUMN has_landing_page TINYINT(1) NOT NULL DEFAULT 0
        AFTER root_category_name;

-- Preserve all existing published brand pages.
UPDATE brand_profiles
SET has_landing_page = CASE
    WHEN slug IS NOT NULL AND TRIM(slug) <> '' THEN 1
    ELSE 0
END;

-- Slugs are meaningful only for landing pages. Clear accidental blank strings.
UPDATE brand_profiles
SET slug = NULL
WHERE has_landing_page = 0 AND (slug IS NULL OR TRIM(slug) = '');

-- Verification
SELECT id, brand_key, name_en, has_landing_page, slug, is_active
FROM brand_profiles
ORDER BY sort_order, id;
