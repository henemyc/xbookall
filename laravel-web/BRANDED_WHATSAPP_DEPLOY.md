# Per-branded-app WhatsApp sender — deploy steps (no SSH needed)

## What it does
Every WhatsApp call in the backend already passes the gym owner id (`$parentId`).
The service now asks: *is this owner linked to a Branded App with WhatsApp enabled?*

| Situation | Sender used |
|---|---|
| Normal gym | GymXBook number/token from `.env` (unchanged) |
| Gym linked to branded app, WhatsApp ON | Branded app's Phone Number ID; token = its own token if saved, else the `.env` token (same WABA); API version = its own or `.env`; template names = its own or `gymxbook_*` |
| Login OTP | Always GymXBook number **unless** "Also send login OTP from this number" is ticked |

Flutter app: **no change**. It just calls the same API.

## 1. Database (phpMyAdmin → SQL tab)
```sql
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
```
(If `to_name` already exists, remove that line.)

## 2. Upload these files (overwrite)
```
app/Services/WhatsAppService.php
app/Models/BrandedApp.php
app/Models/WhatsAppLog.php
app/Http/Controllers/Admin/BrandedAppController.php
routes/admin.php
resources/views/admin/branded_apps/form.blade.php
resources/views/admin/branded_apps/index.blade.php
database/migrations/2026_09_04_000001_add_whatsapp_to_branded_apps_table.php   (optional, for record)
```
Then open `https://yourdomain/clear-all.php`.
If the form still looks old: delete `storage/framework/views/*.php` and reload.

## 3. Configure Spartan (Admin → Branded Apps → Spartan → Edit)
Scroll to **WhatsApp — send from this gym's own number**:

**Option A – Spartan's number added to YOUR Meta WABA (simplest)**
1. Meta Business Suite → WhatsApp Manager → Phone numbers → *Add phone number* → verify Spartan's number.
2. Copy its **Phone Number ID** → paste in the form. Leave Access Token blank.
3. Templates: leave blank (your existing `gymxbook_*` templates belong to the WABA, so they work on every number in it).
4. Tick Enabled → Save → use **Send test** at the bottom.

**Option B – Spartan has a completely separate Meta Business / WABA**
1. In *their* Meta account create templates with the same body + same variables
   (welcome 3 vars, renew 4 vars, expiry 2 vars, otp 1 var + copy-code button).
2. Create a permanent System User token with `whatsapp_business_messaging` + `whatsapp_business_management`.
3. In the form: Phone Number ID, WABA ID, paste token (stored encrypted), API version (blank = v20.0),
   and their template names in the four boxes.
4. Enabled → Save → Send test.

## 4. Verify
- Send test from the edit page (welcome / renew / expiry).
- Add a member in the Spartan app → message arrives from Spartan's number.
- `whatsapp_logs.sender_phone_number_id` shows which number was used per message.
