-- Custom branded (white-label) apps that share this backend but need their
-- own app-update version / download link. Run if you cannot use `php artisan migrate`.
CREATE TABLE IF NOT EXISTS `branded_apps` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `package_name` VARCHAR(191) NOT NULL,
  `app_version` VARCHAR(30) NOT NULL DEFAULT '1.0.0',
  `download_url` VARCHAR(500) NULL,
  `force_update` TINYINT(1) NOT NULL DEFAULT 0,
  `update_message` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branded_apps_package_name_unique` (`package_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Link gym owners (users.type = 'admin') to the branded app they use.
-- Needed so ALREADY DELIVERED branded apps (which do not send a package name)
-- still get the branded update config based on the logged-in gym owner.
ALTER TABLE `users` ADD COLUMN `branded_app_id` BIGINT UNSIGNED NULL AFTER `parent_id`;
ALTER TABLE `users` ADD INDEX `users_branded_app_id_index` (`branded_app_id`);

-- Per-branded-app WhatsApp Cloud API sender (own number / own WABA).
ALTER TABLE `branded_apps`
  ADD COLUMN `whatsapp_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `notes`,
  ADD COLUMN `whatsapp_phone_number_id` VARCHAR(64) NULL AFTER `whatsapp_enabled`,
  ADD COLUMN `whatsapp_display_number` VARCHAR(32) NULL AFTER `whatsapp_phone_number_id`,
  ADD COLUMN `whatsapp_waba_id` VARCHAR(64) NULL AFTER `whatsapp_display_number`,
  ADD COLUMN `whatsapp_access_token` TEXT NULL AFTER `whatsapp_waba_id`,
  ADD COLUMN `whatsapp_api_version` VARCHAR(16) NULL AFTER `whatsapp_access_token`,
  ADD COLUMN `whatsapp_templates` TEXT NULL AFTER `whatsapp_api_version`,
  ADD COLUMN `whatsapp_otp_from_branded` TINYINT(1) NOT NULL DEFAULT 0 AFTER `whatsapp_templates`;

ALTER TABLE `whatsapp_logs`
  ADD COLUMN `sender_phone_number_id` VARCHAR(64) NULL AFTER `parent_id`,
  ADD COLUMN `to_name` VARCHAR(120) NULL AFTER `to_number`;

-- Example:
-- INSERT INTO branded_apps (name, package_name, app_version, download_url, force_update, update_message, is_active, created_at, updated_at)
-- VALUES ('Spartan Gym', 'com.spartangymcc.app', '1.0.0', 'https://example.com/spartan.apk', 0, 'A new version of Spartan Gym app is available.', 1, NOW(), NOW());
