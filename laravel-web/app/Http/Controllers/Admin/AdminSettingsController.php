<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use App\Models\Setting;
use App\Models\DeviceToken;
use App\Models\PushDeliveryLog;
use App\Services\WhatsAppService;
use App\Services\FcmPushService;
use App\Services\PhoneIdentityService;
use App\Services\GoogleAuthenticatorService;
use App\Services\AcquisitionSourceService;
use App\Support\PlatformMaintenance;
use App\Support\PlatformOperationMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class AdminSettingsController extends BaseController
{
    /**
     * Platform settings page
     */
    public function index()
    {
        // SMTP settings
        $smtp = [
            'SERVER_HOST' => Setting::getValue('SERVER_HOST', 1, ''),
            'SERVER_PORT' => Setting::getValue('SERVER_PORT', 1, ''),
            'SERVER_USERNAME' => Setting::getValue('SERVER_USERNAME', 1, ''),
            'SERVER_PASSWORD' => Setting::getValue('SERVER_PASSWORD', 1, '') ? '••••••••' : '',
            'SERVER_DRIVER' => Setting::getValue('SERVER_DRIVER', 1, ''),
            'FROM_EMAIL' => Setting::getValue('FROM_EMAIL', 1, ''),
            'FROM_NAME' => Setting::getValue('FROM_NAME', 1, ''),
        ];

        // WhatsApp settings
        $whatsapp = [
            'api_url' => config('services.whatsapp.api_url', ''),
            'api_token' => config('services.whatsapp.api_token', ''),
            'phone_number_id' => config('services.whatsapp.phone_number_id', ''),
        ];

        // Platform settings
        $platform = [
            'app_name' => Setting::getValue('app_name', 1, 'GymXBook'),
            'app_version' => Setting::getValue('app_version', 1, '1.2.4'),
            'app_download_url' => Setting::getValue('app_download_url', 1, ''),
            'force_update' => Setting::getValue('force_update', 1, '0'),
            'update_message' => Setting::getValue('update_message', 1, 'A new version of GymXBook is available.'),
            'ios_app_version' => Setting::getValue('ios_app_version', 1, ''),
            'ios_app_download_url' => Setting::getValue('ios_app_download_url', 1, ''),
            'ios_force_update' => Setting::getValue('ios_force_update', 1, '0'),
            'ios_update_message' => Setting::getValue('ios_update_message', 1, ''),
            'support_email' => Setting::getValue('support_email', 1, 'support@gymxbook.com'),
            'support_phone' => Setting::getValue('support_phone', 1, ''),
            'website' => Setting::getValue('website', 1, 'https://gymxbook.com'),
            // Guided trial
            'trial_offer_percent' => Setting::getValue('trial_offer_percent', 1, '30'),
            'trial_nudge_whatsapp' => Setting::getValue('trial_nudge_whatsapp', 1, '0'),
            'site_favicon' => Setting::getValue('site_favicon', 1, ''),
        ];

        $maintenance = [
            'enabled' => Setting::getValue('maintenance_enabled', 1, '0'),
            'title' => Setting::getValue('maintenance_title', 1, 'GymXBook is under maintenance'),
            'message' => Setting::getValue('maintenance_message', 1, 'We are upgrading GymXBook to serve you better. Please wait until maintenance is complete.'),
            'start_at' => PlatformMaintenance::toInputValue(Setting::getValue('maintenance_start_at', 1, '')),
            'end_at' => PlatformMaintenance::toInputValue(Setting::getValue('maintenance_end_at', 1, '')),
            'status' => PlatformMaintenance::status(),
        ];

        $superAdmin = auth()->user();
        $security = [
            'super_admin_2fa_enabled' => Setting::getValue('super_admin_2fa_enabled', 1, '0'),
            'google_authenticator_enabled' => Setting::getValue('super_admin_google_auth_enabled', 1, '0'),
            'google_authenticator_configured' => !empty($superAdmin?->twofa_secret),
            'operation_mode' => PlatformOperationMode::value(),
            'super_admin_phone' => $superAdmin?->phone_number ?? '',
        ];

        $acquisitionSources = AcquisitionSourceService::all();
        $fcmDiagnostics = app(FcmPushService::class)->diagnostics();
        $fcmDeviceTokens = DeviceToken::with('user:id,name,email,type')
            ->orderByDesc('last_seen_at')
            ->limit(50)
            ->get();
        $fcmDeliveryLogs = PushDeliveryLog::with('user:id,name,email')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
        // Recent WhatsApp sends (all gyms) — lets Super Admin see Meta's exact error text.
        try {
            $whatsappLogs = \App\Models\WhatsAppLog::orderByDesc('id')->limit(15)->get();
        } catch (\Throwable $e) {
            $whatsappLogs = collect();
        }
        return view('admin.settings.index', compact('smtp', 'whatsapp', 'platform', 'maintenance', 'security', 'acquisitionSources', 'fcmDiagnostics', 'fcmDeviceTokens', 'fcmDeliveryLogs', 'whatsappLogs'));
    }

    /**
     * Update SMTP settings
     */
    public function updateSmtp(Request $request)
    {
        $fields = ['SERVER_HOST', 'SERVER_PORT', 'SERVER_USERNAME', 'SERVER_PASSWORD', 'SERVER_DRIVER', 'FROM_EMAIL', 'FROM_NAME'];

        foreach ($fields as $field) {
            if ($request->has($field)) {
                $value = $request->$field;
                if ($field === 'SERVER_PASSWORD' && ($value === '••••••••' || $value === '')) continue;
                Setting::setValue($field, $value, 1);
            }
        }

        return redirect()->route('admin.settings.index')->with('success', 'SMTP settings updated');
    }

    /**
     * Update platform settings
     */
    public function updatePlatform(Request $request)
    {
        if ($request->has('run_system_update')) {
            return $this->runSystemUpdateFromSettings();
        }

        $fields = ['app_name', 'app_version', 'app_download_url', 'force_update', 'update_message',
                   'ios_app_version', 'ios_app_download_url', 'ios_force_update', 'ios_update_message',
                   'support_email', 'support_phone', 'website',
                   'trial_offer_percent', 'trial_nudge_whatsapp'];

        foreach ($fields as $field) {
            if ($request->has($field)) {
                $value = $request->input($field);

                // Empty optional fields arrive as null because of Laravel middleware.
                // settings.value is not nullable, so save empty string instead.
                if ($value === null) {
                    $value = '';
                }

                if ($field === 'force_update' || $field === 'ios_force_update' || $field === 'trial_nudge_whatsapp') {
                    $value = $request->boolean($field) ? '1' : '0';
                }
                if ($field === 'trial_offer_percent') {
                    $value = (string) max(0, min(90, (int) $value)); // 0 disables the offer
                }

                Setting::setValue($field, $value, 1);
            }
        }

        return redirect()->route('admin.settings.index')->with('success', 'Platform settings updated');
    }

    /**
     * Upload the site favicon (shown on super admin, gym panel, login and
     * maintenance pages). Saved to public/uploads/branding/ so no storage
     * symlink is required on shared hosting.
     */
    public function updateFavicon(Request $request)
    {
        if ($request->boolean('remove_favicon')) {
            $this->deleteFaviconFile(Setting::getValue('site_favicon', 1, ''));
            Setting::setValue('site_favicon', '', 1);
            return redirect()->route('admin.settings.index')->with('success', 'Favicon removed. Browser default will be used.');
        }

        $request->validate([
            'favicon' => 'required|file|mimes:png,ico,jpg,jpeg,svg,webp|max:1024',
        ], [
            'favicon.mimes' => 'Favicon must be a PNG, ICO, SVG, JPG or WEBP file.',
            'favicon.max' => 'Favicon must be smaller than 1 MB.',
        ]);

        $file = $request->file('favicon');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $dir = public_path('uploads/branding');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (!is_writable($dir)) {
            return redirect()->route('admin.settings.index')->with('error', 'Folder public/uploads/branding is not writable. Create it via file manager with permission 755.');
        }

        $old = Setting::getValue('site_favicon', 1, '');
        $name = 'favicon-' . time() . '.' . $ext;   // timestamp busts browser cache
        $file->move($dir, $name);
        $this->deleteFaviconFile($old);

        Setting::setValue('site_favicon', 'uploads/branding/' . $name, 1);

        return redirect()->route('admin.settings.index')->with('success', 'Favicon updated. Hard-refresh (Ctrl+Shift+R) if your browser still shows the old icon.');
    }

    private function deleteFaviconFile(?string $relative): void
    {
        if ($relative && str_starts_with($relative, 'uploads/branding/')) {
            $path = public_path($relative);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function runSystemUpdateFromSettings()
    {
        @set_time_limit(300);
        $output = [];
        $ok = true;

        try {
            \Artisan::call('migrate', ['--force' => true]);
            $output[] = trim(\Artisan::output()) ?: 'php artisan migrate completed.';

            $repair = [];
            if (!\Schema::hasTable('staff_roles')) {
                \Schema::create('staff_roles', function ($table) {
                    $table->id();
                    $table->unsignedBigInteger('parent_id');
                    $table->string('name');
                    $table->text('description')->nullable();
                    $table->boolean('is_system')->default(false);
                    $table->tinyInteger('status')->default(1);
                    $table->timestamps();
                    $table->unique(['parent_id', 'name']);
                    $table->index('parent_id');
                    $table->index('status');
                });
                $repair[] = 'Created staff_roles table.';
            }
            if (!\Schema::hasTable('staff_role_permissions')) {
                \Schema::create('staff_role_permissions', function ($table) {
                    $table->id();
                    $table->unsignedBigInteger('staff_role_id');
                    $table->string('permission_key', 120);
                    $table->timestamps();
                    $table->unique(['staff_role_id', 'permission_key'], 'staff_role_permissions_role_permission_unique');
                    $table->index('staff_role_id');
                    $table->index('permission_key');
                });
                $repair[] = 'Created staff_role_permissions table.';
            }
            if (!\Schema::hasTable('activity_logs')) {
                \Schema::create('activity_logs', function ($table) {
                    $table->id();
                    $table->unsignedBigInteger('parent_id')->default(0);
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('user_type', 30)->nullable();
                    $table->string('module', 80);
                    $table->string('action', 80);
                    $table->string('record_type', 120)->nullable();
                    $table->unsignedBigInteger('record_id')->nullable();
                    $table->text('description')->nullable();
                    $table->json('before_json')->nullable();
                    $table->json('after_json')->nullable();
                    $table->string('ip', 60)->nullable();
                    $table->text('user_agent')->nullable();
                    $table->timestamps();
                    $table->index('parent_id');
                    $table->index('user_id');
                    $table->index(['module', 'action']);
                    $table->index(['record_type', 'record_id']);
                    $table->index('created_at');
                });
                $repair[] = 'Created activity_logs table.';
            }
            if (\Schema::hasTable('users')) {
                $columns = [
                    'staff_role_id' => function ($table) { $table->unsignedBigInteger('staff_role_id')->nullable()->after('parent_id')->index(); },
                    'last_login_at' => function ($table) { $table->timestamp('last_login_at')->nullable()->after('email_verified_at'); },
                    'last_login_ip' => function ($table) { $table->string('last_login_ip', 60)->nullable()->after('last_login_at'); },
                    'last_login_user_agent' => function ($table) { $table->text('last_login_user_agent')->nullable()->after('last_login_ip'); },
                    'password_changed_at' => function ($table) { $table->timestamp('password_changed_at')->nullable()->after('last_login_user_agent'); },
                ];
                foreach ($columns as $column => $callback) {
                    if (!\Schema::hasColumn('users', $column)) {
                        \Schema::table('users', function ($table) use ($callback) { $callback($table); });
                        $repair[] = 'Added users.' . $column . ' column.';
                    }
                }
            }

            foreach ($repair as $line) $output[] = $line;
            \Artisan::call('optimize:clear');
            $output[] = 'Cache cleared.';
        } catch (\Throwable $e) {
            $ok = false;
            $output[] = 'Update failed: ' . $e->getMessage();
        }

        return redirect()
            ->route('admin.settings.index')
            ->with($ok ? 'success' : 'error', $ok ? 'Database update completed.' : 'Database update failed.')
            ->with('system_update_output', implode("\n\n", array_filter($output)));
    }

    public function testFcm(Request $request)
    {
        $data = $request->validate(['device_token_id' => 'required|integer|exists:device_tokens,id']);
        $device = DeviceToken::findOrFail($data['device_token_id']);
        $fcm = app(FcmPushService::class);
        $diagnostics = $fcm->diagnostics();
        if (!$diagnostics['configured']) {
            return redirect()->route('admin.settings.index')->with('fcm_test_result', ['success' => false, 'message' => 'FCM is not configured', 'diagnostics' => $diagnostics]);
        }
        $result = $fcm->sendToToken($device->token, 'GymXBook FCM Test', 'If you see this, Firebase push notifications are working.', [
            'type' => 'fcm_test',
            'route' => 'notifications',
        ]);
        $invalidRemoved = !empty($result['invalid']);
        if ($invalidRemoved) $device->delete();
        return redirect()->route('admin.settings.index')->with('fcm_test_result', [
            'success' => (bool) ($result['success'] ?? false),
            'message' => $result['success'] ?? false
                ? 'FCM request accepted by Firebase.'
                : ($invalidRemoved ? 'Invalid FCM token removed. Login again on that device to register a fresh token.' : ($result['error'] ?? 'FCM delivery failed')),
            'diagnostics' => $diagnostics,
            'device_user' => $device->user?->email,
        ]);
    }

    public function updateAcquisitionSources(Request $request)
    {
        $sources = collect($request->input('sources', []))->map(function ($source) {
            $key = strtolower(preg_replace('/[^a-z0-9_]/', '_', trim((string) ($source['key'] ?? ''))));
            $label = trim((string) ($source['label'] ?? ''));
            return ['key' => $key, 'label' => $label, 'enabled' => !empty($source['enabled'])];
        })->filter(fn ($source) => $source['key'] !== '' && $source['label'] !== '')->unique('key')->values()->all();
        if (!$sources) return back()->with('error', 'Keep at least one acquisition source.');
        AcquisitionSourceService::save($sources);
        return redirect()->route('admin.settings.index')->with('success', 'Acquisition sources updated');
    }

    public function updateOperationMode(Request $request)
    {
        $data = $request->validate(['operation_mode' => 'required|in:debug,production']);
        Setting::setValue('platform_operation_mode', $data['operation_mode'], 1);
        return redirect()->route('admin.settings.index')->with('success', 'Platform mode changed to ' . ucfirst($data['operation_mode']));
    }

    public function updateProfile(Request $request)
    {
        $admin = auth()->user();
        if (!$admin) {
            return redirect()->route('admin.login');
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $admin->id,
        ]);

        $name = trim($data['name']);
        $email = strtolower(trim($data['email']));

        // Write directly by primary key so model events / guarded attributes /
        // duplicate-account resolution can never silently skip the update.
        \DB::table('users')->where('id', $admin->id)->update([
            'name' => $name,
            'email' => $email,
            'updated_at' => now(),
        ]);

        // Re-read from DB and refresh the session user so the page reflects it.
        $fresh = \DB::table('users')->where('id', $admin->id)->first(['name', 'email']);
        $admin->setRawAttributes(array_merge($admin->getAttributes(), [
            'name' => $fresh->name ?? $name,
            'email' => $fresh->email ?? $email,
        ]), true);
        auth()->setUser($admin);

        if (($fresh->name ?? null) !== $name || ($fresh->email ?? null) !== $email) {
            return redirect()->route('admin.settings.index')
                ->with('error', 'Profile save did not persist (DB now has name="' . ($fresh->name ?? '') . '", email="' . ($fresh->email ?? '') . '"). Check DB permissions/triggers on users table.');
        }

        return redirect()->route('admin.settings.index')->with('success', 'Super Admin profile updated (' . $name . ', ' . $email . ')');
    }

    public function updatePassword(Request $request)
    {
        $admin = auth()->user();
        $data = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);
        if (!Hash::check($data['current_password'], $admin->password)) {
            return back()->with('error', 'Current password is incorrect');
        }
        $admin->tokens()->delete();
        $admin->update(['password' => Hash::make($data['new_password'])]);
        return redirect()->route('admin.settings.index')->with('success', 'Password updated. Other app sessions were revoked.');
    }

    public function setupGoogleAuthenticator(Request $request)
    {
        $admin = auth()->user();
        $service = app(GoogleAuthenticatorService::class);
        $secret = $service->generateSecret();
        session(['admin_google_auth_setup_secret' => $secret]);
        $uri = $service->provisioningUri('GymXBook Super Admin', $admin->email, $secret);
        return response()->json(['success' => true, 'secret' => $secret, 'uri' => $uri]);
    }

    public function confirmGoogleAuthenticator(Request $request)
    {
        $request->validate(['code' => 'required|digits:6']);
        $secret = session('admin_google_auth_setup_secret');
        if (!$secret || !app(GoogleAuthenticatorService::class)->verify($secret, $request->code)) {
            return response()->json(['success' => false, 'error' => 'Invalid Google Authenticator code'], 422);
        }
        $admin = auth()->user();
        $admin->forceFill(['twofa_secret' => Crypt::encryptString($secret)])->save();
        $admin->refresh();
        if (empty($admin->twofa_secret)) {
            return response()->json(['success' => false, 'error' => 'Could not securely save Google Authenticator setup'], 500);
        }
        Setting::setValue('super_admin_google_auth_enabled', '1', 1);
        session()->forget('admin_google_auth_setup_secret');
        return response()->json(['success' => true, 'message' => 'Google Authenticator enabled']);
    }

    public function disableGoogleAuthenticator(Request $request)
    {
        $request->validate(['code' => 'required|digits:6']);
        $admin = auth()->user();
        try { $secret = Crypt::decryptString((string) $admin->twofa_secret); } catch (\Throwable $e) { $secret = ''; }
        if (!$secret || !app(GoogleAuthenticatorService::class)->verify($secret, $request->code)) {
            return response()->json(['success' => false, 'error' => 'Invalid Google Authenticator code'], 422);
        }
        $admin->update(['twofa_secret' => null]);
        Setting::setValue('super_admin_google_auth_enabled', '0', 1);
        return response()->json(['success' => true, 'message' => 'Google Authenticator disabled']);
    }

    public function updateSecurity(Request $request)
    {
        Setting::setValue('super_admin_2fa_enabled', $request->boolean('super_admin_2fa_enabled') ? '1' : '0', 1);

        $phone = preg_replace('/[^0-9]/', '', (string) $request->input('super_admin_phone', ''));
        if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
            $phone = substr($phone, 2);
        }

        if ($request->boolean('super_admin_2fa_enabled')) {
            if (strlen($phone) !== 10 || !preg_match('/^[6-9][0-9]{9}$/', $phone)) {
                return redirect()->route('admin.settings.index')
                    ->with('error', 'Super Admin 2FA requires a valid 10-digit WhatsApp phone number.');
            }
        }

        $user = auth()->user();
        if ($user && $phone !== '') {
            if (!app(PhoneIdentityService::class)->isAvailable($phone, (int) $user->id)) {
                return redirect()->route('admin.settings.index')->with('error', PhoneIdentityService::DUPLICATE_MESSAGE);
            }
            $user->update(['phone_number' => $phone]);
        }

        return redirect()->route('admin.settings.index')->with('success', 'Security settings updated');
    }

    public function updateMaintenance(Request $request)
    {
        Setting::setValue('maintenance_enabled', $request->boolean('maintenance_enabled') ? '1' : '0', 1);
        Setting::setValue('maintenance_title', $request->input('maintenance_title', 'GymXBook is under maintenance'), 1);
        Setting::setValue('maintenance_message', $request->input('maintenance_message', 'We are upgrading GymXBook to serve you better. Please wait until maintenance is complete.'), 1);
        Setting::setValue('maintenance_start_at', PlatformMaintenance::normalizeInputDate($request->input('maintenance_start_at', '')), 1);
        Setting::setValue('maintenance_end_at', PlatformMaintenance::normalizeInputDate($request->input('maintenance_end_at', '')), 1);

        return redirect()->route('admin.settings.index')->with('success', 'Maintenance settings updated');
    }

    /**
     * Test SMTP connection
     */
    public function testSmtp(Request $request)
    {
        $request->validate([
            'test_email' => 'required|email|max:255',
        ]);

        $host = Setting::getValue('SERVER_HOST', 1, '');
        $port = (int) Setting::getValue('SERVER_PORT', 1, 587);
        $username = Setting::getValue('SERVER_USERNAME', 1, '');
        $password = Setting::getValue('SERVER_PASSWORD', 1, '');
        $driver = Setting::getValue('SERVER_DRIVER', 1, 'smtp') ?: 'smtp';
        $fromEmail = Setting::getValue('FROM_EMAIL', 1, $username ?: 'no-reply@gymxbook.com');
        $fromName = Setting::getValue('FROM_NAME', 1, 'GymXBook');
        $encryption = $port === 465 ? 'ssl' : ($port === 587 ? 'tls' : null);

        if ($driver === 'smtp' && ($host === '' || $port <= 0 || $fromEmail === '')) {
            return redirect()->route('admin.settings.index')->with('error', 'SMTP host, port and from email are required before testing.');
        }

        try {
            config([
                'mail.default' => $driver,
                'mail.mailers.smtp' => [
                    'transport' => 'smtp',
                    'host' => $host,
                    'port' => $port,
                    'encryption' => $encryption,
                    'username' => $username ?: null,
                    'password' => $password ?: null,
                    'timeout' => 20,
                    'auth_mode' => null,
                ],
                'mail.from.address' => $fromEmail,
                'mail.from.name' => $fromName,
            ]);

            \Illuminate\Support\Facades\Mail::raw(
                "SMTP test successful.\n\nThis email was sent from GymXBook Super Admin at " . now('Asia/Kolkata')->format('d M Y, h:i A') . '.',
                function ($message) use ($request, $fromEmail, $fromName) {
                    $message->from($fromEmail, $fromName)
                        ->to($request->input('test_email'))
                        ->subject('GymXBook SMTP Test');
                }
            );

            return redirect()->route('admin.settings.index')->with('success', 'SMTP test email sent successfully to ' . $request->input('test_email'));
        } catch (\Throwable $e) {
            return redirect()->route('admin.settings.index')->with('error', 'SMTP test failed: ' . $e->getMessage());
        }
    }

    /**
     * SUPERADMIN: Test WhatsApp API (Meta Cloud API)
     * Supports selecting real approved templates + parameters.
     */
    public function testWhatsApp(Request $request)
    {
        $request->validate([
            'test_phone' => 'required|string',
            'template'   => 'required|string',
        ]);

        $phone    = $request->input('test_phone');
        $template = $request->input('template');
        $pid      = 1; // superadmin

        $whatsapp = new WhatsAppService();

        if (!$whatsapp->isConfigured()) {
            return redirect()->route('admin.settings.index')
                ->with('error', 'WhatsApp is not configured. Check WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_API_TOKEN in .env');
        }

        $result = [];

        switch ($template) {
            case 'gymxbook_member_welcome':
                $result = $whatsapp->sendMemberWelcome(
                    $phone,
                    $request->input('member_name', 'Test Member'),
                    $request->input('gym_name', 'Test Gym'),
                    $request->input('expiry', now()->addDays(30)->format('d-m-Y')),
                    $pid
                );
                break;

            case 'gymxbook_member_renew':
                $result = $whatsapp->sendMemberRenew(
                    $phone,
                    $request->input('member_name', 'Test Member'),
                    $request->input('gym_name', 'Test Gym'),
                    $request->input('expiry', now()->addDays(30)->format('d-m-Y')),
                    $request->input('amount', 999),
                    $pid
                );
                break;

            case 'gymxbook_member_expired':
                $result = $whatsapp->sendMemberExpired(
                    $phone,
                    $request->input('member_name', 'Test Member'),
                    $request->input('expiry', now()->subDays(5)->format('d-m-Y')),
                    $pid
                );
                break;

            case 'gxb_user_welcome':
                // New gym-owner account confirmation (platform number, 2 params)
                $result = $whatsapp->sendOwnerWelcome(
                    $phone,
                    $request->input('owner_name', 'Test Owner'),
                    $request->input('gym_name', 'Test Gym')
                );
                break;

            case 'otp':
            case 'gymxbook_otp':
                // === EXACT MATCH FOR YOUR APPROVED TEMPLATE ===
                // Using configurable OTP template (WHATSAPP_OTP_TEMPLATE_NAME)
                // Supported: 'otp' (legacy) OR 'gymxbook_otp' (new approved template)
                //
                // Template details (from user):
                //   name: 'gymxbook_otp'  (or 'otp')
                //   description: 'OTP verification - {{1}} is your verification code'
                //   Has Copy Code button (coupon_code)
                //
                // We use the dedicated sendOtp() method (it uses $this->otpTemplateName).
                // This builds the EXACT payload: body + button.copy_code (index '0' as string)
                $otp = $request->input('otp_code') ?: $request->input('otp') ?: '123456';
                $result = $whatsapp->sendOtp($phone, $otp, $pid);
                break;

            default: // custom fallback
                $message = $request->input('test_message', 'Hello from GymXBook SuperAdmin!');
                $result = $whatsapp->sendTemplate(
                    $phone,
                    'custom',
                    'en',
                    [$message],
                    $pid,
                    'SuperAdmin Test'
                );
                break;
        }

        if (!empty($result['success'])) {
            return redirect()->route('admin.settings.index')->with('success', 
                '✅ Template "' . $template . '" sent successfully to ' . $phone . 
                ' (Message ID: ' . ($result['message_id'] ?? 'N/A') . ')'
            );
        }

        $error = $result['error'] ?? 'Unknown error';
        $fullMsg = '❌ WhatsApp test failed (' . $template . '): ' . $error;

        if (!empty($result['http_status'])) {
            $fullMsg .= ' (HTTP ' . $result['http_status'] . ')';
        }
        if (!empty($result['raw']['error'])) {
            $metaErr = $result['raw']['error'];
            $fullMsg .= ' — Meta: code ' . ($metaErr['code'] ?? '?')
                . (isset($metaErr['error_data']['details']) ? ' · ' . $metaErr['error_data']['details'] : '')
                . (isset($metaErr['error_user_msg']) ? ' · ' . $metaErr['error_user_msg'] : '');
        }

        // Special hint for the very common 132001 error
        if (str_contains($error, '132001') || str_contains($error, 'Template name does not exist')) {
            $fullMsg .= "\n\n🔧 Most common cause: Template ('otp' or 'gymxbook_otp') is approved but for a DIFFERENT Phone Number ID than WHATSAPP_PHONE_NUMBER_ID in .env.\n";
            $fullMsg .= "→ In Meta Business Suite → WhatsApp → Message Templates, check the EXACT template name ('gymxbook_otp' preferred) and the Phone Number it is approved for.\n";
            $fullMsg .= "→ Update .env WHATSAPP_OTP_TEMPLATE_NAME=gymxbook_otp (or 'otp') + WHATSAPP_PHONE_NUMBER_ID=...\n";
            $fullMsg .= "→ Then run: php artisan config:clear\n";
        }

        return redirect()->route('admin.settings.index')->with('error', $fullMsg);
    }

    /**
     * SUPERADMIN: Quick connection/auth test for WhatsApp
     */
    public function testWhatsAppConnection()
    {
        $whatsapp = new WhatsAppService();

        if (!$whatsapp->isConfigured()) {
            return redirect()->route('admin.settings.index')
                ->with('error', 'WhatsApp is not configured in .env');
        }

        $result = $whatsapp->testConnection();

        if (!empty($result['success'])) {
            return redirect()->route('admin.settings.index')->with('success', 
                '✅ WhatsApp API Connection OK — Phone: ' . ($result['display_phone_number'] ?? $result['phone_number_id'])
            );
        }

        // Build rich error message with hints from service
        $msg = '❌ WhatsApp Connection Failed: ' . ($result['error'] ?? 'Unknown');

        if (!empty($result['hint'])) {
            $msg .= "\n\n💡 " . $result['hint'];
        }
        if (!empty($result['next_step'])) {
            $msg .= "\n\n➡️ " . $result['next_step'];
        }
        if (!empty($result['full_error'])) {
            $msg .= "\n\nRaw: " . json_encode($result['full_error']);
        }

        // Always append the standard fix for this common error
        $msg .= "\n\n🔧 **Standard Fix for this error:**\n";
        $msg .= "1. Go to https://business.facebook.com/settings/system-users\n";
        $msg .= "2. Select your app's System User\n";
        $msg .= "3. Click 'Generate New Token'\n";
        $msg .= "4. Choose 'Never expire'\n";
        $msg .= "5. Select the WhatsApp Business account permissions\n";
        $msg .= "6. Copy the new token\n";
        $msg .= "7. Update WHATSAPP_API_TOKEN in .env\n";
        $msg .= "8. Run: php artisan config:clear";

        return redirect()->route('admin.settings.index')->with('error', $msg);
    }

    /**
     * SUPERADMIN: Full WhatsApp diagnostic (calls diagnose())
     */
    public function diagnoseWhatsApp()
    {
        $whatsapp = new WhatsAppService();

        $result = $whatsapp->diagnose();

        $message = "WhatsApp Diagnosis:\n\n";
        $message .= "Configured: " . ($result['service']['isConfigured'] ? 'YES' : 'NO') . "\n";
        $message .= "Phone ID: " . ($result['service']['phoneNumberId'] ?? 'MISSING') . "\n";
        $message .= "Token length: " . ($result['service']['accessToken_length'] ?? 0) . "\n\n";

        if (!empty($result['connection_test'])) {
            $ct = $result['connection_test'];
            $message .= "Connection Test: " . ($ct['success'] ? 'SUCCESS' : 'FAILED') . "\n";
            if (!empty($ct['error'])) $message .= "Error: " . $ct['error'] . "\n";
            if (!empty($ct['hint'])) $message .= "Hint: " . $ct['hint'] . "\n";
        }

        return redirect()->route('admin.settings.index')->with('info', nl2br($message));
    }
}
