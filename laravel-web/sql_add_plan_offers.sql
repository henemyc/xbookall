-- Plan-level offers (bonus days). Safe to run more than once (IF NOT EXISTS).
ALTER TABLE `memberships`
  ADD COLUMN IF NOT EXISTS `offer_bonus_days` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `amount`,
  ADD COLUMN IF NOT EXISTS `offer_label` VARCHAR(60) NULL AFTER `offer_bonus_days`,
  ADD COLUMN IF NOT EXISTS `offer_from` DATE NULL AFTER `offer_label`,
  ADD COLUMN IF NOT EXISTS `offer_to` DATE NULL AFTER `offer_from`;

ALTER TABLE `trainee_details`
  ADD COLUMN IF NOT EXISTS `bonus_days_applied` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `membership_expiry_date`,
  ADD COLUMN IF NOT EXISTS `offer_label` VARCHAR(60) NULL AFTER `bonus_days_applied`;
