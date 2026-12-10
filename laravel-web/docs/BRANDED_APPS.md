# Custom Branded (White-Label) Apps — separate app-update config

## Problem
All Flutter builds share one backend. Changing **Settings → App & Updates → Latest
Version** to e.g. `1.2.5` made *every* app — including custom branded builds like
`com.spartangymcc.app` — show an "Update available" prompt pointing to the GymXBook link.

## Solution
Super Admin → **Branded Apps** (sidebar). Add one row per branded build:

| Field | Meaning |
|---|---|
| Package Name | Android `applicationId` (e.g. `com.spartangymcc.app`) — must match exactly |
| Latest Version | Version this branded app should be on |
| Download Link | Play Store / APK link for **that** app |
| Force update | Non-dismissible update sheet for that app only |
| Active | If off (or row deleted) the package falls back to default settings |

## Two ways a request is recognised as "branded"

`GET /api/v1/app-update` resolves the branded app in this order:

1. **Package name** (new builds) — `package_name` query param or `X-App-Package` header.
2. **Linked gym** (already delivered builds, **no rebuild needed**) — the Flutter client
   always attaches its Sanctum bearer token, even on this public route. The backend
   resolves the user from the token, finds the gym owner, and reads
   `users.branded_app_id`. Set it in **Super Admin → Gyms → (gym) → Custom Branded App**.

If either matches an **active** branded app, its version/link/message is returned and
the default settings are ignored. Otherwise → default GymXBook settings.

Response includes `"branded": true|false` for debugging.

### For Spartan Gym today (no app rebuild)
1. Deploy backend + run migrations.
2. Branded Apps → Add `Spartan Gym` / `com.spartangymcc.app` with their current version (e.g. `1.0.0`).
3. Gyms → Spartan Gym → Custom Branded App → select it → Save.
4. Now bumping the default version to 1.2.5 will not prompt Spartan's owner/staff.

Limitation of the linked-gym method: the update check that runs *before login*
(no token) can only fall back to default — but in this app `_checkForceUpdate()` runs
inside `MainShell`, i.e. after login, so this is fine.

## Flutter side (optional, for future builds)
`lib/core/api/api_client.dart`:
```dart
static const String appPackageName = 'com.gymxbook.app'; // change per branded build
```
The client sends it as `X-App-Package` header on every request and as `package_name`
on the update check. In each branded build, set this constant to the same value as
`applicationId` in `android/app/build.gradle`.

> Older branded builds that don't send a package name will still receive the
> default config. Ship the branded app once with this change; after that all its
> updates are controlled from **Branded Apps**.

## DB
`php artisan migrate` (creates `branded_apps`) or import `sql_create_branded_apps.sql`.
