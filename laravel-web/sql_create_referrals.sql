-- ============================================================
--  Refer & Earn (Gym -> Gym)  — OPTIONAL manual fallback for phpMyAdmin.
--  Preferred: Admin → System Update (runs migration
--  2026_09_24_000001_create_referrals_tables.php). Both are idempotent;
--  running both is harmless.
-- ============================================================

-- 1) Columns on users (MySQL 8 / MariaDB 10.2+ support IF NOT EXISTS)
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `referral_code` VARCHAR(16) NULL AFTER `acquisition_detail`,
  ADD COLUMN IF NOT EXISTS `referred_by_user_id` BIGINT UNSIGNED NULL AFTER `referral_code`,
  ADD COLUMN IF NOT EXISTS `pending_credit_days` INT NOT NULL DEFAULT 0 AFTER `referred_by_user_id`;

ALTER TABLE `users` ADD UNIQUE INDEX IF NOT EXISTS `users_referral_code_unique` (`referral_code`);
ALTER TABLE `users` ADD INDEX IF NOT EXISTS `users_referred_by_user_id_index` (`referred_by_user_id`);

-- Mark the migration as applied so System Update doesn't try to re-run it
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_09_24_000001_create_referrals_tables', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` m WHERE m.`migration` = '2026_09_24_000001_create_referrals_tables');

-- 2) Referral records (one per referred gym)
CREATE TABLE IF NOT EXISTS `referrals` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `referrer_user_id` BIGINT UNSIGNED NOT NULL,
  `referred_user_id` BIGINT UNSIGNED NOT NULL,
  `code_used` VARCHAR(16) NULL,
  `status` ENUM('pending','rewarded','revoked') NOT NULL DEFAULT 'pending',
  `referrer_tier_code` VARCHAR(32) NULL,
  `purchased_tier_code` VARCHAR(32) NULL,
  `billing_cycle` VARCHAR(32) NULL,
  `duration_months` INT NULL,
  `base_days` INT NOT NULL DEFAULT 0,
  `multiplier` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  `reward_days` INT NOT NULL DEFAULT 0,
  `applied_immediately` TINYINT(1) NOT NULL DEFAULT 1,
  `referred_bonus_days` INT NOT NULL DEFAULT 0,
  `subscription_order_id` BIGINT UNSIGNED NULL,
  `rewarded_at` TIMESTAMP NULL,
  `revoked_at` TIMESTAMP NULL,
  `notes` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `referrals_referred_unique` (`referred_user_id`),
  KEY `referrals_referrer_idx` (`referrer_user_id`),
  KEY `referrals_status_idx` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Reward matrix: days the REFERRER gets, by referrer tier x purchased tier
CREATE TABLE IF NOT EXISTS `referral_rewards` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `referrer_tier_code` VARCHAR(32) NOT NULL,
  `referred_tier_code` VARCHAR(32) NOT NULL,
  `days` INT NOT NULL DEFAULT 30,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `referral_rewards_pair_unique` (`referrer_tier_code`, `referred_tier_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default matrix for bronze / silver / gold (edit later from Super Admin -> Refer & Earn)
INSERT IGNORE INTO `referral_rewards` (`referrer_tier_code`,`referred_tier_code`,`days`,`created_at`,`updated_at`) VALUES
 ('bronze','bronze',30,NOW(),NOW()), ('bronze','silver',30,NOW(),NOW()), ('bronze','gold',30,NOW(),NOW()),
 ('silver','bronze',20,NOW(),NOW()), ('silver','silver',30,NOW(),NOW()), ('silver','gold',30,NOW(),NOW()),
 ('gold','bronze',15,NOW(),NOW()),   ('gold','silver',20,NOW(),NOW()),   ('gold','gold',30,NOW(),NOW());

-- 4) Global settings (parent_id = 1 = super admin). Same `settings` table you already use.
INSERT INTO `settings` (`name`,`value`,`parent_id`,`created_at`,`updated_at`) VALUES
 ('referral_enabled','1',1,NOW(),NOW()),
 ('referral_yearly_multiplier','2',1,NOW(),NOW()),
 ('referral_referred_bonus_days','7',1,NOW(),NOW()),
 ('referral_max_days_per_year','365',1,NOW(),NOW()),
 ('referral_share_text','Hey! I manage my gym with GymXBook – members, payments, WhatsApp reminders, everything in one app. Sign up with my code {code} and we both get free days: {link}',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE `value` = `value`;

-- 5) Backfill codes for existing gym owners is done automatically the first time
--    each owner opens Refer & Earn (ReferralService::codeFor). Nothing to run here.
