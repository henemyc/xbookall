<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Automated "RCM" (retention / re-engagement) push notifications for gym owners.
 *
 * Runs ONCE per day from the web cron (SchedulerController → runDaily()).
 * Each rule below decides, per gym owner, whether a push is due today, and
 * every push is de-duplicated with a cache key so a re-run never spams.
 *
 * Rules (all times IST):
 *   1. members_expiring_today   – "Rahul's membership expires today" / "7 memberships expire today"
 *   2. members_expired_unpaid   – members whose plan expired 3 days ago and still not renewed
 *   3. subscription_expiring    – owner's GymXBook plan / trial ends in 7..0 days (every day)
 *   4. inactive_owner           – app not opened for 2+ days (daily for 14 days, then weekly)
 *   5. weekly_summary           – every Monday: joins / expiries / upcoming week
 *   6. month_start              – 1st of month: how many memberships expire this month
 *
 * Member-related pushes use category 'membership' (respects the owner's
 * notification preference); the rest use 'engagement' (always on).
 */
class EngagementPushService
{
    private const MAX_INACTIVE_DAILY = 14;

    public function __construct(private NotificationDeliveryService $delivery)
    {
    }

    /** Entry point for the cron. Returns a one-line human summary. */
    public function runDaily(): string
    {
        $today = now('Asia/Kolkata')->startOfDay();
        $counts = [
            'members_expiring_today' => 0,
            'members_expired_unpaid' => 0,
            'subscription_expiring'  => 0,
            'inactive_owner'         => 0,
            'weekly_summary'         => 0,
            'month_start'            => 0,
        ];

        $owners = User::query()
            ->where('type', 'admin')
            ->where('is_active', true)
            ->where('id', '>', 1) // never the Super Admin
            ->get(['id', 'name', 'last_app_opened_at', 'subscription_expire_date', 'subscription_status', 'created_at']);

        foreach ($owners as $owner) {
            try {
                $gym = $this->gymName($owner);

                if ($this->membersExpiringToday($owner, $gym, $today)) $counts['members_expiring_today']++;
                if ($this->membersExpiredUnpaid($owner, $gym, $today)) $counts['members_expired_unpaid']++;
                if ($this->subscriptionExpiring($owner, $today))      $counts['subscription_expiring']++;
                if ($this->inactiveOwner($owner, $gym, $today))        $counts['inactive_owner']++;
                if ($today->isMonday() && $this->weeklySummary($owner, $gym, $today)) $counts['weekly_summary']++;
                if ($today->day === 1 && $this->monthStart($owner, $gym, $today))      $counts['month_start']++;
            } catch (\Throwable $e) {
                Log::warning('Engagement push failed for owner', ['owner_id' => $owner->id, 'error' => $e->getMessage()]);
            }
        }

        $parts = [];
        foreach ($counts as $k => $v) {
            if ($v > 0) $parts[] = "$k=$v";
        }
        return 'owners=' . $owners->count() . ($parts ? ' sent ' . implode(' ', $parts) : ' nothing due');
    }

    // ───────────────────────── rules ─────────────────────────

    /** 1. Memberships expiring today. */
    private function membersExpiringToday(User $owner, string $gym, $today): bool
    {
        $rows = $this->members($owner->id)
            ->whereDate('td.membership_expiry_date', $today->toDateString())
            ->get(['u.name']);

        if ($rows->isEmpty()) return false;

        $n = $rows->count();
        if ($n === 1) {
            $title = '⏰ Membership expiring today';
            $body  = $this->first($rows[0]->name) . "'s membership expires today. Send a renewal reminder and keep them training!";
        } elseif ($n <= 3) {
            $names = $rows->map(fn ($r) => $this->first($r->name))->implode(', ');
            $title = "⏰ $n memberships expire today";
            $body  = "$names — their plans end today. Tap to renew and collect fees.";
        } else {
            $title = "⏰ $n memberships expire today";
            $body  = "$n members at $gym are due for renewal today. Follow up now to avoid drop-offs.";
        }

        return $this->push($owner, 'members_expiring_today', $title, $body, 'membership', ['route' => 'members_expiring', 'filter' => 'today']);
    }

    /** 2. Members who expired exactly 3 days ago and are still not renewed. */
    private function membersExpiredUnpaid(User $owner, string $gym, $today): bool
    {
        $day = $today->copy()->subDays(3)->toDateString();
        $rows = $this->members($owner->id)
            ->whereDate('td.membership_expiry_date', $day)
            ->get(['u.name']);

        if ($rows->isEmpty()) return false;

        $n = $rows->count();
        $title = $n === 1 ? '💸 Pending renewal' : "💸 $n pending renewals";
        $body  = $n === 1
            ? $this->first($rows[0]->name) . "'s membership expired 3 days ago and is not renewed yet. A quick call usually brings them back."
            : "$n members expired 3 days ago and haven't renewed. Follow up today — the first week is when members are easiest to win back.";

        return $this->push($owner, 'members_expired_unpaid', $title, $body, 'membership', ['route' => 'members_expired']);
    }

    /** 3. Owner's own GymXBook subscription / trial ending in 7..0 days — every day. */
    private function subscriptionExpiring(User $owner, $today): bool
    {
        if (!$owner->subscription_expire_date) return false;

        // Trial accounts get the dedicated day-indexed sequence (TrialNudgeService).
        if (($owner->subscription_status ?? '') === 'trial') return false;

        $ends = \Carbon\Carbon::parse($owner->subscription_expire_date, 'Asia/Kolkata')->startOfDay();
        $days = $today->diffInDays($ends, false);
        if ($days < 0 || $days > 7) return false;

        $isTrial = ($owner->subscription_status ?? '') === 'trial';
        $what    = $isTrial ? 'free trial' : 'GymXBook subscription';

        if ($days === 0) {
            $title = $isTrial ? '🎁 Your free trial ends today' : '⚠️ Subscription expires today';
            $body  = "Your $what ends today. Upgrade now so your members, reminders and reports keep running without a break.";
        } elseif ($days === 1) {
            $title = $isTrial ? '🎁 Trial ends tomorrow' : '⚠️ Subscription expires tomorrow';
            $body  = "Only 1 day left on your $what. Renew today to avoid losing access to your gym data.";
        } else {
            $title = $isTrial ? "🎁 $days days left in your free trial" : "📅 Subscription expires in $days days";
            $body  = $isTrial
                ? "Liking GymXBook? Pick a plan before your trial ends and keep everything you've set up."
                : "Your $what renews in $days days. Renew early and stay worry-free.";
        }

        return $this->push($owner, 'subscription_expiring', $title, $body, 'engagement', ['route' => 'subscription', 'days_left' => $days]);
    }

    /** 4. Owner has not opened the app for 2+ days. */
    private function inactiveOwner(User $owner, string $gym, $today): bool
    {
        $last = $owner->last_app_opened_at ?: $owner->created_at;
        if (!$last) return false;

        $idle = \Carbon\Carbon::parse($last)->timezone('Asia/Kolkata')->startOfDay()->diffInDays($today);
        if ($idle < 2) return false;

        // Daily for the first 14 idle days, then once a week.
        if ($idle > self::MAX_INACTIVE_DAILY && ($idle % 7) !== 0) return false;

        // Give the nudge real numbers so it feels useful, not naggy.
        $expiringSoon = $this->members($owner->id)
            ->whereBetween('td.membership_expiry_date', [$today->toDateString(), $today->copy()->addDays(7)->toDateString()])
            ->count();
        $expired = $this->members($owner->id)
            ->whereBetween('td.membership_expiry_date', [$today->copy()->subDays(30)->toDateString(), $today->copy()->subDay()->toDateString()])
            ->count();

        $variants = [];
        if ($expiringSoon > 0) {
            $variants[] = ["👀 $expiringSoon renewals coming up", "$expiringSoon memberships at $gym expire this week. Open GymXBook and send reminders in one tap."];
        }
        if ($expired > 0) {
            $variants[] = ["💰 $expired members waiting to renew", "$expired members expired recently and haven't renewed. A quick follow-up today could bring them back."];
        }
        $variants[] = ["👋 We miss you, " . $this->first($owner->name), "It's been $idle days. Check today's attendance and dues at $gym — it takes 10 seconds."];
        $variants[] = ["📊 Your gym at a glance", "Attendance, fees and expiries for $gym are updated and waiting for you."];
        $variants[] = ["💡 Tip: WhatsApp reminders", "Members renew faster with a reminder. Open GymXBook and send one to everyone expiring this week."];

        [$title, $body] = $variants[$idle % count($variants)];

        return $this->push($owner, 'inactive_owner', $title, $body, 'engagement', ['route' => 'dashboard', 'idle_days' => $idle]);
    }

    /** 5. Monday weekly summary. */
    private function weeklySummary(User $owner, string $gym, $today): bool
    {
        $from = $today->copy()->subDays(7)->toDateString();
        $to   = $today->copy()->subDay()->toDateString();

        $joined = User::where('parent_id', $owner->id)->where('type', 'trainee')
            ->whereBetween(DB::raw('DATE(created_at)'), [$from, $to])->count();
        $expired = $this->members($owner->id)
            ->whereBetween('td.membership_expiry_date', [$from, $to])->count();
        $upcoming = $this->members($owner->id)
            ->whereBetween('td.membership_expiry_date', [$today->toDateString(), $today->copy()->addDays(6)->toDateString()])->count();

        if ($joined === 0 && $expired === 0 && $upcoming === 0) return false;

        $title = "📈 Weekly report · $gym";
        $body  = "Last week: $joined new " . ($joined === 1 ? 'member' : 'members') . ", $expired expired. This week: $upcoming " . ($upcoming === 1 ? 'renewal' : 'renewals') . " due. Have a strong week!";

        return $this->push($owner, 'weekly_summary', $title, $body, 'engagement', ['route' => 'reports']);
    }

    /** 6. First of the month: expiries this month. */
    private function monthStart(User $owner, string $gym, $today): bool
    {
        $n = $this->members($owner->id)
            ->whereBetween('td.membership_expiry_date', [$today->toDateString(), $today->copy()->endOfMonth()->toDateString()])
            ->count();
        if ($n === 0) return false;

        $title = '🗓️ ' . $today->format('F') . " plan: $n renewals";
        $body  = "$n memberships at $gym expire in " . $today->format('F') . ". Start reminders early and hit your collection target.";

        return $this->push($owner, 'month_start', $title, $body, 'engagement', ['route' => 'members_expiring', 'filter' => 'month']);
    }

    // ───────────────────────── helpers ─────────────────────────

    /** Active members (status 1) of a gym, joined to users for names. */
    private function members(int $ownerId)
    {
        return DB::table('trainee_details as td')
            ->join('users as u', 'u.id', '=', 'td.user_id')
            ->where('td.parent_id', $ownerId)
            ->where('u.type', 'trainee')
            ->where('u.is_active', true)
            ->whereIn('td.status', [1, 2]) // active or auto-marked expired (not frozen/left)
            ->whereNotNull('td.membership_expiry_date');
    }

    /** Send once per (owner, rule, day). Returns true when actually sent. */
    private function push(User $owner, string $rule, string $title, string $body, string $category, array $data = []): bool
    {
        $key = 'engage:' . $rule . ':' . $owner->id . ':' . now('Asia/Kolkata')->toDateString();
        if (Cache::has($key)) return false;
        Cache::put($key, 1, now()->addDays(2));

        $this->delivery->notifyGymOwner((int) $owner->id, $title, $body, $category, array_merge($data, ['rule' => $rule]));
        return true;
    }

    private function gymName(User $owner): string
    {
        $name = (string) \App\Models\Setting::getValue('company_name', (int) $owner->id, '');
        return $name !== '' ? $name : 'your gym';
    }

    private function first(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '') return 'A member';
        return explode(' ', $name)[0];
    }
}
