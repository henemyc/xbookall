<?php

namespace App\Support;

use App\Models\Membership;
use Illuminate\Support\Carbon;

/**
 * Single source of truth for "start date + plan → expiry date".
 * Used by API (app), gym web panel, CSV import and renewals.
 *
 *   base  = start + plan duration − 1 day   (e.g. 1 Nov, monthly → 30 Nov)
 *   final = base + offer bonus days         (e.g. +15 → 15 Dec) when the plan's offer is active
 */
final class PlanExpiry
{
    /**
     * Plan package string → number of months (0 = weekly).
     * Tolerant of every spelling the app / web panel / CSV import have used:
     * "half-yearly", "half yearly", "Half Yearly", "6", "6 months", "2", "bi-monthly", …
     */
    public static function months(?string $package): int
    {
        $p = strtolower(trim((string) $package));
        if ($p === '') return 1;
        if (is_numeric($p)) return max(0, (int) $p);
        if (str_contains($p, 'week') || str_contains($p, '7 day')) return 0;
        // Order matters: "half-yearly" contains "year".
        if (str_contains($p, 'half') || str_contains($p, 'six') || preg_match('/\b6\b/', $p)) return 6;
        if (str_contains($p, 'year') || str_contains($p, 'annual') || preg_match('/\b12\b/', $p)) return 12;
        if (str_contains($p, 'quarter') || preg_match('/\b3\b/', $p)) return 3;
        if (str_contains($p, 'bi') || preg_match('/\b2\b/', $p)) return 2;
        if (preg_match('/(\d+)\s*month/', $p, $m)) return max(1, (int) $m[1]);
        return 1;
    }

    /** Expiry for the plan duration only (no offer). */
    public static function base(string $startDate, ?string $package): Carbon
    {
        $start  = Carbon::parse($startDate)->startOfDay();
        $months = self::months($package);
        return $months === 0 ? $start->addDays(6) : $start->addMonthsNoOverflow($months)->subDay();
    }

    /**
     * Full computation including the plan's offer.
     * Returns ['expiry' => 'Y-m-d', 'base_expiry' => 'Y-m-d', 'bonus_days' => int, 'offer_label' => ?string]
     */
    public static function compute(string $startDate, ?Membership $plan, ?Carbon $on = null): array
    {
        $base  = self::base($startDate, $plan->package ?? 'monthly');
        $bonus = $plan ? $plan->bonusDaysToday($on) : 0;
        return [
            'expiry'      => $base->copy()->addDays($bonus)->toDateString(),
            'base_expiry' => $base->toDateString(),
            'bonus_days'  => $bonus,
            'offer_label' => $bonus > 0 ? ($plan->offer_label ?: null) : null,
        ];
    }

    /** Convenience: just the final expiry string. */
    public static function expiry(string $startDate, ?Membership $plan): string
    {
        return self::compute($startDate, $plan)['expiry'];
    }

    /** Columns to persist on trainee_details alongside the expiry (snapshot of applied offer). */
    public static function snapshot(array $computed): array
    {
        return [
            'bonus_days_applied' => (int) ($computed['bonus_days'] ?? 0),
            'offer_label'        => $computed['offer_label'] ?? null,
        ];
    }
}
