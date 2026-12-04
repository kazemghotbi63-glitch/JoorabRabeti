  CREATE TABLE IF NOT EXISTS `story_highlights` (  
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,  
  `title` VARCHAR(120) NOT NULL,  
  `cover_image` VARCHAR(500) DEFAULT NULL,  
  `media_type` ENUM('image','video') NOT NULL DEFAULT 'image',  
  `media_path` VARCHAR(500) DEFAULT NULL,  
  `link_url` VARCHAR(500) DEFAULT NULL,  
  `sort_order` INT NOT NULL DEFAULT 0,  
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,  
  `starts_at` DATETIME DEFAULT NULL,  
  `ends_at` DATETIME DEFAULT NULL,  
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,  
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,  
  PRIMARY KEY (`id`),KEY `idx_story_schedule` (`is_active`, `sort_order`, `starts_at`, `ends_at`)  
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;