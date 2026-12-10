<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionOrder extends Model
{
    protected $fillable = [
        'order_id',
        'parent_id',
        'plan_id',
        'subscription_tier_id',
        'subscription_tier_price_id',
        'order_type',
        'billing_cycle',
        'duration_months',
        'amount',
        'gateway',
        'gateway_order_id',
        'gateway_payment_id',
        'gateway_status',
        'status',
        'link_id',
        'link_url',
        'cf_order_id',
        'starts_at',
        'ends_at',
        'expires_at',
    ];

    /** Payment links stay valid for this long after creation. */
    public const LINK_TTL_HOURS = 24;

    public const OPEN_STATUSES = ['CREATED', 'ACTIVE'];

    protected $casts = [
        'amount' => 'decimal:2',
        'duration_months' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /** When this payment link stops being valid (falls back to created_at + TTL for old rows). */
    public function linkExpiresAt(): ?\Carbon\Carbon
    {
        if (!empty($this->expires_at)) {
            return $this->expires_at;
        }
        return $this->created_at ? $this->created_at->copy()->addHours(self::LINK_TTL_HOURS) : null;
    }

    public function isLinkExpired(): bool
    {
        $at = $this->linkExpiresAt();
        return $at !== null && $at->isPast();
    }

    /** Seconds left before the link expires (0 when already expired). */
    public function secondsUntilExpiry(): int
    {
        $at = $this->linkExpiresAt();
        return $at ? max(0, now()->diffInSeconds($at, false)) : 0;
    }

    /** Mark this unpaid order as expired (no-op if already paid/closed). */
    public function markExpired(): void
    {
        if (in_array($this->status, self::OPEN_STATUSES, true)) {
            $this->update(['status' => 'EXPIRED', 'gateway_status' => 'EXPIRED']);
        }
    }

    /**
     * Bulk-expire every unpaid link older than the TTL. Cheap single UPDATE,
     * safe to call on every request that touches subscriptions.
     * Returns number of rows expired.
     */
    public static function expireStaleLinks(?int $parentId = null): int
    {
        try {
            $q = static::whereIn('status', self::OPEN_STATUSES);
            if ($parentId) {
                $q->where('parent_id', $parentId);
            }
            $hasCol = \Illuminate\Support\Facades\Schema::hasColumn('subscription_orders', 'expires_at');
            $cutoff = now()->subHours(self::LINK_TTL_HOURS);
            $q->where(function ($w) use ($hasCol, $cutoff) {
                if ($hasCol) {
                    $w->where(fn ($x) => $x->whereNotNull('expires_at')->where('expires_at', '<', now()))
                      ->orWhere(fn ($x) => $x->whereNull('expires_at')->where('created_at', '<', $cutoff));
                } else {
                    $w->where('created_at', '<', $cutoff);
                }
            });
            return $q->update(['status' => 'EXPIRED', 'gateway_status' => 'EXPIRED']);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function parent()
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function plan()
    {
        return $this->belongsTo(Subscription::class, 'plan_id');
    }

    public function tier()
    {
        return $this->belongsTo(SubscriptionTier::class, 'subscription_tier_id');
    }

    public function tierPrice()
    {
        return $this->belongsTo(SubscriptionTierPrice::class, 'subscription_tier_price_id');
    }

    public function scopeForGym($query, int $parentId)
    {
        return $query->where('parent_id', $parentId);
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'PAID');
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', ['CREATED', 'ACTIVE']);
    }
}
