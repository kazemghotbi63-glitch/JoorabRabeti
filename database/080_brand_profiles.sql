-- Migration 080: editable brand landing pages for ROMEO, AYSEL and RAFAELLA
-- Run once on the production database before deploying this release.

CREATE TABLE IF NOT EXISTS brand_profiles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    brand_key VARCHAR(40) NOT NULL,
    slug VARCHAR(80) NOT NULL,
    name_fa VARCHAR(120) NOT NULL,
    name_en VARCHAR(120) NOT NULL,
    root_category_name VARCHAR(120) NOT NULL,
    tagline VARCHAR(255) NOT NULL DEFAULT '',
    intro_heading VARCHAR(255) NOT NULL DEFAULT '',
    intro_text TEXT NULL,
    story_heading VARCHAR(255) NOT NULL DEFAULT '',
    story_text MEDIUMTEXT NULL,
    hero_image VARCHAR(500) NULL,
    meta_title VARCHAR(255) NOT NULL DEFAULT '',
    meta_description VARCHAR(320) NOT NULL DEFAULT '',
    og_image VARCHAR(500) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_brand_profiles_key (brand_key),
    UNIQUE KEY uq_brand_profiles_slug (slug),
    KEY idx_brand_profiles_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brand_profile_aliases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    brand_profile_id BIGINT UNSIGNED NOT NULL,
    alias_value VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_brand_alias_value (alias_value),
    KEY idx_brand_alias_profile (brand_profile_id),
    CONSTRAINT fk_brand_alias_profile
        FOREIGN KEY (brand_profile_id) REFERENCES brand_profiles(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO brand_profiles
    (brand_key, slug, name_fa, name_en, root_category_name, tagline,
     intro_heading, intro_text, story_heading, story_text,
     meta_title, meta_description, is_active, sort_order)
VALUES
    ('romeo', 'romeo', 'رومئو', 'ROMEO', 'مردانه',
     'مجموعه جوراب‌های مردانه رومئو',
     'خرید عمده جوراب مردانه رومئو',
     'در این صفحه می‌توانید محصولات مردانه برند رومئو را بر اساس مدل و زیر‌دسته‌های موجود در فروشگاه رابطی بررسی کنید و سفارش عمده خود را ثبت کنید.',
     'با مجموعه رومئو آشنا شوید',
     'رومئو مجموعه محصولات جوراب مردانه فروشگاه رابطی است. در این صفحه، مدل‌های فعال این مجموعه در کنار دسته‌بندی‌های مرتبط نمایش داده می‌شوند تا انتخاب و بررسی محصولات برای خریداران عمده ساده‌تر باشد.',
     'خرید عمده جوراب مردانه رومئو (ROMEO) | رابطی',
     'مشاهده و خرید عمده جوراب مردانه رومئو (ROMEO) در مدل‌ها و زیر‌دسته‌های متنوع؛ بررسی محصولات فعال و ثبت سفارش از فروشگاه رابطی.',
     1, 1),
    ('aysel', 'aysel', 'آیسل', 'AYSEL', 'زنانه',
     'مجموعه جوراب‌های زنانه آیسل',
     'خرید عمده جوراب زنانه آیسل',
     'در این صفحه می‌توانید محصولات زنانه برند آیسل را بر اساس مدل و زیر‌دسته‌های موجود در فروشگاه رابطی بررسی کنید و سفارش عمده خود را ثبت کنید.',
     'با مجموعه آیسل آشنا شوید',
     'آیسل مجموعه محصولات جوراب زنانه فروشگاه رابطی است. در این صفحه، مدل‌های فعال این مجموعه در کنار دسته‌بندی‌های مرتبط نمایش داده می‌شوند تا انتخاب و بررسی محصولات برای خریداران عمده ساده‌تر باشد.',
     'خرید عمده جوراب زنانه آیسل (AYSEL) | رابطی',
     'مشاهده و خرید عمده جوراب زنانه آیسل (AYSEL) در مدل‌ها و زیر‌دسته‌های متنوع؛ بررسی محصولات فعال و ثبت سفارش از فروشگاه رابطی.',
     1, 2),
    ('rafaella', 'rafaella', 'رافائلا', 'RAFAELLA', 'بچگانه',
     'مجموعه جوراب‌های بچگانه رافائلا',
     'خرید عمده جوراب بچگانه رافائلا',
     'در این صفحه می‌توانید محصولات بچگانه برند رافائلا را بر اساس مدل و زیر‌دسته‌های موجود در فروشگاه رابطی بررسی کنید و سفارش عمده خود را ثبت کنید.',
     'با مجموعه رافائلا آشنا شوید',
     'رافائلا مجموعه محصولات جوراب بچگانه فروشگاه رابطی است. در این صفحه، مدل‌های فعال این مجموعه در کنار دسته‌بندی‌های مرتبط نمایش داده می‌شوند تا انتخاب و بررسی محصولات برای خریداران عمده ساده‌تر باشد.',
     'خرید عمده جوراب بچگانه رافائلا (RAFAELLA) | رابطی',
     'مشاهده و خرید عمده جوراب بچگانه رافائلا (RAFAELLA) در مدل‌ها و زیر‌دسته‌های متنوع؛ بررسی محصولات فعال و ثبت سفارش از فروشگاه رابطی.',
     1, 3)
ON DUPLICATE KEY UPDATE
    name_fa = VALUES(name_fa),
    name_en = VALUES(name_en),
    root_category_name = VALUES(root_category_name);

INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT id, 'Romeo' FROM brand_profiles WHERE brand_key = 'romeo';
INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT id, 'ROMEO' FROM brand_profiles WHERE brand_key = 'romeo';
INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT id, 'رومئو' FROM brand_profiles WHERE brand_key = 'romeo';

INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT id, 'Aysel' FROM brand_profiles WHERE brand_key = 'aysel';
INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT id, 'AYSEL' FROM brand_profiles WHERE brand_key = 'aysel';
INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT id, 'آیسل' FROM brand_profiles WHERE brand_key = 'aysel';

INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT id, 'Rafaella' FROM brand_profiles WHERE brand_key = 'rafaella';
INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT id, 'RAFAELLA' FROM brand_profiles WHERE brand_key = 'rafaella';
INSERT IGNORE INTO brand_profile_aliases (brand_profile_id, alias_value)
SELECT id, 'رافائلا' FROM brand_profiles WHERE brand_key = 'rafaella';
