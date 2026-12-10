<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Single source of truth for "when does a renewal start?"
 *
 * Rule (same on web panel, API and the mobile app):
 *   - Membership still active or expiring            → day after current expiry
 *   - Expired, but by ONE MONTH or less              → day after current expiry (keeps continuity)
 *   - Expired by MORE than one month (or no expiry)  → today
 */
final class RenewalDate
{
    public static function startFor(?string $currentExpiry, ?Carbon $today = null): Carbon
    {
        $today = ($today ?? Carbon::now('Asia/Kolkata'))->copy()->startOfDay();

        if (empty($currentExpiry)) {
            return $today;
        }

        try {
            $expiry = Carbon::parse($currentExpiry)->startOfDay();
        } catch (\Throwable $e) {
            return $today;
        }

        $cutoff = $today->copy()->subMonthNoOverflow(); // expired more than 1 month ago?
        if ($expiry->lt($cutoff)) {
            return $today;
        }

        return $expiry->copy()->addDay();
    }

    /**
     * Earliest start a renewal may be backdated to: the day after the current
     * expiry (so periods never overlap). Null when the member has no expiry yet
     * (no lower bound).
     */
    public static function earliestFor(?string $currentExpiry): ?Carbon
    {
        if (empty($currentExpiry)) {
            return null;
        }
        try {
            return Carbon::parse($currentExpiry)->startOfDay()->addDay();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
