<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppBanner extends Model
{
    protected $table = 'app_banners';

    protected $fillable = [
        'name', 'type', 'image_path', 'title', 'subtitle', 'button_label', 'gradient', 'icon',
        'action_type', 'action_value', 'is_active', 'pinned', 'sort_order', 'frequency', 'dismissible',
        'starts_at', 'ends_at', 'targeting',
    ];

    protected $casts = [
        'is_active'   => 'boolean',
        'pinned'      => 'boolean',
        'dismissible' => 'boolean',
        'starts_at'   => 'datetime',
        'ends_at'     => 'datetime',
        'targeting'   => 'array',
    ];

    public const GRADIENTS = ['fire' => 'Fire (orange)', 'dark' => 'Dark charcoal', 'purple' => 'Purple', 'green' => 'Green', 'blue' => 'Blue'];

    /** Known in-app routes the app can open from a banner tap. */
    public const ROUTES = [
        '/subscription' => 'Subscription / Plans',
        '/refer-earn'   => 'Refer & Earn',
        '/enquiries'    => 'Enquiries',
        '/members'      => 'Members',
        '/attendance'   => 'Attendance',
        '/reports'      => 'Reports',
        '/settings'     => 'Settings',
        '/whatsapp'     => 'WhatsApp settings',
    ];

    public function imageUrl(): ?string
    {
        return $this->image_path ? url($this->image_path) : null;
    }

    /** Scheduled / Live / Ended / Paused for the admin list. */
    public function stateLabel(): string
    {
        if (!$this->is_active) return 'Paused';
        $now = now();
        if ($this->starts_at && $now->lt($this->starts_at)) return 'Scheduled';
        if ($this->ends_at && $now->gt($this->ends_at)) return 'Ended';
        return 'Live';
    }

    public function stats()
    {
        return $this->hasMany(AppBannerStat::class, 'banner_id');
    }
}
