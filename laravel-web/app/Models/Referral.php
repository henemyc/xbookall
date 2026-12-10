<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per referred gym (Gym -> Gym Refer & Earn).
 * status: pending (registered, not paid yet) → rewarded (first paid plan) | revoked
 */
class Referral extends Model
{
    protected $table = 'referrals';

    protected $fillable = [
        'referrer_user_id', 'referred_user_id', 'code_used', 'status',
        'referrer_tier_code', 'purchased_tier_code', 'billing_cycle', 'duration_months',
        'base_days', 'multiplier', 'reward_days', 'applied_immediately', 'referred_bonus_days',
        'subscription_order_id', 'rewarded_at', 'revoked_at', 'notes',
    ];

    protected $casts = [
        'base_days'           => 'integer',
        'reward_days'         => 'integer',
        'referred_bonus_days' => 'integer',
        'duration_months'     => 'integer',
        'multiplier'          => 'decimal:2',
        'applied_immediately' => 'boolean',
        'rewarded_at'         => 'datetime',
        'revoked_at'          => 'datetime',
    ];

    public function referrer()
    {
        return $this->belongsTo(User::class, 'referrer_user_id');
    }

    public function referred()
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function order()
    {
        return $this->belongsTo(SubscriptionOrder::class, 'subscription_order_id');
    }

    public function scopePending($q)  { return $q->where('status', 'pending'); }
    public function scopeRewarded($q) { return $q->where('status', 'rewarded'); }
}
