<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time data repair (idempotent).
 *
 * Gyms that typed their referral code into the "Who referred you?" free-text box
 * (users.acquisition_detail) instead of the referral-code field were never linked
 * to the referrer. This finds those gyms and creates the pending referral, exactly
 * as ReferralService::attach() would have done at signup.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('referrals') || !Schema::hasColumn('users', 'referral_code') || !Schema::hasColumn('users', 'acquisition_detail')) {
            return;
        }

        // Map of code => referrer id (active gym owners only)
        $referrers = DB::table('users')
            ->where('type', 'admin')
            ->whereNotNull('referral_code')
            ->pluck('id', 'referral_code'); // ['GXB7K2QX' => 12, ...]

        if ($referrers->isEmpty()) return;

        $candidates = DB::table('users')
            ->select('id', 'phone_number', 'email', 'acquisition_detail')
            ->where('type', 'admin')
            ->whereNull('referred_by_user_id')
            ->whereNotNull('acquisition_detail')
            ->where('acquisition_detail', '<>', '')
            ->whereNotIn('id', DB::table('referrals')->select('referred_user_id'))
            ->get();

        $now = now();
        foreach ($candidates as $u) {
            if (!preg_match_all('/[A-Z0-9]{6,12}/i', (string) $u->acquisition_detail, $m)) continue;

            foreach ($m[0] as $token) {
                $code = strtoupper($token);
                $referrerId = $referrers[$code] ?? null;
                if (!$referrerId || (int) $referrerId === (int) $u->id) continue;

                DB::transaction(function () use ($u, $code, $referrerId, $now) {
                    DB::table('referrals')->insert([
                        'referrer_user_id' => $referrerId,
                        'referred_user_id' => $u->id,
                        'code_used'        => $code,
                        'status'           => 'pending',
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ]);
                    DB::table('users')->where('id', $u->id)->update(['referred_by_user_id' => $referrerId]);
                });
                break; // one referrer per gym
            }
        }
    }

    public function down(): void
    {
        // Data repair — nothing to roll back safely.
    }
};
