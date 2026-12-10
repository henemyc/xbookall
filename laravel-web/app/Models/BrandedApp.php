<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * A white-label / custom branded build of the Flutter app (different package
 * name, icon, theme) that shares this backend but must receive its OWN
 * app-update version + download link instead of the default GymXBook one.
 */
class BrandedApp extends Model
{
    /** Template keys the platform sends. Values = default (global) template names. */
    public const WHATSAPP_TEMPLATE_KEYS = [
        'member_welcome' => 'gymxbook_member_welcome',
        'member_renew'   => 'gymxbook_member_renew',
        'member_expired' => 'gymxbook_member_expired',
        'otp'            => null, // resolved from env WHATSAPP_OTP_TEMPLATE_NAME
    ];

    protected $fillable = [
        'name',
        'package_name',
        'app_version',
        'download_url',
        'force_update',
        'update_message',
        'is_active',
        'notes',
        'whatsapp_enabled',
        'whatsapp_phone_number_id',
        'whatsapp_display_number',
        'whatsapp_waba_id',
        'whatsapp_access_token',
        'whatsapp_api_version',
        'whatsapp_templates',
        'whatsapp_otp_from_branded',
    ];

    protected $casts = [
        'force_update' => 'boolean',
        'is_active' => 'boolean',
        'whatsapp_enabled' => 'boolean',
        'whatsapp_otp_from_branded' => 'boolean',
        'whatsapp_templates' => 'array',
    ];

    protected $hidden = ['whatsapp_access_token'];

    // ---- WhatsApp access token: always stored encrypted ------------------

    public function setWhatsappAccessTokenAttribute($value): void
    {
        $value = trim((string) $value);
        $this->attributes['whatsapp_access_token'] = $value === '' ? null : \Illuminate\Support\Facades\Crypt::encryptString($value);
    }

    /** Decrypted token, or null when not set (→ use global token). */
    public function whatsappToken(): ?string
    {
        $raw = $this->attributes['whatsapp_access_token'] ?? null;
        if (!$raw) {
            return null;
        }
        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($raw);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function hasOwnWhatsappToken(): bool
    {
        return !empty($this->attributes['whatsapp_access_token'] ?? null);
    }

    /** Template name override for a key (member_welcome / member_renew / member_expired / otp), or null. */
    public function whatsappTemplate(string $key): ?string
    {
        $t = $this->whatsapp_templates ?: [];
        $v = trim((string) ($t[$key] ?? ''));
        return $v !== '' ? $v : null;
    }

    /**
     * Fully resolved WhatsApp sender config for this branded app, or null when
     * the branded sender is not enabled / not configured.
     */
    public function whatsappSender(): ?array
    {
        if (!$this->whatsapp_enabled || empty($this->whatsapp_phone_number_id)) {
            return null;
        }
        return [
            'branded_app_id'  => (int) $this->id,
            'branded_app'     => $this->name,
            'phone_number_id' => (string) $this->whatsapp_phone_number_id,
            'display_number'  => (string) ($this->whatsapp_display_number ?? ''),
            'access_token'    => $this->whatsappToken(),           // null → global
            'api_version'     => $this->whatsapp_api_version ?: null, // null → global
            'otp_from_branded'=> (bool) $this->whatsapp_otp_from_branded,
            'templates'       => [
                'member_welcome' => $this->whatsappTemplate('member_welcome'),
                'member_renew'   => $this->whatsappTemplate('member_renew'),
                'member_expired' => $this->whatsappTemplate('member_expired'),
                'otp'            => $this->whatsappTemplate('otp'),
            ],
        ];
    }

    /**
     * Resolve the branded WhatsApp sender for a gym owner id (the $parentId
     * every WhatsAppService call already passes). Null → use global sender.
     * Cached per request to avoid repeated lookups in loops (expiry cron).
     */
    public static function whatsappSenderForGym(int $parentId): ?array
    {
        static $cache = [];
        if ($parentId <= 0) {
            return null;
        }
        if (array_key_exists($parentId, $cache)) {
            return $cache[$parentId];
        }
        $cache[$parentId] = null;
        try {
            if (!static::tableReady() || !Schema::hasColumn('users', 'branded_app_id') || !Schema::hasColumn('branded_apps', 'whatsapp_enabled')) {
                return null;
            }
            $owner = User::find($parentId);
            $id = static::ownerBrandedAppId($owner);
            if ($id <= 0) {
                return null;
            }
            $app = static::where('id', $id)->where('is_active', true)->first();
            $cache[$parentId] = $app?->whatsappSender();
        } catch (\Throwable $e) {
            $cache[$parentId] = null;
        }
        return $cache[$parentId];
    }

    /**
     * Gym owners (users.type = admin) assigned to this branded app.
     */
    public function gyms()
    {
        return $this->hasMany(User::class, 'branded_app_id');
    }

    public static function normalizePackage(?string $package): string
    {
        return strtolower(trim((string) $package));
    }

    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable('branded_apps');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Resolve the branded app for an authenticated user (gym owner or their
     * staff/trainer/member) via users.branded_app_id on the gym owner.
     * This needs NO change in the delivered app build.
     */
    public static function findActiveForUser(?User $user): ?self
    {
        $id = static::ownerBrandedAppId($user);
        if ($id <= 0 || !static::tableReady()) {
            return null;
        }
        try {
            return static::where('id', $id)->where('is_active', true)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Gym owner user id for any user (owner itself, or staff/trainer/member's parent). */
    public static function ownerIdFor(?User $user): int
    {
        if (!$user) {
            return 0;
        }
        if (in_array($user->type, ['admin', 'owner'], true)) {
            return (int) $user->id;
        }
        return (int) ($user->parent_id ?: 0);
    }

    /**
     * users.branded_app_id of the gym owner for this user. Also checks the
     * user's own row, and any duplicate owner accounts sharing the same
     * phone/email (legacy data), so the Super Admin link is found either way.
     */
    public static function ownerBrandedAppId(?User $user): int
    {
        if (!$user) {
            return 0;
        }
        try {
            if (!Schema::hasColumn('users', 'branded_app_id')) {
                return 0;
            }
            $ids = [];
            if ((int) ($user->branded_app_id ?? 0) > 0) {
                return (int) $user->branded_app_id;
            }
            $ownerId = static::ownerIdFor($user);
            if ($ownerId > 0 && $ownerId !== (int) $user->id) {
                $owner = User::find($ownerId);
                if ($owner && (int) ($owner->branded_app_id ?? 0) > 0) {
                    return (int) $owner->branded_app_id;
                }
                $user = $owner ?: $user;
            }
            // Legacy duplicate owner accounts (same phone/email, different id)
            $phone = preg_replace('/[^0-9]/', '', (string) $user->phone_number);
            if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
                $phone = substr($phone, 2);
            }
            if ($phone === '' && empty($user->email)) {
                return 0;
            }
            $dup = User::whereIn('type', ['admin', 'owner'])
                ->whereNotNull('branded_app_id')
                ->where('branded_app_id', '>', 0)
                ->where(function ($q) use ($user, $phone) {
                    if ($phone !== '') {
                        $q->where('phone_number', 'like', '%' . $phone);
                    }
                    if (!empty($user->email)) {
                        $q->orWhere('email', $user->email);
                    }
                })
                ->first();
            return (int) ($dup->branded_app_id ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Resolve using every available signal: explicit package name first
     * (new builds), then the logged-in user's gym assignment (old builds).
     */
    public static function resolve(?string $package, ?User $user): ?self
    {
        return static::findActiveByPackage($package) ?: static::findActiveForUser($user);
    }

    /**
     * Find the active branded app config for a package name, or null when the
     * caller is the default app (or the table does not exist yet).
     */
    public static function findActiveByPackage(?string $package): ?self
    {
        $package = static::normalizePackage($package);
        if ($package === '') {
            return null;
        }
        try {
            if (!Schema::hasTable('branded_apps')) {
                return null;
            }
            return static::where('package_name', $package)->where('is_active', true)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
