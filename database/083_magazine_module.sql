-- Rabeti Migration 083 — Magazine module. Adds new tables only.
CREATE TABLE IF NOT EXISTS magazine_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 name VARCHAR(120) NOT NULL, slug VARCHAR(140) NOT NULL,
 description VARCHAR(500) NULL, sort_order INT NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_magazine_categories_slug(slug),
 KEY idx_magazine_categories_active_sort(is_active,sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS magazine_articles (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 category_id BIGINT UNSIGNED NULL,
 title VARCHAR(220) NOT NULL, slug VARCHAR(190) NOT NULL,
 excerpt VARCHAR(600) NULL, body_html MEDIUMTEXT NOT NULL,
 cover_image VARCHAR(500) NULL, cover_alt VARCHAR(220) NULL,
 author_name VARCHAR(120) NOT NULL DEFAULT 'تحریریه رابطی',
 status ENUM('draft','scheduled','published') NOT NULL DEFAULT 'draft',
 published_at DATETIME NULL, meta_title VARCHAR(255) NULL,
 meta_description VARCHAR(320) NULL, canonical_url VARCHAR(500) NULL,
 allow_index TINYINT(1) NOT NULL DEFAULT 1,
 view_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_by BIGINT UNSIGNED NULL, updated_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_magazine_articles_slug(slug),
 KEY idx_magazine_articles_public(status,published_at,id),
 KEY idx_magazine_articles_category(category_id,status,published_at),
 CONSTRAINT fk_magazine_articles_category FOREIGN KEY(category_id)
 REFERENCES magazine_categories(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS magazine_tags (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_magazine_tags_name(name),
 UNIQUE KEY uq_magazine_tags_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS magazine_article_tags (
 article_id BIGINT UNSIGNED NOT NULL, tag_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(article_id,tag_id), KEY idx_magazine_article_tags_tag(tag_id),
 CONSTRAINT fk_magazine_article_tags_article FOREIGN KEY(article_id)
 REFERENCES magazine_articles(id) ON DELETE CASCADE ON UPDATE CASCADE,
 CONSTRAINT fk_magazine_article_tags_tag FOREIGN KEY(tag_id)
 REFERENCES magazine_tags(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO magazine_categories(name,slug,description,sort_order,is_active) VALUES
('دنیای جوراب','socks','انواع جوراب، کاربردها، ساختار و انتخاب محصول',10,1),
('شناخت نخ و الیاف','yarn-fibers','شناخت نخ‌ها، الیاف و مواد اولیه صنعت جوراب',20,1),
('ماشین‌آلات و فناوری تولید','machinery','دستگاه‌های جوراب‌بافی، قطعات و فناوری تولید',30,1),
('آموزش تولید و راه‌اندازی کارگاه','workshop','آموزش راه‌اندازی، مدیریت و اقتصاد تولید جوراب',40,1),
('سلامت پا و جوراب مناسب','foot-health','آموزش عمومی سلامت پا و انتخاب جوراب مناسب',50,1),
('راهنمای خرید و نگهداری','buying-guide','راهنمای انتخاب، استفاده و نگهداری جوراب',60,1)
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),sort_order=VALUES(sort_order);
