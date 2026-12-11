-- Migration 081: import every distinct legacy products.brand value into managed brand profiles.
-- Source audit: products.sql dump uploaded on 2026-12-06 (278 non-NULL brand values).
-- Existing ROMEO / AYSEL / RAFAELLA profile copy and SEO fields are intentionally preserved.
-- MariaDB 10.4+ compatible. Run after migration 080.

START TRANSACTION;

-- One row per normalized brand, with the most common root category inferred
-- from the existing product -> category -> parent-category hierarchy.
CREATE TEMPORARY TABLE tmp_product_brand_import (
    brand_key VARCHAR(40) NOT NULL PRIMARY KEY,
    name_en VARCHAR(120) NOT NULL,
    name_fa VARCHAR(120) NOT NULL,
    root_category_name VARCHAR(120) NOT NULL,
    product_count INT UNSIGNED NOT NULL,
    sort_order INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_product_brand_import
    (brand_key, name_en, name_fa, root_category_name, product_count, sort_order)
SELECT
    LOWER(REPLACE(TRIM(p.brand), ' ', '-')) AS brand_key,
    UPPER(TRIM(p.brand)) AS name_en,
    CASE UPPER(TRIM(p.brand))
        WHEN 'AYSEL' THEN 'آیسل'
        WHEN 'ROMEO' THEN 'رومئو'
        WHEN 'RAFAELLA' THEN 'رافائلا'
        WHEN 'POLO' THEN 'پولو'
        WHEN 'NIKE' THEN 'نایکی'
        WHEN 'ADIDAS' THEN 'آدیداس'
        WHEN 'JORDAN' THEN 'جردن'
        WHEN 'PUMA' THEN 'پوما'
        WHEN 'ALO' THEN 'آلو'
        WHEN 'NB' THEN 'NB'
        WHEN 'ON' THEN 'ON'
        WHEN 'OM' THEN 'OM'
        ELSE UPPER(TRIM(p.brand))
    END AS name_fa,
    COALESCE((
        SELECT COALESCE(pc.name, c.name)
        FROM products p2
        JOIN categories c ON c.id = p2.category_id
        LEFT JOIN categories pc ON pc.id = c.parent_id
        WHERE LOWER(TRIM(p2.brand)) = LOWER(TRIM(p.brand))
        GROUP BY COALESCE(pc.name, c.name)
        ORDER BY COUNT(*) DESC, COALESCE(pc.name, c.name) ASC
        LIMIT 1
    ), 'متفرقه') AS root_category_name,
    COUNT(*) AS product_count,
    10 + DENSE_RANK() OVER (ORDER BY UPPER(TRIM(p.brand))) AS sort_order
FROM products p
WHERE p.brand IS NOT NULL AND TRIM(p.brand) <> ''
GROUP BY LOWER(REPLACE(TRIM(p.brand), ' ', '-')), UPPER(TRIM(p.brand));

-- Add missing profiles. Existing editorial brand pages remain untouched.
INSERT INTO brand_profiles
    (brand_key, slug, name_fa, name_en, root_category_name, tagline,
     intro_heading, intro_text, story_heading, story_text,
     meta_title, meta_description, is_active, sort_order)
SELECT
    t.brand_key,
    t.brand_key,
    t.name_fa,
    t.name_en,
    t.root_category_name,
    CONCAT('مجموعه محصولات ', t.name_fa),
    CONCAT('خرید عمده جوراب ', t.name_fa),
    CONCAT('مشاهده محصولات برند ', t.name_fa, ' در فروشگاه رابطی و بررسی مدل‌های موجود برای سفارش عمده.'),
    CONCAT('با برند ', t.name_fa, ' آشنا شوید'),
    CONCAT('در این صفحه محصولات ثبت‌شده با برند ', t.name_fa, ' از کاتالوگ رابطی گردآوری شده‌اند.'),
    CONCAT('خرید عمده جوراب ', t.name_fa, ' | رابطی'),
    CONCAT('مشاهده محصولات برند ', t.name_fa, ' و ثبت سفارش عمده از فروشگاه رابطی.'),
    1,
    t.sort_order
FROM tmp_product_brand_import t
LEFT JOIN brand_profiles bp
    ON LOWER(bp.brand_key) = LOWER(t.brand_key)
    OR LOWER(bp.name_en) = LOWER(t.name_en)
WHERE bp.id IS NULL;

-- Add exact historical values from products.brand as aliases, so existing
-- products continue to resolve even when capitalization differs.
INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT DISTINCT bp.id, TRIM(p.brand)
FROM products p
JOIN brand_profiles bp
    ON LOWER(TRIM(bp.name_en)) = LOWER(TRIM(p.brand))
WHERE p.brand IS NOT NULL AND TRIM(p.brand) <> '';

-- Add canonical profile names as aliases. The table's case-insensitive unique
-- key safely ignores case-only duplicates (e.g. Polo / POLO).
INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT bp.id, bp.name_en
FROM brand_profiles bp
JOIN tmp_product_brand_import t
  ON LOWER(bp.name_en) = LOWER(t.name_en);

-- Verification summary: expected counts are derived from the live products table.
SELECT
    bp.brand_key,
    bp.name_en,
    bp.name_fa,
    bp.root_category_name,
    COUNT(p.id) AS linked_products,
    COUNT(DISTINCT p.brand) AS historical_spellings
FROM brand_profiles bp
LEFT JOIN products p
    ON LOWER(TRIM(p.brand)) = LOWER(TRIM(bp.name_en))
GROUP BY bp.id, bp.brand_key, bp.name_en, bp.name_fa, bp.root_category_name
ORDER BY bp.sort_order, bp.name_en;

DROP TEMPORARY TABLE tmp_product_brand_import;
COMMIT;
