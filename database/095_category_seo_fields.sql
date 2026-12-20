-- SEO metadata and editorial introduction for indexable category landing pages.
-- Run once before deploying the category SEO application changes.

ALTER TABLE categories
    ADD COLUMN meta_title VARCHAR(200) NULL AFTER name,
    ADD COLUMN meta_description VARCHAR(320) NULL AFTER meta_title,
    ADD COLUMN seo_intro MEDIUMTEXT NULL AFTER meta_description;
