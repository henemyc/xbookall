# Subscription payment links now expire after 24 hours

## Behaviour
- Every payment link created from the app gets `expires_at = now + 24h` and the gateway is
  told the same (Cashfree `link_expiry_time`, Razorpay `expire_by`, Instamojo `expires_at`;
  PayU & PhonePe enforced on our side).
- If the user comes back within 24h for the same plan, the existing link is reused
  (as long as ≥30 min of life remain), otherwise a fresh link is created and the old ones are closed.
- Unpaid links past 24h are marked `EXPIRED` automatically:
  - when the app calls create/verify,
  - when the gym panel / admin gym page lists orders,
  - hourly by `payments:expire-links` if the scheduler cron runs.
- `verify` on an expired link still asks the gateway one last time — if it was really paid,
  the subscription is activated; otherwise status `EXPIRED` is returned.
- Flutter app: no change needed.

## 1. phpMyAdmin → SQL
```sql
ALTER TABLE `subscription_orders`
  ADD COLUMN `expires_at` TIMESTAMP NULL DEFAULT NULL AFTER `link_url`,
  ADD INDEX `subscription_orders_status_expires_at_index` (`status`, `expires_at`);

-- close old unpaid links (older than 24h)
UPDATE `subscription_orders`
   SET `status` = 'EXPIRED', `gateway_status` = 'EXPIRED'
 WHERE `status` IN ('CREATED','ACTIVE') AND `created_at` < (NOW() - INTERVAL 24 HOUR);

-- give currently open links an explicit expiry
UPDATE `subscription_orders`
   SET `expires_at` = DATE_ADD(`created_at`, INTERVAL 24 HOUR)
 WHERE `status` IN ('CREATED','ACTIVE') AND `expires_at` IS NULL;
```

## 2. Upload
```
app/Models/SubscriptionOrder.php
app/Http/Controllers/SubscriptionController.php
app/Http/Controllers/Panel/PanelSubscriptionController.php
app/Http/Controllers/Admin/GymController.php
app/Console/Commands/ExpirePaymentLinks.php            (new)
routes/console.php
database/migrations/2026_09_04_000002_add_expires_at_to_subscription_orders_table.php  (record only)
```
Then open `/clear-all.php`.

## 3. Optional cron (cPanel → Cron Jobs), if not already present
```
* * * * * /usr/local/bin/php /home/USER/path-to-laravel/artisan schedule:run >/dev/null 2>&1
```
Not required — expiry also happens lazily without cron.

To change the window later, edit `SubscriptionOrder::LINK_TTL_HOURS`.
