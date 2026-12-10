@extends('admin.layouts.app')

@section('title', 'Settings')

@push('styles')
<style>
    .settings-hero {
        background: linear-gradient(135deg, #111827 0%, #1e1b4b 55%, #4c1d95 100%);
        color: #fff;
        border-radius: 22px;
        padding: 26px;
        position: relative;
        overflow: hidden;
        box-shadow: 0 18px 45px rgba(76, 29, 149, 0.22);
    }
    .settings-hero::after {
        content: '';
        position: absolute;
        right: -70px;
        top: -70px;
        width: 220px;
        height: 220px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(255,255,255,0.20), transparent 62%);
    }
    .settings-tabs {
        background: #fff;
        border: 1px solid var(--border);
        border-radius: 18px;
        padding: 8px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    }
    .settings-tabs .nav-link {
        border: 0;
        color: var(--text-secondary);
        border-radius: 13px;
        font-weight: 700;
        padding: 12px 16px;
        font-size: 13px;
    }
    .settings-tabs .nav-link.active {
        color: #fff;
        background: linear-gradient(135deg, #8b5cf6, #7c3aed);
        box-shadow: 0 8px 18px rgba(139, 92, 246, 0.28);
    }
    .settings-panel {
        background: #fff;
        border: 1px solid var(--border);
        border-radius: 20px;
        padding: 24px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    }
    .settings-card-title {
        font-family: 'Space Grotesk', sans-serif;
        font-weight: 800;
        font-size: 18px;
        margin-bottom: 4px;
    }
    .settings-muted { color: var(--text-secondary); font-size: 13px; }
    .credential-box {
        background: #f8fafc;
        border: 1px solid var(--border);
        border-radius: 18px;
        padding: 16px;
    }
    .mini-info {
        padding: 14px;
        border-radius: 15px;
        background: #f8fafc;
        border: 1px solid var(--border);
    }
    .code-pill {
        background: #111827;
        color: #fff;
        border-radius: 8px;
        padding: 2px 7px;
        font-size: 12px;
    }
    .maintenance-preview {
        border-radius: 22px;
        padding: 22px;
        color: #fff;
        background: linear-gradient(135deg, #111827, #7c2d12);
        position: relative;
        overflow: hidden;
    }
    .maintenance-preview::after {
        content: '';
        position: absolute;
        right: -50px;
        top: -50px;
        width: 160px;
        height: 160px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(255,255,255,.18), transparent 65%);
    }
    .timer-box {
        background: rgba(255,255,255,.12);
        border: 1px solid rgba(255,255,255,.14);
        border-radius: 15px;
        padding: 12px;
        text-align: center;
        min-width: 80px;
    }
    .timer-box strong { font-family: 'Space Grotesk'; font-size: 24px; display: block; }
</style>
@endpush

@section('content')
<div class="settings-hero mb-4">
    <div class="position-relative" style="z-index:1">
        <div class="d-flex align-items-center gap-3">
            <div style="width:58px;height:58px;border-radius:18px;background:rgba(255,255,255,0.14);display:flex;align-items:center;justify-content:center;">
                <i class="bi bi-sliders" style="font-size:28px;"></i>
            </div>
            <div>
                <h3 class="mb-1" style="font-family:'Space Grotesk';font-weight:800;">Platform Settings</h3>
                <div style="opacity:.72;font-size:13px;">Manage app updates, SMTP, WhatsApp diagnostics and system information in one organized place.</div>
            </div>
        </div>
    </div>
</div>

<ul class="nav nav-pills settings-tabs mb-4" id="settingsTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="platform-tab" data-bs-toggle="pill" data-bs-target="#platform-pane" type="button" role="tab">
            <i class="bi bi-phone me-2"></i> App & Updates
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="security-tab" data-bs-toggle="pill" data-bs-target="#security-pane" type="button" role="tab">
            <i class="bi bi-shield-lock me-2"></i> Security
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="maintenance-tab" data-bs-toggle="pill" data-bs-target="#maintenance-pane" type="button" role="tab">
            <i class="bi bi-tools me-2"></i> Maintenance
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="smtp-tab" data-bs-toggle="pill" data-bs-target="#smtp-pane" type="button" role="tab">
            <i class="bi bi-envelope me-2"></i> SMTP
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="whatsapp-tab" data-bs-toggle="pill" data-bs-target="#whatsapp-pane" type="button" role="tab">
            <i class="bi bi-whatsapp me-2"></i> WhatsApp
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="system-tab" data-bs-toggle="pill" data-bs-target="#system-pane" type="button" role="tab">
            <i class="bi bi-info-circle me-2"></i> System
        </button>
    </li>
</ul>

<div class="tab-content" id="settingsTabsContent">
    <div class="tab-pane fade show active" id="platform-pane" role="tabpanel" tabindex="0">
        <div class="settings-panel">
            <div class="d-flex align-items-start justify-content-between mb-4">
                <div>
                    <div class="settings-card-title"><i class="bi bi-phone me-2 text-primary"></i> App Update Control</div>
                    <div class="settings-muted">Control Flutter app version, update link and force-update behavior shown inside the <strong>default GymXBook app</strong>.</div>
                    <div class="settings-muted mt-1"><i class="bi bi-info-circle me-1"></i> These settings do <strong>not</strong> apply to custom branded apps (e.g. <span class="code-pill">com.spartangymcc.app</span>). Manage those separately in <a href="{{ route('admin.branded-apps.index') }}">Branded Apps</a>.</div>
                </div>
                <div class="d-flex flex-column gap-1 align-items-end">
                    <span class="badge bg-success"><i class="bi bi-android2 me-1"></i>Android: {{ $platform['app_version'] }}</span>
                    <span class="badge bg-dark"><i class="bi bi-apple me-1"></i>iOS: {{ $platform['ios_app_version'] ?: $platform['app_version'] . ' (same as Android)' }}</span>
                </div>
            </div>

            <form action="{{ route('admin.settings.platform') }}" method="POST">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">App Name</label>
                        <input type="text" name="app_name" class="form-control" value="{{ $platform['app_name'] }}">
                    </div>
                </div>

                {{-- ANDROID --}}
                <div class="mini-info mt-3">
                    <div class="fw-bold mb-2"><i class="bi bi-android2 me-1 text-success"></i> Android (Play Store)</div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Latest Android Version</label>
                            <input type="text" name="app_version" class="form-control" value="{{ $platform['app_version'] }}" placeholder="1.2.74">
                            <div class="form-text">If installed version is lower, app shows Update Available.</div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Play Store / APK Link</label>
                            <input type="url" name="app_download_url" class="form-control" value="{{ $platform['app_download_url'] ?? '' }}" placeholder="https://play.google.com/store/apps/details?id=com.gymxbook.app">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Update Message</label>
                            <textarea name="update_message" class="form-control" rows="2">{{ $platform['update_message'] ?? 'A new version of GymXBook is available.' }}</textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label d-block">&nbsp;</label>
                            <div class="form-check form-switch">
                                <input type="hidden" name="force_update" value="0">
                                <input class="form-check-input" type="checkbox" name="force_update" value="1" id="forceUpdateSwitch" {{ ($platform['force_update'] ?? '0') == '1' ? 'checked' : '' }}>
                                <label class="form-check-label fw-bold" for="forceUpdateSwitch">Force update (Android)</label>
                            </div>
                            <div class="settings-muted mt-1">Users cannot dismiss the update sheet.</div>
                        </div>
                    </div>
                </div>

                {{-- iOS --}}
                <div class="mini-info mt-3">
                    <div class="fw-bold mb-2"><i class="bi bi-apple me-1"></i> iOS (App Store)</div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Latest iOS Version</label>
                            <input type="text" name="ios_app_version" class="form-control" value="{{ $platform['ios_app_version'] ?? '' }}" placeholder="leave blank = same as Android">
                            <div class="form-text">iOS releases lag behind Android (App Review). Set this only after the iOS build is live.</div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">App Store Link</label>
                            <input type="url" name="ios_app_download_url" class="form-control" value="{{ $platform['ios_app_download_url'] ?? '' }}" placeholder="https://apps.apple.com/app/id6831729001">
                            <div class="form-text">Blank = <span class="code-pill">https://apps.apple.com/app/id6831729001</span></div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">iOS Update Message</label>
                            <textarea name="ios_update_message" class="form-control" rows="2" placeholder="Blank = same message as Android">{{ $platform['ios_update_message'] ?? '' }}</textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label d-block">&nbsp;</label>
                            <div class="form-check form-switch">
                                <input type="hidden" name="ios_force_update" value="0">
                                <input class="form-check-input" type="checkbox" name="ios_force_update" value="1" id="iosForceUpdateSwitch" {{ ($platform['ios_force_update'] ?? '0') == '1' ? 'checked' : '' }}>
                                <label class="form-check-label fw-bold" for="iosForceUpdateSwitch">Force update (iOS)</label>
                            </div>
                            <div class="settings-muted mt-1">Independent of the Android switch.</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-md-4">
                        <label class="form-label">Support Email</label>
                        <input type="email" name="support_email" class="form-control" value="{{ $platform['support_email'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Support Phone</label>
                        <input type="text" name="support_phone" class="form-control" value="{{ $platform['support_phone'] }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Website</label>
                        <input type="url" name="website" class="form-control" value="{{ $platform['website'] }}">
                    </div>

                    <div class="col-12 mt-4">
                        <h6 class="fw-bold mb-1">Guided trial &amp; offer</h6>
                        <div class="text-muted small mb-2">Shown to trial gyms on the dashboard and paywall. Changes apply instantly to every trial gym.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Trial offer discount (%)</label>
                        <div class="input-group">
                            <input type="number" name="trial_offer_percent" min="0" max="90" step="1" class="form-control" value="{{ $platform['trial_offer_percent'] }}">
                            <span class="input-group-text">%</span>
                        </div>
                        <div class="form-text">Off any 12-month plan while the trial offer is live. Set 0 to disable the offer.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label d-block">Trial nudges on WhatsApp</label>
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="trial_nudge_whatsapp" value="1" id="trialNudgeWa" {{ $platform['trial_nudge_whatsapp'] === '1' ? 'checked' : '' }}>
                            <label class="form-check-label" for="trialNudgeWa">Also send trial nudges via WhatsApp (template <code>gxb_trial_nudge</code>)</label>
                        </div>
                    </div>
                </div>
                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-2"></i> Save App Settings
                    </button>
                </div>
            </form>
        </div>

        {{-- Favicon --}}
        @php
            $favicon = $platform['site_favicon'] ?? '';
            $faviconUrl = $favicon ? (str_starts_with($favicon, 'http') ? $favicon : url($favicon)) : '';
        @endphp
        <div class="settings-panel mt-4">
            <div class="settings-card-title"><i class="bi bi-star me-2 text-primary"></i> Website Favicon</div>
            <div class="settings-muted mb-3">The small icon shown in the browser tab for the Super Admin panel, Gym Owner panel, login and maintenance pages.</div>

            <div class="d-flex flex-wrap align-items-center gap-4">
                <div class="text-center">
                    <div class="border rounded-3 d-flex align-items-center justify-content-center bg-light" style="width:88px;height:88px;">
                        @if($faviconUrl)
                            <img src="{{ $faviconUrl }}?v={{ time() }}" alt="Favicon" style="max-width:64px;max-height:64px;">
                        @else
                            <i class="bi bi-image text-muted" style="font-size:28px;"></i>
                        @endif
                    </div>
                    <div class="settings-muted mt-1" style="font-size:11px;">{{ $faviconUrl ? 'Current' : 'Not set' }}</div>
                </div>

                <form action="{{ url('/admin/settings/favicon') }}" method="POST" enctype="multipart/form-data" class="flex-grow-1" style="min-width:260px;max-width:520px;">
                    @csrf
                    <label class="form-label">Upload new favicon</label>
                    <input type="file" name="favicon" class="form-control" accept=".png,.ico,.svg,.jpg,.jpeg,.webp" required>
                    <div class="form-text">PNG / ICO / SVG, square, 32×32 to 512×512 px, under 1 MB. Saved to <span class="code-pill">public/uploads/branding/</span>.</div>
                    <div class="mt-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-upload me-2"></i> Upload Favicon</button>
                    </div>
                </form>

                @if($faviconUrl)
                    <form action="{{ url('/admin/settings/favicon') }}" method="POST" onsubmit="return confirm('Remove the current favicon?');">
                        @csrf
                        <input type="hidden" name="remove_favicon" value="1">
                        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1"></i> Remove</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="security-pane" role="tabpanel" tabindex="0">
        <div class="settings-panel">
            <div class="d-flex align-items-start justify-content-between mb-4 gap-3 flex-wrap">
                <div>
                    <div class="settings-card-title"><i class="bi bi-shield-lock me-2 text-danger"></i> Super Admin Security</div>
                    <div class="settings-muted">Enable WhatsApp OTP verification after Super Admin password login.</div>
                </div>
                <span class="badge {{ ($security['super_admin_2fa_enabled'] ?? '0') == '1' ? 'bg-success' : 'bg-secondary' }} px-3 py-2">
                    {{ ($security['super_admin_2fa_enabled'] ?? '0') == '1' ? '2FA Enabled' : '2FA Disabled' }}
                </span>
            </div>

            <form action="{{ route('admin.settings.security') }}" method="POST">
                @csrf
                <div class="row g-3">
                    <div class="col-lg-5">
                        <div class="mini-info h-100">
                            <div class="form-check form-switch">
                                <input type="hidden" name="super_admin_2fa_enabled" value="0">
                                <input class="form-check-input" type="checkbox" name="super_admin_2fa_enabled" value="1" id="superAdmin2faSwitch" {{ ($security['super_admin_2fa_enabled'] ?? '0') == '1' ? 'checked' : '' }}>
                                <label class="form-check-label fw-bold" for="superAdmin2faSwitch">Require WhatsApp OTP after password</label>
                            </div>
                            <div class="settings-muted mt-2">When enabled, Super Admin must verify a 6-digit WhatsApp OTP before accessing the dashboard.</div>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <label class="form-label">Super Admin WhatsApp Phone</label>
                        <input type="text" name="super_admin_phone" class="form-control" value="{{ $security['super_admin_phone'] ?? '' }}" maxlength="10" inputmode="numeric" placeholder="10-digit mobile number">
                        <div class="form-text">Required before enabling 2FA. OTP uses your configured WhatsApp Cloud API template.</div>
                    </div>
                </div>
                <div class="mt-4">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-2"></i> Save Security Settings</button>
                </div>
            </form>
            <hr class="my-5">

            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="settings-card-title"><i class="bi bi-person-gear me-2 text-primary"></i> Super Admin Profile</div>
                    <div class="settings-muted mb-3">Update the account used to access this platform.</div>
                    <form action="{{ route('admin.settings.profile') }}" method="POST">
                        @csrf
                        <div class="mb-3"><label class="form-label">Name</label><input class="form-control" name="name" value="{{ auth()->user()->name }}" required></div>
                        <div class="mb-3"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="{{ auth()->user()->email }}" required></div>
                        <button class="btn btn-outline-primary" type="submit"><i class="bi bi-save me-2"></i>Save Profile</button>
                    </form>
                </div>
                <div class="col-lg-6">
                    <div class="settings-card-title"><i class="bi bi-key me-2 text-warning"></i> Change Password</div>
                    <div class="settings-muted mb-3">Use a strong password of at least 8 characters.</div>
                    <form action="{{ route('admin.settings.password') }}" method="POST">
                        @csrf
                        <div class="mb-3"><label class="form-label">Current Password</label><input class="form-control" type="password" name="current_password" required></div>
                        <div class="mb-3"><label class="form-label">New Password</label><input class="form-control" type="password" name="new_password" minlength="8" required></div>
                        <div class="mb-3"><label class="form-label">Confirm New Password</label><input class="form-control" type="password" name="new_password_confirmation" minlength="8" required></div>
                        <button class="btn btn-outline-warning" type="submit"><i class="bi bi-shield-check me-2"></i>Update Password</button>
                    </form>
                </div>
            </div>

            <hr class="my-5">
            <div class="settings-card-title"><i class="bi bi-google me-2 text-danger"></i> Google Authenticator</div>
            <div class="settings-muted mb-3">Google Authenticator is the primary login verification method when enabled. WhatsApp OTP stays available as fallback if Google Authenticator is not configured.</div>
            <div id="googleAuthStatus" class="mb-3">
                @if(($security['google_authenticator_configured'] ?? false))
                    <span class="badge bg-success px-3 py-2">Google Authenticator Enabled</span>
                @elseif(($security['google_authenticator_enabled'] ?? '0') === '1')
                    <span class="badge bg-warning text-dark px-3 py-2">Setup Incomplete</span>
                @else
                    <span class="badge bg-secondary px-3 py-2">Google Authenticator Not Enabled</span>
                @endif
            </div>
            <div id="googleAuthSetup" class="d-none border rounded-4 p-4 mb-3 bg-light">
                <div class="row align-items-center g-3">
                    <div class="col-md-auto"><div id="googleAuthQr"></div></div>
                    <div class="col">
                        <strong>1. Scan this QR code in Google Authenticator</strong>
                        <div class="small text-muted mt-2">Or manually enter this secret:</div>
                        <code id="googleAuthSecret" class="d-block mt-1"></code>
                        <div class="input-group mt-3"><input class="form-control" id="googleAuthCode" maxlength="6" inputmode="numeric" placeholder="Enter 6-digit code"><button class="btn btn-primary" type="button" id="confirmGoogleAuth">Verify & Enable</button></div>
                    </div>
                </div>
            </div>
            @if(($security['google_authenticator_configured'] ?? false))
                <div class="input-group" style="max-width:440px"><input class="form-control" id="disableGoogleAuthCode" maxlength="6" inputmode="numeric" placeholder="Current Google Authenticator code"><button class="btn btn-outline-danger" type="button" id="disableGoogleAuth">Disable Google Authenticator</button></div>
            @else
                <button class="btn btn-primary" type="button" id="setupGoogleAuth"><i class="bi bi-qr-code me-2"></i>{{ ($security['google_authenticator_enabled'] ?? '0') === '1' ? 'Restart Google Authenticator Setup' : 'Set Up Google Authenticator' }}</button>
            @endif
        </div>
    </div>

    <div class="tab-pane fade" id="maintenance-pane" role="tabpanel" tabindex="0">
        <div class="settings-panel">
            <div class="d-flex align-items-start justify-content-between mb-4 gap-3 flex-wrap">
                <div>
                    <div class="settings-card-title"><i class="bi bi-tools me-2 text-warning"></i> Platform Maintenance Mode</div>
                    <div class="settings-muted">Control maintenance for the Gym Owner web panel and Flutter app from Super Admin.</div>
                </div>
                @php
                    $mStatus = $maintenance['status'] ?? [];
                @endphp
                @if(!empty($mStatus['active']))
                    <span class="badge bg-danger px-3 py-2">Active Now</span>
                @elseif(!empty($mStatus['scheduled']))
                    <span class="badge bg-warning text-dark px-3 py-2">Scheduled</span>
                @else
                    <span class="badge bg-success px-3 py-2">Live</span>
                @endif
            </div>

            <div class="row g-4">
                <div class="col-lg-7">
                    <form action="{{ route('admin.settings.maintenance') }}" method="POST">
                        @csrf
                        <div class="mini-info mb-3">
                            <div class="form-check form-switch">
                                <input type="hidden" name="maintenance_enabled" value="0">
                                <input class="form-check-input" type="checkbox" name="maintenance_enabled" value="1" id="maintenanceEnabled" {{ ($maintenance['enabled'] ?? '0') == '1' ? 'checked' : '' }}>
                                <label class="form-check-label fw-bold" for="maintenanceEnabled">Enable maintenance mode</label>
                            </div>
                            <div class="settings-muted mt-2">Super Admin remains accessible. Gym web panel and Flutter app show a smooth countdown screen.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Maintenance Title</label>
                            <input type="text" name="maintenance_title" class="form-control" value="{{ $maintenance['title'] ?? '' }}" placeholder="GymXBook is under maintenance">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">User Message</label>
                            <textarea name="maintenance_message" rows="4" class="form-control" placeholder="We are upgrading GymXBook to serve you better.">{{ $maintenance['message'] ?? '' }}</textarea>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Start Time <small class="text-muted">IST</small></label>
                                <input type="datetime-local" name="maintenance_start_at" id="maintenanceStartAt" class="form-control" value="{{ $maintenance['start_at'] ?? '' }}">
                                <div class="form-text">Leave blank to start immediately.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">End Time <small class="text-muted">IST</small></label>
                                <input type="datetime-local" name="maintenance_end_at" id="maintenanceEndAt" class="form-control" value="{{ $maintenance['end_at'] ?? '' }}">
                                <div class="form-text">Users see countdown until this time.</div>
                            </div>
                        </div>
                        <div class="d-flex gap-2 flex-wrap mt-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="setMaintenanceWindow(30)">Next 30 min</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="setMaintenanceWindow(60)">Next 1 hour</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="setMaintenanceWindow(120)">Next 2 hours</button>
                        </div>
                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary"><i class="bi bi-save me-2"></i> Save Maintenance Settings</button>
                        </div>
                    </form>
                </div>
                <div class="col-lg-5">
                    <div class="maintenance-preview h-100">
                        <div class="position-relative" style="z-index:1">
                            <div class="small" style="opacity:.72">User Preview</div>
                            <h4 class="mt-2" style="font-family:'Space Grotesk';font-weight:800;">{{ $maintenance['title'] ?? 'GymXBook is under maintenance' }}</h4>
                            <p style="opacity:.78;font-size:13px;line-height:1.55;">{{ $maintenance['message'] ?? 'We are upgrading GymXBook to serve you better.' }}</p>
                            <div class="d-flex gap-2 flex-wrap mt-3" id="adminMaintenanceTimer" data-end="{{ $mStatus['end_at'] ?? '' }}">
                                <div class="timer-box"><strong id="adminMh">00</strong><span>Hours</span></div>
                                <div class="timer-box"><strong id="adminMm">00</strong><span>Minutes</span></div>
                                <div class="timer-box"><strong id="adminMs">00</strong><span>Seconds</span></div>
                            </div>
                            <div class="mt-3 small" style="opacity:.72">
                                Expected back: {{ !empty($mStatus['end_at']) ? \Carbon\Carbon::parse($mStatus['end_at'])->timezone('Asia/Kolkata')->format('d M Y, h:i A') : 'Not set' }}
                            </div>
                            <div class="mt-3 p-3 rounded" style="background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.14);font-size:12px;">
                                When the timer finishes, users will see <strong>“We are live now”</strong> and can refresh automatically/manual.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="smtp-pane" role="tabpanel" tabindex="0">
        <div class="settings-panel">
            <div class="settings-card-title"><i class="bi bi-envelope me-2 text-info"></i> SMTP Settings</div>
            <div class="settings-muted mb-4">Configure email sending credentials used by GymXBook.</div>

            <form action="{{ route('admin.settings.smtp') }}" method="POST">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">SMTP Host</label>
                        <input type="text" name="SERVER_HOST" class="form-control" value="{{ $smtp['SERVER_HOST'] }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Port</label>
                        <input type="text" name="SERVER_PORT" class="form-control" value="{{ $smtp['SERVER_PORT'] }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Driver</label>
                        <select name="SERVER_DRIVER" class="form-select">
                            <option value="smtp" {{ $smtp['SERVER_DRIVER'] === 'smtp' ? 'selected' : '' }}>SMTP</option>
                            <option value="sendmail" {{ $smtp['SERVER_DRIVER'] === 'sendmail' ? 'selected' : '' }}>Sendmail</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Username</label>
                        <input type="text" name="SERVER_USERNAME" class="form-control" value="{{ $smtp['SERVER_USERNAME'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Password</label>
                        <input type="password" name="SERVER_PASSWORD" class="form-control" value="{{ $smtp['SERVER_PASSWORD'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">From Email</label>
                        <input type="email" name="FROM_EMAIL" class="form-control" value="{{ $smtp['FROM_EMAIL'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">From Name</label>
                        <input type="text" name="FROM_NAME" class="form-control" value="{{ $smtp['FROM_NAME'] }}">
                    </div>
                </div>
                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-2"></i> Save SMTP Settings
                    </button>
                </div>
            </form>

            <div class="credential-box mt-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div>
                        <h6 class="mb-1"><i class="bi bi-send-check me-2 text-success"></i> Test SMTP</h6>
                        <div class="settings-muted">Send a real test email using the saved SMTP settings.</div>
                    </div>
                    <form action="{{ route('admin.settings.smtp.test') }}" method="POST" class="d-flex gap-2 flex-wrap align-items-center">
                        @csrf
                        <input type="email" name="test_email" class="form-control" style="min-width:260px;" value="{{ auth()->user()->email ?? $smtp['FROM_EMAIL'] }}" placeholder="Enter test email" required>
                        <button type="submit" class="btn btn-outline-success">
                            <i class="bi bi-plug me-1"></i> Send Test Email
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="whatsapp-pane" role="tabpanel" tabindex="0">
        <div class="settings-panel">
            <div class="settings-card-title"><i class="bi bi-whatsapp me-2 text-success"></i> WhatsApp Diagnostics</div>
            <div class="settings-muted mb-4">Super Admin tools only. App settings test section has been removed.</div>

            <div class="row g-3 mb-4">
                <div class="col-md-4"><div class="mini-info"><div class="settings-muted">API URL</div><strong>{{ $whatsapp['api_url'] }}</strong></div></div>
                <div class="col-md-4"><div class="mini-info"><div class="settings-muted">Token</div><strong>{{ $whatsapp['api_token'] ? 'Configured' : 'Not set' }}</strong></div></div>
                <div class="col-md-4"><div class="mini-info"><div class="settings-muted">Phone Number ID</div><strong>{{ $whatsapp['phone_number_id'] ?: 'Not set' }}</strong></div></div>
            </div>

            <form action="{{ route('admin.settings.whatsapp.test') }}" method="POST" id="waTemplateForm">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Test Phone Number <small class="text-muted">with country code</small></label>
                        <input type="text" name="test_phone" class="form-control" value="919876543210" placeholder="919876543210" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Select Template</label>
                        <select name="template" class="form-select" id="waTemplateSelect" required onchange="toggleWaParams()">
                            <option value="gymxbook_member_welcome">gymxbook_member_welcome</option>
                            <option value="gymxbook_member_renew">gymxbook_member_renew</option>
                            <option value="gymxbook_member_expired">gymxbook_member_expired</option>
                            <option value="gymxbook_otp">gymxbook_otp</option>
                            <option value="gxb_user_welcome">gxb_user_welcome (new gym owner)</option>
                            <option value="custom">Custom / Free Text</option>
                        </select>
                    </div>
                </div>

                <div id="waParamsWelcome" class="wa-params mt-3">
                    <div class="row g-2">
                        <div class="col-md-4"><input type="text" name="member_name" class="form-control form-control-sm" value="John Doe" placeholder="Member Name"></div>
                        <div class="col-md-4"><input type="text" name="gym_name" class="form-control form-control-sm" value="Iron Paradise Gym" placeholder="Gym Name"></div>
                        <div class="col-md-4"><input type="text" name="expiry" class="form-control form-control-sm" value="{{ now()->addDays(30)->format('d-m-Y') }}" placeholder="Expiry"></div>
                    </div>
                </div>

                <div id="waParamsRenew" class="wa-params d-none mt-3">
                    <div class="row g-2">
                        <div class="col-md-3"><input type="text" name="member_name" class="form-control form-control-sm" value="Jane Smith" placeholder="Member"></div>
                        <div class="col-md-3"><input type="text" name="gym_name" class="form-control form-control-sm" value="Iron Paradise Gym" placeholder="Gym"></div>
                        <div class="col-md-3"><input type="text" name="expiry" class="form-control form-control-sm" value="{{ now()->addDays(90)->format('d-m-Y') }}" placeholder="Expiry"></div>
                        <div class="col-md-3"><input type="number" name="amount" class="form-control form-control-sm" value="2499" placeholder="Amount"></div>
                    </div>
                </div>

                <div id="waParamsExpired" class="wa-params d-none mt-3">
                    <div class="row g-2">
                        <div class="col-md-6"><input type="text" name="member_name" class="form-control form-control-sm" value="Alex Kumar" placeholder="Member"></div>
                        <div class="col-md-6"><input type="text" name="expiry" class="form-control form-control-sm" value="{{ now()->subDays(3)->format('d-m-Y') }}" placeholder="Expiry"></div>
                    </div>
                </div>

                <div id="waParamsOtp" class="wa-params d-none mt-3">
                    <label class="form-label small">OTP Code</label>
                    <input type="text" name="otp_code" class="form-control form-control-sm" value="654321" maxlength="6">
                    <div class="form-text">Sent as body + copy_code button coupon code.</div>
                </div>

                <div id="waParamsOwnerWelcome" class="wa-params d-none mt-3">
                    <div class="row g-2">
                        <div class="col-md-6"><input type="text" name="owner_name" class="form-control form-control-sm" value="Rahul" placeholder="Owner Name (name)"></div>
                        <div class="col-md-6"><input type="text" name="gym_name" class="form-control form-control-sm" value="Nexa Fitness" placeholder="Gym Name (gym_name)"></div>
                    </div>
                    <div class="form-text">Sent from the platform number. Tries language en → en_US → en_GB automatically.</div>
                </div>

                <div id="waParamsCustom" class="wa-params d-none mt-3">
                    <label class="form-label small">Custom Message</label>
                    <textarea name="test_message" class="form-control form-control-sm" rows="2">Hello from GymXBook SuperAdmin! This is a custom test.</textarea>
                </div>

                <div class="mt-4 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-success"><i class="bi bi-whatsapp me-2"></i> Send Template</button>
                </div>
            </form>

            <div class="mt-3 d-flex gap-2 flex-wrap">
                <form action="{{ route('admin.settings.whatsapp.test-connection') }}" method="POST">@csrf<button type="submit" class="btn btn-outline-success"><i class="bi bi-plug me-1"></i> Test Connection</button></form>
                <form action="{{ route('admin.settings.whatsapp.diagnose') }}" method="POST">@csrf<button type="submit" class="btn btn-outline-primary"><i class="bi bi-bug me-1"></i> Full Diagnose</button></form>
            </div>

            {{-- Recent WhatsApp log (all gyms) --}}
            <div class="mt-4">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <strong><i class="bi bi-journal-text me-1"></i> Recent WhatsApp sends</strong>
                    <span class="settings-muted small">Last 15 · newest first</span>
                </div>
                @if(empty($whatsappLogs) || $whatsappLogs->isEmpty())
                    <div class="mini-info small text-muted">No WhatsApp messages logged yet.</div>
                @else
                <div class="table-responsive" style="max-height:360px;overflow:auto;border:1px solid rgba(148,163,184,.25);border-radius:12px;">
                    <table class="table table-sm align-middle mb-0" style="font-size:12px;">
                        <thead class="table-light" style="position:sticky;top:0;">
                            <tr><th>Time</th><th>To</th><th>Template</th><th>Status</th><th>Meta response / error</th></tr>
                        </thead>
                        <tbody>
                        @foreach($whatsappLogs as $wl)
                            @php
                                $resp = $wl->response;
                                $decoded = is_string($resp) ? json_decode($resp, true) : (is_array($resp) ? $resp : null);
                                $short = '';
                                if (is_array($decoded)) {
                                    if (!empty($decoded['error'])) {
                                        $e = $decoded['error'];
                                        $short = 'code ' . ($e['code'] ?? '?') . ' · ' . ($e['error_data']['details'] ?? $e['message'] ?? '');
                                    } elseif (!empty($decoded['messages'][0]['id'])) {
                                        $short = 'accepted · ' . ($decoded['messages'][0]['message_status'] ?? 'queued');
                                    }
                                }
                                if ($short === '' && is_string($resp)) $short = \Illuminate\Support\Str::limit($resp, 140);
                                $when = '';
                                try { if ($wl->created_at) $when = \Carbon\Carbon::parse($wl->created_at)->timezone('Asia/Kolkata')->format('d M H:i'); } catch (\Throwable $ex) { $when = (string) $wl->created_at; }
                            @endphp
                            <tr>
                                <td class="text-nowrap">{{ $when }}</td>
                                <td class="font-monospace">{{ $wl->to_number }}</td>
                                <td class="font-monospace">{{ $wl->template_name }}</td>
                                <td>
                                    @if($wl->status === 'sent')<span class="badge bg-success">sent</span>
                                    @else<span class="badge bg-danger">{{ $wl->status }}</span>@endif
                                </td>
                                <td style="max-width:420px;word-break:break-word;">{{ $short ?: '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>

            <div class="mt-4 mini-info small">
                <strong class="text-danger">Token expired?</strong> Generate a new never-expire token in Meta Business Suite, update <span class="code-pill">WHATSAPP_API_TOKEN</span>, then run <span class="code-pill">php artisan config:clear</span>.
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="system-pane" role="tabpanel" tabindex="0">
        <div class="settings-panel mb-4">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                <div><div class="settings-card-title"><i class="bi bi-bell-fill me-2 text-primary"></i> FCM Push Diagnostics</div><div class="settings-muted">Test Firebase Cloud Messaging from this server to a registered device.</div></div>
                <span class="badge {{ $fcmDiagnostics['configured'] ? 'bg-success' : 'bg-danger' }} px-3 py-2">{{ $fcmDiagnostics['configured'] ? 'Configured' : 'Not Configured' }}</span>
            </div>
            <div class="row g-2 small mb-3">
                <div class="col-md-4"><div class="mini-info">Project: <strong>{{ $fcmDiagnostics['project_id'] ?: 'Missing' }}</strong></div></div>
                <div class="col-md-4"><div class="mini-info">Credential file: <strong>{{ $fcmDiagnostics['credential_exists'] ? 'Found' : 'Missing' }}</strong></div></div>
                <div class="col-md-4"><div class="mini-info">JSON: <strong>{{ $fcmDiagnostics['credential_json_valid'] ? 'Valid' : 'Invalid' }}</strong></div></div>
            </div>
            <form action="{{ route('admin.settings.fcm.test') }}" method="POST" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-9"><label class="form-label">Registered Device</label><select class="form-select" name="device_token_id" required><option value="">Select a device token</option>@foreach($fcmDeviceTokens as $device)<option value="{{ $device->id }}">{{ $device->user?->name ?? 'Unknown' }} — {{ $device->user?->email ?? 'Unknown' }} ({{ $device->platform }}, {{ $device->app_version }})</option>@endforeach</select></div>
                <div class="col-md-3"><button class="btn btn-primary w-100" type="submit"><i class="bi bi-send me-2"></i>Send Test</button></div>
            </form>
            @if(session('fcm_test_result'))
                @php
                    $fcmTest = session('fcm_test_result');
                @endphp
                <div class="alert {{ !empty($fcmTest['success']) ? 'alert-success' : 'alert-danger' }} mt-3"><strong>{{ !empty($fcmTest['success']) ? 'FCM Test Sent' : 'FCM Test Failed' }}</strong><br>{{ $fcmTest['message'] }}@if(!empty($fcmTest['device_user']))<br><small>Device user: {{ $fcmTest['device_user'] }}</small>@endif</div>
            @endif
            <div class="mt-4">
                <div class="small fw-bold mb-2">Recent Push Delivery History</div>
                <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>User</th><th>Category</th><th>Status</th><th>Time</th></tr></thead><tbody>@forelse($fcmDeliveryLogs as $log)<tr><td>{{ $log->user?->email ?? 'Unknown' }}</td><td>{{ $log->category }}</td><td><span class="badge {{ $log->status === 'sent' ? 'bg-success' : ($log->status === 'invalid_token' ? 'bg-warning text-dark' : 'bg-danger') }}">{{ $log->status }}</span>@if($log->error_message)<div class="small text-muted">{{ $log->error_message }}</div>@endif</td><td class="small">{{ $log->created_at?->diffForHumans() }}</td></tr>@empty<tr><td colspan="4" class="text-center text-muted">No push deliveries yet.</td></tr>@endforelse</tbody></table></div>
            </div>
        </div>
        <div class="settings-panel mb-4">
            <div class="settings-card-title"><i class="bi bi-toggles me-2 text-danger"></i> Platform Operation Mode</div>
            <div class="settings-muted mb-3">Production hides destructive controls and blocks delete endpoints. Debug enables controlled maintenance/deletion tools.</div>
            <form action="{{ route('admin.settings.operation-mode') }}" method="POST" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-6"><label class="form-label">Mode</label><select class="form-select" name="operation_mode"><option value="production" {{ ($security['operation_mode'] ?? 'production') === 'production' ? 'selected' : '' }}>Production</option><option value="debug" {{ ($security['operation_mode'] ?? '') === 'debug' ? 'selected' : '' }}>Debug</option></select></div>
                <div class="col-md-6"><button class="btn btn-danger" type="submit"><i class="bi bi-save me-2"></i>Save Operation Mode</button></div>
            </form>
        </div>
        <div class="settings-panel mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <div class="settings-card-title"><i class="bi bi-database-gear me-2 text-warning"></i> Database Update</div>
                    <div class="settings-muted">Use this after copying new Laravel files. It runs pending migrations and repairs critical staff-role tables/columns if missing.</div>
                </div>
                <form action="{{ route('admin.settings.platform') }}" method="POST" onsubmit="return confirm('Run database update now? Please make sure you have a DB backup.');">
                    @csrf
                    <input type="hidden" name="run_system_update" value="1">
                    <button class="btn btn-warning"><i class="bi bi-cloud-arrow-up me-2"></i>Update Database Now</button>
                </form>
            </div>
            @if(session('system_update_output'))
                <pre class="mt-3 p-3 rounded" style="background:#0f172a;color:#e5e7eb;white-space:pre-wrap;font-size:12px;max-height:260px;overflow:auto;">{{ session('system_update_output') }}</pre>
            @endif
        </div>

        <div class="settings-panel">
            <div class="settings-card-title"><i class="bi bi-info-circle me-2 text-primary"></i> System Info</div>
            <div class="settings-muted mb-4">Current server/runtime information.</div>
            @foreach([
                'PHP Version' => phpversion(),
                'Laravel Version' => app()->version(),
                'Database' => config('database.default'),
                'Environment' => app()->environment(),
                'Debug Mode' => config('app.debug') ? 'ON' : 'OFF',
            ] as $label => $value)
                <div class="d-flex justify-content-between py-3 border-bottom">
                    <span class="text-muted">{{ $label }}</span>
                    <strong>{{ $value }}</strong>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function pad2(v) { return String(v).padStart(2, '0'); }
function toLocalDatetimeValue(date) {
    const y = date.getFullYear();
    const m = pad2(date.getMonth() + 1);
    const d = pad2(date.getDate());
    const h = pad2(date.getHours());
    const min = pad2(date.getMinutes());
    return `${y}-${m}-${d}T${h}:${min}`;
}
function setMaintenanceWindow(minutes) {
    const start = new Date();
    const end = new Date(Date.now() + minutes * 60000);
    document.getElementById('maintenanceStartAt').value = toLocalDatetimeValue(start);
    document.getElementById('maintenanceEndAt').value = toLocalDatetimeValue(end);
    document.getElementById('maintenanceEnabled').checked = true;
}
function adminMaintenanceCountdown() {
    const box = document.getElementById('adminMaintenanceTimer');
    if (!box) return;
    const end = box.dataset.end;
    if (!end) return;
    const remaining = Math.max(0, new Date(end).getTime() - Date.now());
    const total = Math.floor(remaining / 1000);
    document.getElementById('adminMh').textContent = pad2(Math.floor(total / 3600));
    document.getElementById('adminMm').textContent = pad2(Math.floor((total % 3600) / 60));
    document.getElementById('adminMs').textContent = pad2(total % 60);
}
setInterval(adminMaintenanceCountdown, 1000);
adminMaintenanceCountdown();

function toggleWaParams() {
    const value = document.getElementById('waTemplateSelect').value;
    document.querySelectorAll('.wa-params').forEach(el => el.classList.add('d-none'));
    if (value === 'gymxbook_member_welcome') document.getElementById('waParamsWelcome').classList.remove('d-none');
    else if (value === 'gymxbook_member_renew') document.getElementById('waParamsRenew').classList.remove('d-none');
    else if (value === 'gymxbook_member_expired') document.getElementById('waParamsExpired').classList.remove('d-none');
    else if (value === 'gymxbook_otp' || value === 'otp') document.getElementById('waParamsOtp').classList.remove('d-none');
    else if (value === 'gxb_user_welcome') document.getElementById('waParamsOwnerWelcome').classList.remove('d-none');
    else document.getElementById('waParamsCustom').classList.remove('d-none');
}
document.addEventListener('DOMContentLoaded', toggleWaParams);


const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
const googleSetupButton = document.getElementById('setupGoogleAuth');
if (googleSetupButton) googleSetupButton.addEventListener('click', async () => {
    const res = await fetch('{{ Route::has('admin.settings.google-auth.setup') ? route('admin.settings.google-auth.setup') : url('admin/settings/google-auth/setup') }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } });
    const data = await res.json();
    if (!data.success) return alert(data.error || 'Could not set up Google Authenticator');
    document.getElementById('googleAuthSetup').classList.remove('d-none');
    document.getElementById('googleAuthSecret').textContent = data.secret;
    document.getElementById('googleAuthQr').innerHTML = '';
    new QRCode(document.getElementById('googleAuthQr'), { text: data.uri, width: 160, height: 160 });
    googleSetupButton.classList.add('d-none');
});

document.getElementById('confirmGoogleAuth')?.addEventListener('click', async () => {
    const code = document.getElementById('googleAuthCode').value;
    const res = await fetch('{{ Route::has('admin.settings.google-auth.confirm') ? route('admin.settings.google-auth.confirm') : url('admin/settings/google-auth/confirm') }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ code }) });
    const data = await res.json();
    if (!data.success) return alert(data.error || 'Invalid code');
    window.location.reload();
});

document.getElementById('disableGoogleAuth')?.addEventListener('click', async () => {
    const code = document.getElementById('disableGoogleAuthCode').value;
    const res = await fetch('{{ Route::has('admin.settings.google-auth.disable') ? route('admin.settings.google-auth.disable') : url('admin/settings/google-auth/disable') }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ code }) });
    const data = await res.json();
    if (!data.success) return alert(data.error || 'Invalid code');
    window.location.reload();
});
</script>
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
@endpush
