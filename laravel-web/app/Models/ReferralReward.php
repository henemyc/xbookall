<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Reward matrix: days the referrer earns for (referrer tier, purchased tier). */
class ReferralReward extends Model
{
    protected $table = 'referral_rewards';

    protected $fillable = ['referrer_tier_code', 'referred_tier_code', 'days'];

    protected $casts = ['days' => 'integer'];

    /** ['silver' => ['bronze' => 20, 'silver' => 30, ...], ...] */
    public static function matrix(): array
    {
        $out = [];
        foreach (static::all() as $r) {
            $out[strtolower($r->referrer_tier_code)][strtolower($r->referred_tier_code)] = (int) $r->days;
        }
        return $out;
    }
}
