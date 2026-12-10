# GymXBook 1.2.75 (build 15) — Release Notes

_Release date: September 2026 · Android (Play Store) & iOS (App Store) · Web panel updated alongside_

---

## 🏪 Play Store / App Store — "What's new" (short)

```
• New Reports tab — pick Compact, Tiles, Focus or Classic layout from Settings
• See renewals at a glance: expiring in 1–7 days, 8–14 days and expired, with one-tap WhatsApp reminder
• Renew membership now supports ₹/% discount and split payments (Cash + UPI + Card + Online)
• Fixed: half-yearly plans were given a 12-month expiry
• Smoother dashboard, Rate Us opens the right store, and many small fixes
```

(≤500 characters — ready to paste.)

---

## 🇮🇳 Hindi version (Play Store)

```
• नया Reports टैब — Settings से Compact, Tiles, Focus या Classic लेआउट चुनें
• 1–7 दिन, 8–14 दिन में expire होने वाले और expired members एक नज़र में, WhatsApp reminder एक टैप में
• Renew में अब ₹/% discount और split payment (Cash + UPI + Card + Online)
• Fix: Half-yearly plan की expiry 12 महीने बन रही थी
• Dashboard और कई छोटे सुधार
```

---

## Full changelog

### 📊 Reports — redesigned, 4 layouts
- **Settings → Appearance → Reports layout**: Classic (original page), **Compact** (default), **Tiles**, **Focus**. Choice is saved on the device.
- Every layout shows: this-month collection, due collection, new members this month, expiring **1–7 days**, expiring **8–14 days** (new), expired, active / frozen / left, expense, plan distribution.
- Member rows show plan, expiry date, "in 3 d / 5 d ago" chip and a **WhatsApp reminder** button with a pre-filled message.
- Attendance calendar and charts are kept in a collapsible "Attendance & charts" card.
- Classic layout also gained the "Expiring in 8–14 Days" section.
- Server: expiring/expired lists no longer include members marked *Left*.

### 💳 Renew membership — same payment UI as Add Member
- Discount can be entered as **₹ or %** (toggle inside the field, live "10% of ₹6000 = ₹600" helper).
- **Cash / UPI / Split** chips. Split allows 2–4 parts, each a different method (Cash, UPI, Card, Online); "Full" shortcut for single mode.
- Each split part is stored as its own payment line on the invoice.

### 🐛 Half-yearly plan expiry (bug fix)
- Adding or renewing a member on a **half-yearly** plan produced a 12-month expiry (app, web panel and Super Admin). Fixed everywhere; the server now accepts "half-yearly", "half yearly", "6", "6 months" etc.
- Month arithmetic no longer overflows (31 Aug + 6 months → 28 Feb, not 3 Mar).
- Super Admin → **Expiry Repair**: lists already-affected members with stored vs correct expiry and fixes them in one click (shows gym name, not owner name).

### 🧾 Forms
- DOB, Start Date and Expiry Date fields no longer wrap onto two lines (Add Member, Renew, Freeze).

### 🏠 Dashboard & subscription
- Quick actions: icon in a white card with the label below.
- Only one banner at a time — the renew banner replaces the greeting hero when the plan needs attention.
- Expired paid plan now lands in a **read-only mode** (3-day grace → 30-day read-only → locked) instead of a hard wall; plan-paused messaging uses a bottom sheet (Android toasts were truncating).
- Checkout bottom sheet after **Renew now**; swipe carousel is the single paywall.

### 🎁 Guided trial
- New 5-step trial checklist: Create first plan (+1 day), Add 15 members (+4), Renew a member (+2), First check-in (+2), Open the app 7 days (+2) — up to 21 trial days.
- Trial completion offer (default 30 % off the 12-month plan) is editable from Super Admin → Settings.
- Super Admin → Trial Funnel updated for the new steps.

### ⭐ Misc
- **Rate Us** opens the App Store on iOS and the Play Store on Android.
- Fewer 500 errors on busy shared hosting: automatic retry on "too many connections" (MySQL 1040), schema cache, WhatsApp-log table repair.
- Various copy, spacing and dark-mode polish.

---

## Deployment checklist (internal)

**Web (upload → `/clear-all.php` → Super Admin → System Update for migrations)**
- `app/Support/PlanExpiry.php`
- `app/Http/Controllers/MemberController.php` (renew split payments)
- `app/Http/Controllers/ReportController.php`
- `app/Http/Controllers/SubscriptionController.php`, `Panel/PanelSubscriptionController.php`, `Admin/GymController.php`
- `app/Http/Controllers/Admin/ExpiryRepairController.php` (new) + `resources/views/admin/expiry-repair/index.blade.php` (new)
- `routes/admin.php`, `resources/views/admin/layouts/app.blade.php`
- `resources/views/panel/members/index.blade.php`, `resources/views/admin/gyms/show.blade.php`
- Trial batch: `app/Services/TrialService.php`, `AuthController.php`, `Admin/AdminSettingsController.php`, `Admin/TrialFunnelController.php`, `admin/settings/index.blade.php`, migration `2026_11_25_000001_create_app_open_days.php`
- Stability batch: `app/Http/Middleware/RetryOnDatabaseBusy.php`, migration `2026_11_24_000001_repair_whatsapp_logs_columns.php`, `bootstrap/app.php`

**App**
- `pubspec.yaml` → `1.2.75+15`; Super Admin → Settings → `app_version` / `ios_app_version` = `1.2.75`
- Build: `flutter clean && flutter pub get && flutter build appbundle --android-skip-build-dependency-validation`
- Deploy web **before** publishing the app (new app sends `payments[]` on renew and reads `expiring_8_14days`).
