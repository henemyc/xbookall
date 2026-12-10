<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EnquiryFollowup extends Model
{
    protected $table = 'enquiry_followups';

    protected $fillable = [
        'enquiry_id', 'parent_id', 'type', 'outcome', 'remark',
        'next_follow_up_at', 'status_after', 'created_by',
    ];

    protected $casts = [
        'next_follow_up_at' => 'datetime',
    ];

    protected $appends = ['type_label', 'outcome_label'];

    public function enquiry()
    {
        return $this->belongsTo(Enquiry::class, 'enquiry_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return Enquiry::FOLLOWUP_TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function getOutcomeLabelAttribute(): ?string
    {
        return $this->outcome ? (Enquiry::FOLLOWUP_OUTCOMES[$this->outcome] ?? ucfirst(str_replace('_', ' ', $this->outcome))) : null;
    }
}
