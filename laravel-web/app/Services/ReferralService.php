<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\Setting;
use App\Models\SubscriptionOrder;
use App\Models\SubscriptionTier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Gym -> Gym "Refer & Earn".
 *
 *  - Every gym owner (type=admin) has a unique referral_code.
 *  - A new gym enters the code at registration → Referral row (pending).
 *  - On the referred gym's FIRST paid subscription order:
 *        days = matrix[referrerTier][purchasedTier] × cycleMultiplier
 *    The referrer's subscription end date is extended by `days`
 *    (or banked in users.pending_credit_days if they have no active plan).
 *  - Optional bonus days for the referred gym on that same first purchase.
 *
 * All numbers come from Super Admin → Refer & Earn (settings + referral_rewards).
 */
class ReferralService
{
    public const SETTINGS_PARENT = 1;
    public const DEFAULT_DAYS    = 30;

    // ------------------------------------------------------------------ settings

    public function settings(): array
    {
        return [
            'enabled'              => (string) Setting::getValue('referral_enabled', self::SETTINGS_PARENT, '1') === '1',
            'yearly_multiplier'    => (float) Setting::getValue('referral_yearly_multiplier', self::SETTINGS_PARENT, '2'),
            'referred_bonus_days'  => (int) Setting::getValue('referral_referred_bonus_days', self::SETTINGS_PARENT, '7'),
            'max_days_per_year'    => (int) Setting::getValue('referral_max_days_per_year', self::SETTINGS_PARENT, '365'),
            'share_text'           => (string) Setting::getValue('referral_share_text', self::SETTINGS_PARENT,
                'Hey! I manage my gym with GymXBook – members, payments, WhatsApp reminders, everything in one app. Sign up with my code {code} and we both get free days: {link}'),
        ];
    }

    public function isEnabled(): bool
    {
        return Schema::hasTable('referrals') && Schema::hasColumn('users', 'referral_code') && $this->settings()['enabled'];
    }

    /** Active tiers ordered for the matrix UI. */
    public function tiers()
    {
        if (!Schema::hasTable('subscription_tiers')) return collect();
        return SubscriptionTier::orderBy('sort_order')->get(['id', 'code', 'name', 'is_active']);
    }

    /** Full matrix with defaults filled for any missing pair. */
    public function matrix(): array
    {
        $stored = ReferralReward::matrix();
        $codes  = $this->tiers()->pluck('code')->map(fn ($c) => strtolower($c))->all();
        $out = [];
        foreach ($codes as $a) {
            foreach ($codes as $b) {
                $out[$a][$b] = $stored[$a][$b] ?? self::DEFAULT_DAYS;
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ codes

    /** Get (or lazily create) the owner's referral code. */
    public function codeFor(User $owner): ?string
    {
        if (!Schema::hasColumn('users', 'referral_code')) return null;
        if (!empty($owner->referral_code)) return $owner->referral_code;

        for ($i = 0; $i < 10; $i++) {
            $code = $this->generateCode($owner);
            if (!User::where('referral_code', $code)->exists()) {
                $owner->forceFill(['referral_code' => $code])->save();
                return $code;
            }
        }
        return null;
    }

    private function generateCode(User $owner): string
    {
        // GXB + 5 unambiguous chars (no 0/O/1/I) → e.g. GXB7K4MP
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $rand = '';
        for ($i = 0; $i < 5; $i++) $rand .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        return 'GXB' . $rand;
    }

    public function shareLink(string $code): string
    {
        return rtrim(config('app.url'), '/') . '/r/' . $code;
    }

    public function shareText(string $code): string
    {
        return str_replace(['{code}', '{link}'], [$code, $this->shareLink($code)], $this->settings()['share_text']);
    }

    /** Owner of a code (active gym owner only). */
    public function findReferrer(?string $code): ?User
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '' || !Schema::hasColumn('users', 'referral_code')) return null;
        return User::where('referral_code', $code)->where('type', 'admin')->where('is_active', true)->first();
    }

    /**
     * Validate a code for a prospective / new gym. Returns [ok, message, referrer].
     * $phone/$email are used to block self-referral before the account exists.
     */
    public function validateCode(?string $code, ?string $phone = null, ?string $email = null, ?User $newUser = null): array
    {
        if (!$this->isEnabled()) return [false, 'Referral program is not available right now.', null];
        $referrer = $this->findReferrer($code);
        if (!$referrer) return [false, 'Invalid referral code.', null];

        $phoneDigits = preg_replace('/\D/', '', (string) $phone);
        if ($phoneDigits !== '' && preg_replace('/\D/', '', (string) $referrer->phone_number) === $phoneDigits) {
            return [false, 'You cannot use your own referral code.', null];
        }
        if ($email && strcasecmp((string) $referrer->email, $email) === 0) {
            return [false, 'You cannot use your own referral code.', null];
        }
        if ($newUser && (int) $newUser->id === (int) $referrer->id) {
            return [false, 'You cannot use your own referral code.', null];
        }
        return [true, 'Referral code applied — ' . $this->gymName($referrer) . ' referred you.', $referrer];
    }

    /** Link a freshly registered gym to its referrer (called inside register()). */
    public function attach(User $newGym, ?string $code): ?Referral
    {
        [$ok, , $referrer] = $this->validateCode($code, $newGym->phone_number, $newGym->email, $newGym);
        if (!$ok || !$referrer) return null;
        if (Referral::where('referred_user_id', $newGym->id)->exists()) return null;

        $newGym->forceFill(['referred_by_user_id' => $referrer->id])->save();

        $ref = Referral::create([
            'referrer_user_id' => $referrer->id,
            'referred_user_id' => $newGym->id,
            'code_used'        => strtoupper(trim($code)),
            'status'           => 'pending',
        ]);

        // Tell the referrer right away (in-app + push) so they know the invite worked and can nudge.
        $this->notifyReferrerJoined($referrer, $newGym);

        return $ref;
    }

    /** Pre-written WhatsApp nudge the referrer can send to a pending friend. */
    public function remindText(User $referrer, User $friend): string
    {
        $me = $this->gymName($referrer) ?: $referrer->name;
        $bonus = $this->settings()['referred_bonus_days'];
        return "Hi! {$me} here 👋 Did you get a chance to try GymXBook? When you activate any plan you get +{$bonus} extra days free (my referral is already linked to your account). Open the app → Subscription to activate. Ping me if you need help!";
    }

    private function notifyReferrerJoined(User $referrer, User $newGym): void
    {
        $gym = $this->gymName($newGym) ?: 'A new gym';
        $title = "{$gym} joined with your code 🙌";
        $body  = 'You\'ll earn free days automatically when they activate their first plan. Tap to view.';

        try {
            DB::insert('INSERT INTO app_notifications (parent_id, user_id, title, message, type, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())', [$referrer->id, $referrer->id, $title, $body, 'referral']);
        } catch (\Throwable $e) {}

        try {
            app(FcmPushService::class)->sendToUser((int) $referrer->id, $title, $body, ['type' => 'referral', 'route' => '/refer-earn']);
        } catch (\Throwable $e) {}
    }

    // ------------------------------------------------------------------ reward

    /**
     * Called after a subscription order is activated (PAID).
     * Idempotent: only the referred gym's first paid order triggers the reward.
     * Returns the Referral if a reward was granted, else null.
     */
    public function onOrderPaid(SubscriptionOrder $order, User $buyer, ?SubscriptionTier $tier, int $months): ?Referral
    {
        try {
            if (!$this->isEnabled()) return null;

            $ref = Referral::where('referred_user_id', $buyer->id)->where('status', 'pending')->first();
            if (!$ref) return null;

            $referrer = User::find($ref->referrer_user_id);
            if (!$referrer || !$referrer->is_active) {
                $ref->update(['status' => 'revoked', 'revoked_at' => now(), 'notes' => 'Referrer inactive at purchase']);
                return null;
            }

            $s = $this->settings();
            $purchasedTier = strtolower($tier->code ?? $this->tierCodeFromLegacyPlan($order));
            $referrerTier  = strtolower($this->tierCodeOf($referrer));

            $matrix   = $this->matrix();
            $baseDays = (int) ($matrix[$referrerTier][$purchasedTier] ?? self::DEFAULT_DAYS);

            $multiplier = 1.0;
            if ($months >= 12 && $s['yearly_multiplier'] > 0) $multiplier = $s['yearly_multiplier'];
            $days = (int) round($baseDays * $multiplier);

            // Yearly cap per referrer
            $earnedThisYear = (int) Referral::where('referrer_user_id', $referrer->id)
                ->where('status', 'rewarded')
                ->where('rewarded_at', '>=', now()->subYear())
                ->sum('reward_days');
            if ($s['max_days_per_year'] > 0) {
                $days = max(0, min($days, $s['max_days_per_year'] - $earnedThisYear));
            }

            $appliedNow = false;
            if ($days > 0) {
                $appliedNow = $this->creditDays($referrer, $days);
            }

            // Bonus for the referred gym itself (on this same first purchase)
            $bonus = max(0, (int) $s['referred_bonus_days']);
            if ($bonus > 0) {
                $this->creditDays($buyer->fresh(), $bonus);
            }

            $ref->update([
                'status'               => 'rewarded',
                'referrer_tier_code'   => $referrerTier,
                'purchased_tier_code'  => $purchasedTier,
                'billing_cycle'        => $order->billing_cycle,
                'duration_months'      => $months,
                'base_days'            => $baseDays,
                'multiplier'           => $multiplier,
                'reward_days'          => $days,
                'applied_immediately'  => $appliedNow,
                'referred_bonus_days'  => $bonus,
                'subscription_order_id'=> $order->id,
                'rewarded_at'          => now(),
            ]);

            $this->notifyReferrer($referrer, $buyer, $days, $appliedNow);
            return $ref->fresh();
        } catch (\Throwable $e) {
            Log::warning('Referral reward failed (non-blocking): ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Extend an owner's subscription by N days. If the owner has no active
     * paid subscription, bank the days (applied on their next purchase).
     * Returns true when applied immediately.
     */
    public function creditDays(User $owner, int $days): bool
    {
        if ($days <= 0) return false;

        $endsAt = $owner->subscription_ends_at ? Carbon::parse($owner->subscription_ends_at) : ($owner->subscription_expire_date ? Carbon::parse($owner->subscription_expire_date) : null);
        $status = (string) ($owner->subscription_status ?? '');
        $isActivePaid = $endsAt && $endsAt->isFuture() && $status === 'active';

        if (!$isActivePaid) {
            if (Schema::hasColumn('users', 'pending_credit_days')) {
                $owner->increment('pending_credit_days', $days);
            }
            return false;
        }

        $newEnd = $endsAt->copy()->addDays($days);
        $update = ['subscription_expire_date' => $newEnd->toDateString()];
        if (Schema::hasColumn('users', 'subscription_ends_at')) $update['subscription_ends_at'] = $newEnd->copy()->endOfDay();
        $owner->update($update);
        return true;
    }

    /**
     * Apply banked days after the owner buys/renews (call right after activation).
     * Returns days applied.
     */
    public function applyPendingCredit(User $owner): int
    {
        if (!Schema::hasColumn('users', 'pending_credit_days')) return 0;
        $owner->refresh();
        $days = (int) ($owner->pending_credit_days ?? 0);
        if ($days <= 0) return 0;
        if ($this->creditDays($owner, $days)) {
            $owner->update(['pending_credit_days' => 0]);
            return $days;
        }
        return 0;
    }

    /** Super admin: manually reward a pending referral (offline payment). */
    public function manualReward(Referral $ref, ?int $overrideDays = null, ?string $note = null): Referral
    {
        $referrer = User::findOrFail($ref->referrer_user_id);
        $buyer    = User::findOrFail($ref->referred_user_id);
        $referrerTier  = strtolower($this->tierCodeOf($referrer));
        $purchasedTier = strtolower($this->tierCodeOf($buyer));
        $days = $overrideDays ?? (int) ($this->matrix()[$referrerTier][$purchasedTier] ?? self::DEFAULT_DAYS);
        $applied = $this->creditDays($referrer, $days);
        $ref->update([
            'status' => 'rewarded', 'referrer_tier_code' => $referrerTier, 'purchased_tier_code' => $purchasedTier,
            'base_days' => $days, 'multiplier' => 1, 'reward_days' => $days, 'applied_immediately' => $applied,
            'rewarded_at' => now(), 'notes' => $note ?: 'Manually rewarded by super admin',
        ]);
        $this->notifyReferrer($referrer, $buyer, $days, $applied);
        return $ref->fresh();
    }

    /** Super admin: revoke a rewarded referral and take the days back. */
    public function revoke(Referral $ref, ?string $note = null): Referral
    {
        if ($ref->status === 'rewarded' && $ref->reward_days > 0) {
            $referrer = User::find($ref->referrer_user_id);
            if ($referrer) {
                if ($ref->applied_immediately) {
                    $endsAt = $referrer->subscription_ends_at ? Carbon::parse($referrer->subscription_ends_at) : null;
                    if ($endsAt) {
                        $newEnd = $endsAt->copy()->subDays($ref->reward_days);
                        $referrer->update(['subscription_ends_at' => $newEnd, 'subscription_expire_date' => $newEnd->toDateString()]);
                    }
                } elseif (Schema::hasColumn('users', 'pending_credit_days')) {
                    $referrer->update(['pending_credit_days' => max(0, (int) $referrer->pending_credit_days - $ref->reward_days)]);
                }
            }
        }
        $ref->update(['status' => 'revoked', 'revoked_at' => now(), 'notes' => $note ?: 'Revoked by super admin']);
        return $ref->fresh();
    }

    // ------------------------------------------------------------------ owner-facing summary

    public function summaryFor(User $owner): array
    {
        $code = $this->codeFor($owner);
        $rows = Referral::with('referred:id,name,phone_number,created_at')
            ->where('referrer_user_id', $owner->id)
            ->orderByDesc('id')
            ->get();

        $list = $rows->map(function (Referral $r) use ($owner) {
            $pending = $r->status === 'pending' && $r->referred;
            return [
                'id'           => $r->id,
                'gym_name'     => $this->gymName($r->referred) ?: ($r->referred->name ?? 'Gym'),
                'status'       => $r->status,
                'joined_at'    => optional($r->created_at)->toDateString(),
                'rewarded_at'  => optional($r->rewarded_at)->toDateString(),
                'reward_days'  => (int) $r->reward_days,
                'purchased_tier' => $r->purchased_tier_code,
                'applied'      => (bool) $r->applied_immediately,
                // "Remind on WhatsApp" — only while pending (referrer invited them, they have the number anyway)
                'phone'        => $pending ? preg_replace('/\D/', '', (string) $r->referred->phone_number) : null,
                'remind_text'  => $pending ? $this->remindText($owner, $r->referred) : null,
            ];
        })->values();

        $s = $this->settings();
        $myTier = strtolower($this->tierCodeOf($owner));
        $matrix = $this->matrix();
        $matrixRow = $matrix[$myTier] ?? [];
        $tiers = $this->tiers();
        $tierNames = $tiers->mapWithKeys(fn ($t) => [strtolower($t->code) => $t->name]);

        // Upgrade nudge: "On Gold you'd earn 60 days per Silver referral instead of 30".
        $upgrade = null;
        $order = $tiers->pluck('code')->map(fn ($c) => strtolower($c))->values()->all();
        $myPos = array_search($myTier, $order, true);
        if ($myPos !== false && $matrixRow) {
            $bestNow = (int) max($matrixRow);
            foreach (array_slice($order, $myPos + 1) as $higher) {
                $bestHigher = (int) max($matrix[$higher] ?? [0]);
                if ($bestHigher > $bestNow) {
                    $upgrade = ['tier_code' => $higher, 'tier_name' => $tierNames[$higher] ?? ucfirst($higher), 'days_now' => $bestNow, 'days_after' => $bestHigher];
                    break;
                }
            }
        }

        return [
            'enabled'         => $this->isEnabled(),
            'code'            => $code,
            'link'            => $code ? $this->shareLink($code) : null,
            'share_text'      => $code ? $this->shareText($code) : null,
            'my_tier'         => $myTier,
            'pending_credit_days' => (int) ($owner->pending_credit_days ?? 0),
            'stats' => [
                'invited'     => $rows->count(),
                'pending'     => $rows->where('status', 'pending')->count(),
                'rewarded'    => $rows->where('status', 'rewarded')->count(),
                'days_earned' => (int) $rows->where('status', 'rewarded')->sum('reward_days'),
            ],
            // "Friend buys Silver → you get 30 days"
            'how_it_works' => collect($matrixRow)->map(fn ($days, $code) => [
                'tier_code' => $code,
                'tier_name' => $tierNames[$code] ?? ucfirst($code),
                'days'      => (int) $days,
            ])->values(),
            'yearly_multiplier'   => $s['yearly_multiplier'],
            'referred_bonus_days' => $s['referred_bonus_days'],
            'upgrade_nudge'       => $upgrade,
            'referrals'           => $list,
        ];
    }

    // ------------------------------------------------------------------ helpers

    public function tierCodeOf(User $u): string
    {
        if (!empty($u->subscription_tier_id) && Schema::hasTable('subscription_tiers')) {
            $t = SubscriptionTier::find($u->subscription_tier_id);
            if ($t) return (string) $t->code;
        }
        return 'bronze';
    }

    private function tierCodeFromLegacyPlan(SubscriptionOrder $order): string
    {
        return 'bronze';
    }

    private function gymName(?User $u): string
    {
        if (!$u) return '';
        return (string) (Setting::getValue('company_name', $u->id, $u->name) ?: $u->name);
    }

    private function notifyReferrer(User $referrer, User $buyer, int $days, bool $applied): void
    {
        $gym = $this->gymName($buyer) ?: 'Your friend';
        $title = 'Referral reward earned 🎉';
        $body = $days > 0
            ? ($applied ? "{$gym} subscribed to GymXBook. {$days} days added to your plan!" : "{$gym} subscribed to GymXBook. {$days} free days saved — applied when you renew.")
            : "{$gym} subscribed to GymXBook using your code.";

        try {
            DB::insert('INSERT INTO app_notifications (parent_id, user_id, title, message, type, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())', [$referrer->id, $referrer->id, $title, $body, 'referral']);
        } catch (\Throwable $e) {}

        try {
            app(FcmPushService::class)->sendToUser((int) $referrer->id, $title, $body, ['type' => 'referral', 'route' => '/refer-earn']);
        } catch (\Throwable $e) {}

        try {
            $wa = new WhatsAppService();
            if ($days > 0 && $wa->isConfigured() && !empty($referrer->phone_number)) {
                $wa->sendReferralReward($referrer->phone_number, $referrer->name, $gym, $days);
            }
        } catch (\Throwable $e) {}
    }
}
