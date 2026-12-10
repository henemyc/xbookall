<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Super Admin broadcast scheduled for later (push + in-app).
 * Dispatched by ScheduledNotificationService::dispatchDue().
 */
class ScheduledNotification extends Model
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_SENT      = 'sent';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_FAILED    = 'failed';

    protected $fillable = [
        'title', 'message', 'type', 'gym_ids', 'scheduled_at',
        'status', 'sent_count', 'sent_at', 'error', 'created_by',
    ];

    protected $casts = [
        'gym_ids'      => 'array',
        'scheduled_at' => 'datetime',
        'sent_at'      => 'datetime',
    ];

    public function scopePending($q)
    {
        return $q->where('status', self::STATUS_PENDING);
    }

    public function scopeDue($q)
    {
        return $q->pending()->where('scheduled_at', '<=', now());
    }

    public function getRecipientLabelAttribute(): string
    {
        $ids = $this->gym_ids ?: [];
        return $ids ? count($ids) . ' selected gym' . (count($ids) === 1 ? '' : 's') : 'All active gyms';
    }
}
