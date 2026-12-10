# Enquiry / Lead Management module — deploy guide

Available on **all plans** (no feature-flag key registered → always enabled).
Staff access is controlled by the new permission group **Enquiries** (view / create / edit / delete)
in Staff Roles — gym owners always have full access.

---

## 1. Database (phpMyAdmin → SQL tab)

```sql
CREATE TABLE `enquiries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `email` VARCHAR(150) NULL,
  `gender` ENUM('male','female','other') NULL,
  `age` SMALLINT UNSIGNED NULL,
  `address` VARCHAR(255) NULL,
  `source` VARCHAR(40) NOT NULL DEFAULT 'walk_in',
  `referred_by` VARCHAR(150) NULL,
  `interested_plan_id` BIGINT UNSIGNED NULL,
  `goal` VARCHAR(255) NULL,
  `budget` DECIMAL(10,2) NULL,
  `expected_join_date` DATE NULL,
  `preferred_time` VARCHAR(40) NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'new',
  `priority` VARCHAR(10) NOT NULL DEFAULT 'warm',
  `next_follow_up_at` TIMESTAMP NULL,
  `last_contacted_at` TIMESTAMP NULL,
  `followup_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `trial_start` DATE NULL,
  `trial_end` DATE NULL,
  `lost_reason` VARCHAR(60) NULL,
  `notes` TEXT NULL,
  `assigned_to` BIGINT UNSIGNED NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `converted_member_id` BIGINT UNSIGNED NULL,
  `converted_at` TIMESTAMP NULL,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  `deleted_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `enquiries_parent_id_index` (`parent_id`),
  KEY `enquiries_status_index` (`status`),
  KEY `enquiries_next_follow_up_at_index` (`next_follow_up_at`),
  KEY `enquiries_assigned_to_index` (`assigned_to`),
  KEY `enquiries_converted_member_id_index` (`converted_member_id`),
  KEY `enquiries_parent_id_status_index` (`parent_id`,`status`),
  KEY `enquiries_parent_id_next_follow_up_at_index` (`parent_id`,`next_follow_up_at`),
  KEY `enquiries_parent_id_phone_index` (`parent_id`,`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enquiry_followups` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enquiry_id` BIGINT UNSIGNED NOT NULL,
  `parent_id` BIGINT UNSIGNED NOT NULL,
  `type` VARCHAR(20) NOT NULL DEFAULT 'call',
  `outcome` VARCHAR(30) NULL,
  `remark` TEXT NULL,
  `next_follow_up_at` TIMESTAMP NULL,
  `status_after` VARCHAR(30) NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `enquiry_followups_enquiry_id_index` (`enquiry_id`),
  KEY `enquiry_followups_parent_id_index` (`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Optional: record the migration so System Update doesn't list it as pending
INSERT INTO `migrations` (`migration`, `batch`)
VALUES ('2026_09_05_000001_create_enquiries_tables', (SELECT COALESCE(MAX(b.batch),0)+1 FROM (SELECT batch FROM migrations) b));
```

(Alternatively: upload the migration file and press **Run update** in Super Admin → System Update.)

---

## 2. Upload these files

```
NEW
app/Models/Enquiry.php
app/Models/EnquiryFollowup.php
app/Services/EnquiryService.php
app/Http/Controllers/EnquiryController.php                       (mobile API)
app/Http/Controllers/Panel/PanelEnquiryController.php            (web panel)
app/Console/Commands/EnquiryFollowupReminder.php
database/migrations/2026_09_05_000001_create_enquiries_tables.php
resources/views/panel/enquiries/index.blade.php
resources/views/panel/enquiries/show.blade.php
resources/views/panel/enquiries/board.blade.php
resources/views/panel/enquiries/_table.blade.php
resources/views/panel/enquiries/_pagination.blade.php
resources/views/panel/enquiries/_add_modal.blade.php
resources/views/panel/enquiries/_can.blade.php

MODIFIED
routes/api.php                                   (+14 enquiry routes)
routes/panel.php                                 (+11 enquiry routes)
routes/console.php                               (daily 09:00 reminder)
app/Models/StaffRole.php                         (Enquiries permission group)
app/Http/Controllers/MemberController.php        (auto-close lead when member added via app)
app/Http/Controllers/Panel/PanelMemberController.php  (convert flow + auto-close)
app/Http/Controllers/Panel/PanelAuthController.php    (dashboard enquiry stats)
resources/views/panel/dashboard.blade.php        (enquiry tiles)
resources/views/panel/layouts/app.blade.php      (sidebar link + due badge)
```

Then open `/clear-all.php`. If the sidebar link doesn't appear, delete `storage/framework/views/*.php`.

---

## 3. What gym owners get (web panel)

| Page | Purpose |
|---|---|
| **Enquiries** (list) | Tiles: open / overdue / due today / hot / on trial / conversion %. Filters: search, status, follow-up due, source, priority, assignee. Live AJAX table, bulk assign / move / delete, WhatsApp & call buttons per row. |
| **Board** (kanban) | Columns New → Contacted → Follow-up → Trial → Negotiation. Drag a card to change stage; drop on "Lost" to close with reason. |
| **Enquiry detail** | Pipeline progress bar · overdue banner · **Log follow-up** (type, outcome, next date with +1d/+3d/+1w, remark; status auto-moves from outcome) · full timeline · details/edit · assign · quick-move buttons · **Convert to member**. |
| **Convert to member** | One modal: plan (pre-selected from interest), start date, reg fee, discount, paid, method. Creates the member through the existing member-store (invoice, WhatsApp welcome, limits all apply), marks the enquiry Converted and links member id. |
| **Dashboard** | Enquiry tile strip with overdue / due today / open / hot / trial / conversion. |
| **Sidebar** | "Enquiries" with a red badge = follow-ups due today + overdue. |
| **Push reminder** | 09:00 daily: gym gets "N due today, M overdue"; each assigned staff gets their own list (requires scheduler cron; optional). |

Smart behaviours:
- Duplicate protection: an open enquiry with the same phone can't be added twice; if the phone already belongs to a member, a note is attached.
- Adding a member directly (app or panel) with a phone that matches an open enquiry **auto-converts** that enquiry — leads never stay open by mistake.
- First non-note follow-up on a *New* lead → *Contacted* automatically; "Trial booked" → Trial (with dates); "Negotiating" → Negotiation; "Not interested" → Lost.
- Lost leads can be reopened; the whole history is kept.
- All actions are written to the activity log (module `enquiries`).

---

## 4. Mobile API (for the Flutter screens) — all under `/api/v1`, Bearer auth

| Method | Path | Notes |
|---|---|---|
| GET | `/enquiries` | `?status=open|new|…|all&due=today|overdue|upcoming|none&source=&priority=&assigned_to=&search=&sort=followup|recent|name&page=&per_page=` |
| GET | `/enquiries/stats` | tiles |
| GET | `/enquiries/meta` | `catalog` (statuses/sources/priorities/lost_reasons/followup_types/outcomes), `plans`, `staff` — build all dropdowns from this |
| POST | `/enquiries` | name, phone (required) + any of email, gender, age, address, source, referred_by, interested_plan_id, goal, budget, expected_join_date, preferred_time, priority, next_follow_up_at, assigned_to, notes |
| GET | `/enquiries/{id}` | enquiry + followups + `whatsapp_link` + `call_link` |
| PUT | `/enquiries/{id}` | same fields as create |
| DELETE | `/enquiries/{id}` | |
| POST | `/enquiries/{id}/followups` | type (call/whatsapp/visit/email/note), outcome, remark, next_follow_up_at, status?, lost_reason?, trial_start?, trial_end? |
| POST | `/enquiries/{id}/status` | status, lost_reason?, trial_start?, trial_end? |
| POST | `/enquiries/{id}/assign` | assigned_to (null to unassign) |
| GET | `/enquiries/{id}/convert` | `prefill` object → open the existing Add-Member screen prefilled |
| POST | `/enquiries/{id}/convert` | same body as `POST /members`; anything missing is taken from the enquiry. Returns the normal member-created response + `enquiry` |
| POST | `/enquiries/{id}/converted` | `member_id` — if the app created the member itself |

Every enquiry JSON includes `status_label`, `is_overdue`, `days_in_pipeline`, `interested_plan {id,title,amount}`, `assignee {id,name}`.

Suggested Flutter screens (3): Enquiry list (tabs Open / Due / All, tiles, search), Enquiry form (add/edit), Enquiry detail (timeline + follow-up sheet + convert button that opens the Add-Member screen with `prefill`). Push payload `type: enquiry_followups` → route to the list with `due=today`.
