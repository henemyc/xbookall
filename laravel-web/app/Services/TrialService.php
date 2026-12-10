<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Guided trial ("earn your trial").
 *
 * The trial is no longer a plain timer. New gyms get BASE_DAYS and extend it by
 * completing milestones that make GymXBook valuable to them (the same actions
 * that predict conversion). Everything is computed from REAL data — nothing is
 * self-reported — and every award is written once to trial_events.
 *
 * Phases — trial gyms (subscription_status = trial):
 *   trial     – active, days_left >= 0
 *   readonly  – 0 < days past expiry <= READONLY_DAYS (can see, cannot act)
 *   locked    – beyond that
 *
 * Phases — paid gyms (soft landing instead of the old blocking overlay):
 *   paid      – plan active
 *   grace     – expired <= PAID_GRACE_DAYS ago: everything still works, banner only
 *   readonly  – then up to PAID_READONLY_DAYS more: view everything, writes 423
 *   locked    – beyond that (same 423, firmer wording). Data is never deleted.
 */
class TrialService
{
    public const BASE_DAYS      = 10;
    public const MAX_DAYS       = 21;
    public const READONLY_DAYS  = 7;

    /** Paid gyms: full access for a few days after expiry, then a long view-only window. */
    public const PAID_GRACE_DAYS    = 3;
    public const PAID_READONLY_DAYS = 30;

    /** Milestone key => [label, days, hint, route, target] */
    /**
     * key => [label, bonus days, hint, app route, target]
     * Order = display order. Bonus days sum to MAX_DAYS - BASE_DAYS (11).
     */
    public const MILESTONES = [
        'plan_created'    => ['Create your first plan',      1, 'Monthly / quarterly / yearly with your prices.',                          'plans',          1],
        'members_15'      => ['Add 15 members',              4, 'Import from Excel, add from contacts, or send us a photo of your register.', 'members_add',  15],
        'member_renewed'  => ['Renew 1 member',              2, 'Renew any member whose plan is ending — invoice and WhatsApp receipt go out automatically.', 'members_expiring', 1],
        'first_checkin'   => ['First attendance check-in',   2, 'Print the QR at reception or mark attendance manually.',                 'attendance',     1],
        'active_days_7'   => ['Use the app on 7 different days', 2, 'Open GymXBook on 7 separate days — dues, expiries and attendance at a glance.', 'dashboard', 7],
    ];

    // ───────────────────────── public API ─────────────────────────

    /**
     * Full progress payload for an owner. Auto-awards newly completed
     * milestones (idempotent) and returns them in `newly_awarded` so the app
     * can celebrate exactly once.
     */
    public function progress(User $owner): array
    {
        $owner = $this->ownerOf($owner);
        $this->ensureColumns();

        $counts = $this->counts($owner);
        $done   = $this->doneEvents($owner);
        $newly  = [];

        $steps = [];
        foreach (self::MILESTONES as $key => [$label, $days, $hint, $route, $target]) {
            $value    = (int) ($counts[$key] ?? 0);
            $complete = $value >= $target;

            if ($complete && !isset($done[$key]) && $this->isTrial($owner)) {
                if ($this->award($owner, $key, $days)) {
                    $done[$key] = $days;
                    $newly[] = ['key' => $key, 'label' => $label, 'days' => $days];
                }
            }

            $steps[] = [
                'key'      => $key,
                'label'    => $label,
                'hint'     => $hint,
                'route'    => $route,
                'days'     => $days,
                'target'   => $target,
                'value'    => min($value, $target),
                'done'     => $complete,
                'awarded'  => isset($done[$key]),
            ];
        }

        if ($newly) {
            $owner->refresh();
        }

        $phase = $this->phase($owner);
        $ends  = $this->endsAt($owner);
        $daysLeft = $ends ? now('Asia/Kolkata')->startOfDay()->diffInDays($ends->copy()->startOfDay(), false) : null;

        $completed = count(array_filter($steps, fn ($s) => $s['done']));
        $earned    = (int) ($owner->trial_days_earned ?? 0);
        $remainingBonus = max(0, min(self::MAX_DAYS - self::BASE_DAYS - $earned, array_sum(array_map(fn ($s) => $s['done'] ? 0 : $s['days'], $steps))));

        $isTrial = $this->isTrial($owner);

        return [
            'phase'            => $phase,                      // trial | readonly | locked | paid | grace
            'kind'             => $isTrial ? 'trial' : 'paid', // which wording the app should use
            'is_trial'         => $isTrial,
            'trial_day'        => $this->trialDay($owner),      // 1-based day of trial
            'days_left'        => $daysLeft,
            'ends_at'          => $ends?->toDateString(),
            'grace_ends_at'    => $this->graceEndsAt($owner)?->toDateString(),
            'readonly_ends_at' => $this->readonlyEndsAt($owner)?->toDateString(),
            'base_days'        => self::BASE_DAYS,
            'max_days'         => self::MAX_DAYS,
            'days_earned'      => $earned,
            'bonus_available'  => $remainingBonus,
            'steps_total'      => count($steps),
            'steps_done'       => $completed,
            'steps'            => $steps,
            'newly_awarded'    => $newly,
            'ledger'           => $this->ledger($owner, $counts),
            'offer'            => $this->offer($owner),
            'show_checklist'   => $isTrial && $phase === 'trial' && $completed < count($steps),
            'support_phone'    => preg_replace('/\D/', '', (string) Setting::getValue('support_phone', 1, '')),
        ];
    }

    /** trial | readonly | locked | paid | grace */
    public function phase(User $owner): string
    {
        $owner = $this->ownerOf($owner);
        $ends  = $this->endsAt($owner);
        $isTrial = $this->isTrial($owner);

        if (!$ends) return $isTrial ? 'trial' : 'paid';

        $today = now('Asia/Kolkata')->startOfDay();
        $past  = $ends->copy()->startOfDay()->diffInDays($today, false); // >0 when expired

        if ($isTrial) {
            if ($past <= 0) return 'trial';
            if ($past <= self::READONLY_DAYS) return 'readonly';
            return 'locked';
        }

        // Paid gym — soft landing.
        if ($past <= 0) return 'paid';
        if ($past <= self::PAID_GRACE_DAYS) return 'grace';
        if ($past <= self::PAID_GRACE_DAYS + self::PAID_READONLY_DAYS) return 'readonly';
        return 'locked';
    }

    /** Date on which view-only turns into locked (null when not applicable). */
    public function readonlyEndsAt(User $owner): ?Carbon
    {
        $ends = $this->endsAt($this->ownerOf($owner));
        if (!$ends) return null;
        return $this->isTrial($owner)
            ? $ends->copy()->addDays(self::READONLY_DAYS)
            : $ends->copy()->addDays(self::PAID_GRACE_DAYS + self::PAID_READONLY_DAYS);
    }

    /** Paid gyms only: last day of the full-access grace window after expiry. */
    public function graceEndsAt(User $owner): ?Carbon
    {
        $owner = $this->ownerOf($owner);
        if ($this->isTrial($owner)) return null;
        $ends = $this->endsAt($owner);
        return $ends ? $ends->copy()->addDays(self::PAID_GRACE_DAYS) : null;
    }

    /** Honest numbers the owner "owns" — used on checklist, nudges and paywall. */
    public function ledger(User $owner, ?array $counts = null): array
    {
        $owner  = $this->ownerOf($owner);
        $counts = $counts ?? $this->counts($owner);
        $pid    = (int) $owner->id;

        $dues = 0.0;
        try {
            if (Schema::hasTable('invoices') && Schema::hasTable('invoice_items')) {
                // Unpaid/partial invoice totals minus payments received.
                $billed = (float) DB::table('invoices as i')
                    ->join('invoice_items as ii', 'ii.invoice_id', '=', 'i.id')
                    ->where('i.parent_id', $pid)->whereIn('i.status', ['unpaid', 'partial', 'pending'])
                    ->sum('ii.amount');
                $paid = (float) DB::table('invoices as i')
                    ->join('invoice_payments as ip', 'ip.invoice_id', '=', 'i.id')
                    ->where('i.parent_id', $pid)->whereIn('i.status', ['unpaid', 'partial', 'pending'])
                    ->sum('ip.amount');
                $dues = max(0, $billed - $paid);
            }
        } catch (\Throwable $e) {
            $dues = 0.0;
        }

        $collected = 0.0;
        try {
            $collected = (float) DB::table('invoice_payments')->where('parent_id', $pid)->sum('amount');
        } catch (\Throwable $e) {}

        $reminders = (int) ($counts['reminders_total'] ?? 0);

        return [
            'members'          => (int) ($counts['members_total'] ?? 0),
            'active_members'   => (int) ($counts['members_15'] ?? 0),
            'reminders_sent'   => $reminders,
            'checkins'         => (int) ($counts['checkins_total'] ?? 0),
            'expiring_7d'      => (int) ($counts['expiring_7d'] ?? 0),
            'dues_pending'     => round($dues),
            'collected'        => round($collected),
            'hours_saved'      => round(($reminders * 3 + (int) ($counts['checkins_total'] ?? 0) * 0.5) / 60, 1),
        ];
    }

    /** Trial-end offer (real deadline = trial_offer_ends_at; null when not applicable). */
    public function offer(User $owner): ?array
    {
        $owner = $this->ownerOf($owner);
        if (!$this->isTrial($owner)) return null;
        if (!empty($owner->trial_discount_used)) return null;

        $pct = (int) Setting::getValue('trial_offer_percent', 1, 30);
        if ($pct <= 0) return null;

        $ends = $owner->trial_offer_ends_at ? Carbon::parse($owner->trial_offer_ends_at) : $this->endsAt($owner)?->copy()->endOfDay();
        if (!$ends || $ends->isPast()) return null;

        return [
            'percent'  => $pct,
            'ends_at'  => $ends->toIso8601String(),
            'headline' => "Save {$pct}% on your first year",
            'sub'      => 'Only while your trial is active. Gone after that — no extensions.',
        ];
    }

    /**
     * Called from register(): initialise a guided trial.
     * Returns the trial expiry date used by the caller.
     */
    public function start(User $owner): Carbon
    {
        $this->ensureColumns();
        $ends = now('Asia/Kolkata')->addDays(self::BASE_DAYS);
        $owner->forceFill([
            'trial_started_at'  => now('Asia/Kolkata'),
            'trial_days_earned' => 0,
        ])->saveQuietly();
        $this->logEvent($owner, 'trial_started', 'phase', 0, ['base_days' => self::BASE_DAYS]);
        return $ends;
    }

    /** 1-based day of the trial (D1 = registration day). */
    public function trialDay(User $owner): int
    {
        $start = $owner->trial_started_at ?: $owner->created_at;
        if (!$start) return 1;
        return Carbon::parse($start)->timezone('Asia/Kolkata')->startOfDay()->diffInDays(now('Asia/Kolkata')->startOfDay()) + 1;
    }

    public function isTrial(User $owner): bool
    {
        $status = strtolower((string) ($owner->subscription_status ?? ''));
        if ($status === 'trial') return true;
        if ($status !== '') return false;
        // Legacy rows without a status: treat weekly plan as trial.
        try {
            $plan = \App\Models\Subscription::find($owner->subscription);
            return $plan && strtolower((string) $plan->interval) === 'weekly';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Authoritative trial end (date). */
    public function endsAt(User $owner): ?Carbon
    {
        $raw = $owner->subscription_ends_at ?: $owner->subscription_expire_date;
        return $raw ? Carbon::parse($raw)->timezone('Asia/Kolkata') : null;
    }

    /** Has this nudge already been sent? (used by TrialNudgeService) */
    public function hasEvent(User $owner, string $event): bool
    {
        return DB::table('trial_events')->where('user_id', $owner->id)->where('event', $event)->exists();
    }

    public function logEvent(User $owner, string $event, string $kind = 'nudge', int $days = 0, array $meta = []): bool
    {
        try {
            return (bool) DB::table('trial_events')->insertOrIgnore([
                'user_id'      => $owner->id,
                'event'        => $event,
                'kind'         => $kind,
                'days_awarded' => $days,
                'meta'         => $meta ? json_encode($meta) : null,
                'created_at'   => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('trial_events insert failed', ['event' => $event, 'error' => $e->getMessage()]);
            return false;
        }
    }

    // ───────────────────────── internals ─────────────────────────

    /** Award a milestone: +days to every expiry field, capped at MAX_DAYS total. */
    private function award(User $owner, string $key, int $days): bool
    {
        $earned = (int) ($owner->trial_days_earned ?? 0);
        $room   = max(0, (self::MAX_DAYS - self::BASE_DAYS) - $earned);
        $grant  = min($days, $room);

        if (!$this->logEvent($owner, $key, 'milestone', $grant)) {
            return false; // already awarded (unique) — do not double count
        }
        if ($grant <= 0) {
            return true;
        }

        $updates = ['trial_days_earned' => $earned + $grant];
        $ends = $this->endsAt($owner);
        if ($ends) {
            $newEnd = $ends->copy()->addDays($grant);
            if (Schema::hasColumn('users', 'subscription_expire_date')) $updates['subscription_expire_date'] = $newEnd->toDateString();
            if (Schema::hasColumn('users', 'subscription_ends_at'))     $updates['subscription_ends_at'] = $newEnd->copy()->endOfDay();
            if (Schema::hasColumn('users', 'trial_offer_ends_at'))      $updates['trial_offer_ends_at'] = $newEnd->copy()->endOfDay();
        }
        $owner->forceFill($updates)->saveQuietly();
        return true;
    }

    private function doneEvents(User $owner): array
    {
        return DB::table('trial_events')->where('user_id', $owner->id)->where('kind', 'milestone')
            ->pluck('days_awarded', 'event')->toArray();
    }

    /** All counters in as few queries as possible. */
    private function counts(User $owner): array
    {
        $pid   = (int) $owner->id;
        $today = now('Asia/Kolkata')->toDateString();
        $c = [];

        $c['members_total'] = (int) DB::table('users')->where('parent_id', $pid)->whereIn('type', ['trainee', 'left_member'])->count();
        $c['members_15']    = (int) DB::table('users')->where('parent_id', $pid)->where('type', 'trainee')->where('is_active', true)->count();
        $c['plan_created']  = (int) DB::table('memberships')->where('parent_id', $pid)->count();

        try {
            $c['reminders_total'] = (int) DB::table('whatsapp_logs')->where('parent_id', $pid)->where('status', 'sent')->count();
        } catch (\Throwable $e) { $c['reminders_total'] = 0; }
        $c['reminder_sent'] = $c['reminders_total'];

        try {
            $c['checkins_total'] = (int) DB::table('attendances')->where('parent_id', $pid)->count();
        } catch (\Throwable $e) { $c['checkins_total'] = 0; }
        $c['first_checkin'] = $c['checkins_total'];

        // Renewals: the app writes "Membership renewal" invoices; the web panel
        // writes "(Renewal)" invoice items. Count either.
        try {
            $c['renewals_total'] = (int) DB::table('invoices as i')
                ->where('i.parent_id', $pid)
                ->where(function ($q) {
                    $q->where('i.notes', 'like', '%renewal%')
                      ->orWhereExists(function ($s) {
                          $s->selectRaw('1')->from('invoice_items as ii')
                            ->whereColumn('ii.invoice_id', 'i.id')
                            ->where('ii.title', 'like', '%Renewal%');
                      });
                })->count();
        } catch (\Throwable $e) { $c['renewals_total'] = 0; }
        $c['member_renewed'] = $c['renewals_total'];

        // Distinct days the owner (or staff) opened the app since the trial started.
        try {
            $q = DB::table('app_open_days')->where('owner_id', $pid);
            if ($owner->trial_started_at) {
                $q->where('day', '>=', Carbon::parse($owner->trial_started_at)->timezone('Asia/Kolkata')->toDateString());
            }
            $c['active_days'] = (int) $q->distinct()->count('day');
        } catch (\Throwable $e) { $c['active_days'] = 0; }
        $c['active_days_7'] = $c['active_days'];

        try {
            $c['expiring_7d'] = (int) DB::table('trainee_details as td')->join('users as u', 'u.id', '=', 'td.user_id')
                ->where('td.parent_id', $pid)->where('u.type', 'trainee')->where('td.status', 1)
                ->whereBetween('td.membership_expiry_date', [$today, now('Asia/Kolkata')->addDays(7)->toDateString()])->count();
        } catch (\Throwable $e) { $c['expiring_7d'] = 0; }

        return $c;
    }

    /** Staff → their gym owner. */
    private function ownerOf(User $user): User
    {
        if ($user->type === 'staff' && $user->parent_id) {
            return User::find($user->parent_id) ?: $user;
        }
        return $user;
    }

    private function ensureColumns(): void
    {
        // Schema::hasColumn/hasTable hit information_schema (slow on shared MySQL)
        // and this runs on every /me + dashboard. Once the schema is confirmed,
        // remember it for a day instead of asking MySQL each request.
        try {
            if (\Illuminate\Support\Facades\Cache::get('trial_schema_ok_v1') === 1) return;
        } catch (\Throwable $e) {}

        try {
            if (!Schema::hasColumn('users', 'trial_days_earned') || !Schema::hasTable('trial_events')) {
                // Migration not yet run (Super Admin → System Update). Create minimal pieces so the API never 500s.
                if (!Schema::hasColumn('users', 'trial_days_earned')) {
                    Schema::table('users', fn ($t) => $t->unsignedSmallInteger('trial_days_earned')->default(0));
                }
                if (!Schema::hasColumn('users', 'trial_started_at')) {
                    Schema::table('users', fn ($t) => $t->timestamp('trial_started_at')->nullable());
                }
                if (!Schema::hasTable('trial_events')) {
                    Schema::create('trial_events', function ($t) {
                        $t->id(); $t->unsignedBigInteger('user_id')->index(); $t->string('event', 40)->index();
                        $t->string('kind', 20)->default('milestone'); $t->unsignedSmallInteger('days_awarded')->default(0);
                        $t->json('meta')->nullable(); $t->timestamp('created_at')->nullable(); $t->unique(['user_id', 'event']);
                    });
                }
            }
            try { \Illuminate\Support\Facades\Cache::put('trial_schema_ok_v1', 1, now()->addDay()); } catch (\Throwable $e) {}
        } catch (\Throwable $e) {
            Log::warning('TrialService ensureColumns failed: ' . $e->getMessage());
        }
    }
}
