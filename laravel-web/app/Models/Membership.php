<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Membership extends Model
{
    protected $fillable = [
        'title',
        'package',
        'amount',
        'classes_id',
        'parent_id',
        'notes',
        // Plan-level offer: bonus days added to expiry on purchase / renew
        'offer_bonus_days',
        'offer_label',
        'offer_from',
        'offer_to',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'offer_bonus_days' => 'integer',
        'offer_from' => 'date',
        'offer_to' => 'date',
    ];

    /** Appended to every JSON payload (API + panel AJAX) so clients can show the badge. */
    protected $appends = ['offer'];

    // ── Offer helpers ─────────────────────────────────────────────

    /** Offer configured on this plan (regardless of date window). */
    public function hasOffer(): bool
    {
        return (int) ($this->offer_bonus_days ?? 0) > 0;
    }

    /** Offer configured AND inside its validity window today (IST). */
    public function offerActive(?Carbon $on = null): bool
    {
        if (!$this->hasOffer()) return false;
        $on = ($on ?? Carbon::now('Asia/Kolkata'))->startOfDay();
        if ($this->offer_from && $on->lt($this->offer_from->copy()->startOfDay())) return false;
        if ($this->offer_to && $on->gt($this->offer_to->copy()->endOfDay())) return false;
        return true;
    }

    /** Bonus days a purchase made today would receive (0 when offer absent/expired/not started). */
    public function bonusDaysToday(?Carbon $on = null): int
    {
        return $this->offerActive($on) ? (int) $this->offer_bonus_days : 0;
    }

    /** Human label, e.g. "+15 days free" or "Diwali Offer · +30 days free". */
    public function offerText(): ?string
    {
        if (!$this->hasOffer()) return null;
        $days = (int) $this->offer_bonus_days;
        $free = $days % 30 === 0 && $days >= 30
            ? '+' . ($days / 30) . ' month' . ($days > 30 ? 's' : '') . ' free'
            : "+{$days} days free";
        return $this->offer_label ? "{$this->offer_label} · {$free}" : $free;
    }

    /** Serialised offer block for JSON clients. */
    public function getOfferAttribute(): ?array
    {
        if (!$this->hasOffer()) return null;
        return [
            'bonus_days' => (int) $this->offer_bonus_days,
            'label'      => $this->offer_label,
            'from'       => $this->offer_from?->toDateString(),
            'to'         => $this->offer_to?->toDateString(),
            'active'     => $this->offerActive(),
            'text'       => $this->offerText(),
        ];
    }

    // ── Relationships ─────────────────────────────────────────────

    public function traineeDetails()
    {
        return $this->hasMany(TraineeDetail::class, 'membership_plan');
    }

    public function memberCount()
    {
        return $this->traineeDetails()->count();
    }
}
