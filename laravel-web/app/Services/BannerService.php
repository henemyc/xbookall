<?php

namespace App\Services;

use App\Models\AppBanner;
use App\Models\BrandedApp;
use App\Models\Setting;
use App\Models\SubscriptionTier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Picks the dashboard slider banners for a gym owner.
 *
 * Targeting JSON (all groups are AND-ed; values inside a group are OR-ed; empty = any):
 * {
 *   "tiers":        ["trial","bronze","silver","gold","expired"],
 *   "expiring_within_days": 7,        // subscription ends within N days (paid gyms)
 *   "trial_day_from": 3, "trial_day_to": 7,
 *   "gym_age_min_days": 0, "gym_age_max_days": 30,
 *   "branded_apps":  ["default", 2, 5],   // "default" = plain GymXBook build
 *   "cities":        ["Lucknow","Kanpur"],
 *   "include_gyms":  [12, 34],            // if set: ONLY these gyms
 *   "exclude_gyms":  [56],
 *   "roles":         ["owner","staff"],
 *   "platforms":     ["android","ios"],   // empty = both (from X-App-OS header)
 *   "min_app_version": "1.2.6"
 * }
 */
class BannerService
{
    public const MAX_SLIDES = 5;

    public function ready(): bool
    {
        return Schema::hasTable('app_banners');
    }

    /** Context for the current request/user, so both API + admin preview share the logic. */
    public function contextFor(User $owner, ?User $actor = null, ?string $package = null, ?string $appVersion = null, ?string $os = null): array
    {
        $now = Carbon::now('Asia/Kolkata');
        $tier = $this->tierOf($owner);
        $ends = $owner->subscription_ends_at ?: $owner->subscription_expire_date;
        $endsAt = $ends ? Carbon::parse($ends)->endOfDay() : null;
        $daysLeft = $endsAt ? (int) $now->copy()->startOfDay()->diffInDays($endsAt->copy()->startOfDay(), false) : null;

        $branded = null;
        try { $branded = BrandedApp::resolve($package, $owner); } catch (\Throwable $e) {}

        $trialDay = null;
        if ($tier === 'trial' && $owner->created_at) {
            $trialDay = (int) Carbon::parse($owner->created_at)->startOfDay()->diffInDays($now->copy()->startOfDay()) + 1;
        }

        return [
            'owner_id'     => (int) $owner->id,
            'tier'         => $tier,                            // trial|bronze|silver|gold|expired
            'days_left'    => $daysLeft,
            'trial_day'    => $trialDay,
            'gym_age_days' => $owner->created_at ? (int) Carbon::parse($owner->created_at)->diffInDays($now) : 0,
            'branded_app'  => $branded ? (int) $branded->id : 'default',
            'city'         => mb_strtolower(trim((string) Setting::getValue('company_city', $owner->id, ''))),
            'role'         => ($actor && $actor->id !== $owner->id) ? 'staff' : 'owner',
            'app_version'  => $appVersion ?: (string) ($owner->last_app_version ?? ''),
            // android|ios|'' (unknown, e.g. admin preview or old app builds → treated as android)
            'os'           => in_array(strtolower((string) $os), ['android', 'ios'], true) ? strtolower((string) $os) : 'android',
        ];
    }

    /** Banners for the app (already ordered, capped, serialised). */
    public function bannersFor(User $owner, ?User $actor = null, ?string $package = null, ?string $appVersion = null, ?string $os = null): array
    {
        if (!$this->ready()) return [];
        $ctx = $this->contextFor($owner, $actor, $package, $appVersion, $os);
        return $this->matchContext($ctx)->take(self::MAX_SLIDES)->map(fn (AppBanner $b) => $this->serialise($b))->values()->all();
    }

    /** Used by admin "Preview as gym" — returns [banner, matched(bool), reasons[]]. */
    public function explainFor(User $owner): array
    {
        $ctx = $this->contextFor($owner);
        return $this->liveBanners()->map(function (AppBanner $b) use ($ctx) {
            $reasons = [];
            $ok = $this->matches($b, $ctx, $reasons);
            return ['banner' => $b, 'matched' => $ok, 'reasons' => $reasons];
        })->all();
    }

    // ------------------------------------------------------------------ internals

    private function liveBanners()
    {
        $now = now();
        return Cache::remember('app_banners_live', 60, function () use ($now) {
            return AppBanner::where('is_active', true)
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
                ->orderByDesc('pinned')->orderBy('sort_order')->orderByDesc('id')
                ->get();
        });
    }

    public static function forgetCache(): void
    {
        Cache::forget('app_banners_live');
    }

    private function matchContext(array $ctx)
    {
        return $this->liveBanners()->filter(fn (AppBanner $b) => $this->matches($b, $ctx));
    }

    public function matches(AppBanner $b, array $ctx, array &$reasons = []): bool
    {
        $t = $b->targeting ?? [];
        $ok = true;
        $fail = function (string $why) use (&$ok, &$reasons) { $ok = false; $reasons[] = $why; };

        // include / exclude gyms
        $inc = array_map('intval', $t['include_gyms'] ?? []);
        if ($inc && !in_array($ctx['owner_id'], $inc, true)) $fail('Gym not in include list');
        $exc = array_map('intval', $t['exclude_gyms'] ?? []);
        if ($exc && in_array($ctx['owner_id'], $exc, true)) $fail('Gym is excluded');

        // tiers
        $tiers = array_map('strtolower', $t['tiers'] ?? []);
        if ($tiers && !in_array($ctx['tier'], $tiers, true)) $fail("Plan is {$ctx['tier']}, banner wants " . implode('/', $tiers));

        // expiring within N days (only meaningful when a date exists and not already expired)
        if (!empty($t['expiring_within_days'])) {
            $n = (int) $t['expiring_within_days'];
            if ($ctx['days_left'] === null || $ctx['days_left'] < 0 || $ctx['days_left'] > $n) $fail("Not expiring within {$n} days");
        }

        // trial day window
        if (!empty($t['trial_day_from']) || !empty($t['trial_day_to'])) {
            $d = $ctx['trial_day'];
            $from = (int) ($t['trial_day_from'] ?? 1);
            $to   = (int) ($t['trial_day_to'] ?? 999);
            if ($d === null || $d < $from || $d > $to) $fail("Trial day " . ($d ?? '—') . " not in {$from}–{$to}");
        }

        // gym age
        if (isset($t['gym_age_min_days']) && $t['gym_age_min_days'] !== '' && $ctx['gym_age_days'] < (int) $t['gym_age_min_days']) $fail('Gym too new');
        if (isset($t['gym_age_max_days']) && $t['gym_age_max_days'] !== '' && $ctx['gym_age_days'] > (int) $t['gym_age_max_days']) $fail('Gym too old');

        // branded apps
        $apps = $t['branded_apps'] ?? [];
        if ($apps) {
            $norm = array_map(fn ($v) => $v === 'default' ? 'default' : (int) $v, $apps);
            if (!in_array($ctx['branded_app'], $norm, true)) $fail('Branded app not targeted');
        }

        // cities
        $cities = array_filter(array_map(fn ($c) => mb_strtolower(trim($c)), $t['cities'] ?? []));
        if ($cities && !in_array($ctx['city'], $cities, true)) $fail('City not targeted');

        // roles
        $roles = $t['roles'] ?? [];
        if ($roles && !in_array($ctx['role'], $roles, true)) $fail('Role not targeted');

        // platform (android / ios); empty = both
        $platforms = array_map('strtolower', $t['platforms'] ?? []);
        if ($platforms && !in_array($ctx['os'] ?? 'android', $platforms, true)) $fail('Platform ' . ($ctx['os'] ?? 'android') . ' not targeted');

        // min app version
        if (!empty($t['min_app_version']) && $ctx['app_version'] !== '') {
            if (version_compare($this->cleanVersion($ctx['app_version']), $this->cleanVersion($t['min_app_version']), '<')) $fail('App version too old');
        }

        return $ok;
    }

    private function cleanVersion(string $v): string
    {
        return preg_replace('/[^0-9.].*$/', '', trim($v)) ?: '0';
    }

    public function tierOf(User $u): string
    {
        $status = strtolower((string) ($u->subscription_status ?? ''));
        $ends = $u->subscription_ends_at ?: $u->subscription_expire_date;
        if ($ends && Carbon::parse($ends)->endOfDay()->isPast()) return 'expired';
        if ($status === 'trial') return 'trial';
        if (!empty($u->subscription_tier_id) && Schema::hasTable('subscription_tiers')) {
            $t = SubscriptionTier::find($u->subscription_tier_id);
            if ($t) return strtolower((string) $t->code);
        }
        return $status === 'active' ? 'bronze' : 'trial';
    }

    public function serialise(AppBanner $b): array
    {
        return [
            'id'           => $b->id,
            'type'         => $b->type,
            'image_url'    => $b->type === 'image' ? $b->imageUrl() : null,
            'title'        => $b->title,
            'subtitle'     => $b->subtitle,
            'button_label' => $b->button_label,
            'gradient'     => $b->gradient,
            'icon'         => $b->icon,
            'action_type'  => $b->action_type,
            'action_value' => $b->action_value,
            'frequency'    => $b->frequency,
            'dismissible'  => (bool) $b->dismissible,
        ];
    }
}
