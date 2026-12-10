<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Enquiry extends Model
{
    use SoftDeletes;

    protected $table = 'enquiries';

    protected $fillable = [
        'parent_id', 'name', 'phone', 'email', 'gender', 'age', 'address',
        'source', 'referred_by', 'interested_plan_id', 'goal', 'budget', 'expected_join_date', 'preferred_time',
        'status', 'priority', 'next_follow_up_at', 'last_contacted_at', 'followup_count',
        'trial_start', 'trial_end', 'lost_reason', 'notes',
        'assigned_to', 'created_by', 'converted_member_id', 'converted_at',
    ];

    protected $casts = [
        'age' => 'integer',
        'budget' => 'decimal:2',
        'followup_count' => 'integer',
        'expected_join_date' => 'date',
        'trial_start' => 'date',
        'trial_end' => 'date',
        'next_follow_up_at' => 'datetime',
        'last_contacted_at' => 'datetime',
        'converted_at' => 'datetime',
    ];

    protected $appends = ['status_label', 'is_overdue', 'days_in_pipeline'];

    // ---------------- Catalogues (single source of truth for web + app) ----------------

    public const STATUSES = [
        'new'         => 'New',
        'contacted'   => 'Contacted',
        'follow_up'   => 'Follow-up',
        'trial'       => 'Trial',
        'negotiation' => 'Negotiation',
        'converted'   => 'Converted',
        'lost'        => 'Lost',
    ];

    /** Statuses that mean the lead is still being worked. */
    public const OPEN_STATUSES = ['new', 'contacted', 'follow_up', 'trial', 'negotiation'];

    public const SOURCES = [
        'walk_in'   => 'Walk-in',
        'call'      => 'Phone call',
        'whatsapp'  => 'WhatsApp',
        'instagram' => 'Instagram',
        'facebook'  => 'Facebook',
        'google'    => 'Google / Maps',
        'referral'  => 'Referral',
        'website'   => 'Website',
        'justdial'  => 'JustDial',
        'other'     => 'Other',
    ];

    public const PRIORITIES = ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'];

    public const LOST_REASONS = [
        'price'          => 'Price too high',
        'distance'       => 'Location / distance',
        'joined_other'   => 'Joined another gym',
        'not_interested' => 'Not interested',
        'no_response'    => 'No response',
        'timing'         => 'Timing not suitable',
        'other'          => 'Other',
    ];

    public const FOLLOWUP_TYPES = [
        'call'     => 'Call',
        'whatsapp' => 'WhatsApp',
        'visit'    => 'Gym visit',
        'email'    => 'Email',
        'note'     => 'Note',
    ];

    public const FOLLOWUP_OUTCOMES = [
        'interested'     => 'Interested',
        'call_back'      => 'Asked to call back',
        'not_reachable'  => 'Not reachable',
        'visited'        => 'Visited gym',
        'trial_booked'   => 'Trial booked',
        'negotiating'    => 'Negotiating price',
        'not_interested' => 'Not interested',
    ];

    public static function catalog(): array
    {
        return [
            'statuses'          => self::STATUSES,
            'open_statuses'     => self::OPEN_STATUSES,
            'sources'           => self::SOURCES,
            'priorities'        => self::PRIORITIES,
            'lost_reasons'      => self::LOST_REASONS,
            'followup_types'    => self::FOLLOWUP_TYPES,
            'followup_outcomes' => self::FOLLOWUP_OUTCOMES,
        ];
    }

    // ---------------- Relations ----------------

    public function followups()
    {
        return $this->hasMany(EnquiryFollowup::class, 'enquiry_id')->orderByDesc('created_at');
    }

    public function interestedPlan()
    {
        return $this->belongsTo(Membership::class, 'interested_plan_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function member()
    {
        return $this->belongsTo(User::class, 'converted_member_id');
    }

    // ---------------- Scopes ----------------

    public function scopeForGym($q, int $parentId)
    {
        return $q->where('parent_id', $parentId);
    }

    public function scopeOpen($q)
    {
        return $q->whereIn('status', self::OPEN_STATUSES);
    }

    public function scopeDueToday($q)
    {
        return $q->open()->whereDate('next_follow_up_at', now('Asia/Kolkata')->toDateString());
    }

    public function scopeOverdue($q)
    {
        return $q->open()->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<', now('Asia/Kolkata')->startOfDay());
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') return $q;
        return $q->where(function ($w) use ($term) {
            $w->where('name', 'like', "%{$term}%")
              ->orWhere('phone', 'like', "%{$term}%")
              ->orWhere('email', 'like', "%{$term}%")
              ->orWhere('goal', 'like', "%{$term}%");
        });
    }

    // ---------------- Accessors ----------------

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function getIsOverdueAttribute(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true)
            && $this->next_follow_up_at
            && $this->next_follow_up_at->lt(now('Asia/Kolkata')->startOfDay());
    }

    public function getDaysInPipelineAttribute(): int
    {
        $end = $this->converted_at ?: ($this->status === 'lost' ? $this->updated_at : now());
        return $this->created_at ? (int) $this->created_at->diffInDays($end) : 0;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /** Normalise phone to 10 digits for duplicate checks. */
    public static function normalizePhone(?string $phone): string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($d) === 12 && str_starts_with($d, '91')) $d = substr($d, 2);
        if (strlen($d) === 11 && str_starts_with($d, '0')) $d = substr($d, 1);
        return $d;
    }
}
