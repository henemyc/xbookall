-- Dashboard hero slider banners (Super Admin) — phpMyAdmin fallback.
-- Preferred: Admin → System Update (migration 2026_09_25_000001_create_app_banners_tables.php)

CREATE TABLE IF NOT EXISTS `app_banners` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `type` ENUM('image','text') NOT NULL DEFAULT 'image',
  `image_path` VARCHAR(255) NULL,
  `title` VARCHAR(120) NULL,
  `subtitle` VARCHAR(255) NULL,
  `button_label` VARCHAR(40) NULL,
  `gradient` VARCHAR(40) NOT NULL DEFAULT 'fire',
  `icon` VARCHAR(60) NULL,
  `action_type` ENUM('none','route','url') NOT NULL DEFAULT 'none',
  `action_value` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `pinned` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  `frequency` ENUM('always','daily','once') NOT NULL DEFAULT 'always',
  `dismissible` TINYINT(1) NOT NULL DEFAULT 0,
  `starts_at` TIMESTAMP NULL,
  `ends_at` TIMESTAMP NULL,
  `targeting` JSON NULL,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `app_banners_active_idx` (`is_active`,`starts_at`,`ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `app_banner_stats` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `banner_id` BIGINT UNSIGNED NOT NULL,
  `day` DATE NOT NULL,
  `impressions` INT UNSIGNED NOT NULL DEFAULT 0,
  `taps` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `app_banner_stats_unique` (`banner_id`,`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_09_25_000001_create_app_banners_tables', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` m WHERE m.`migration` = '2026_09_25_000001_create_app_banners_tables');
