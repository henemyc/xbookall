@extends('admin.layouts.app')

@section('title', $app->exists ? 'Edit Branded App' : 'Add Branded App')

@section('content')
@php
    $waReady   = $waReady ?? false;
    $waOn      = (bool) old('whatsapp_enabled', $app->whatsapp_enabled);
    $tpl       = old('whatsapp_templates', $app->whatsapp_templates ?? []);
    $hasToken  = $app->exists && $app->hasOwnWhatsappToken();
    $advanced  = $hasToken || !empty($app->whatsapp_waba_id) || !empty($app->whatsapp_api_version) || array_filter((array) $tpl) || old('whatsapp_otp_from_branded', $app->whatsapp_otp_from_branded);
    $canTest   = $app->exists && $waReady && $app->whatsapp_enabled && $app->whatsapp_phone_number_id;
@endphp

<style>
    .ba-wrap { width:100%; }
    .ba-card { background:#fff; border:1px solid #e9ecf3; border-radius:16px; padding:22px 24px; margin-bottom:18px; }
    .ba-head { display:flex; align-items:center; gap:12px; margin-bottom:16px; }
    .ba-step { width:34px; height:34px; border-radius:10px; display:flex; align-items:center; justify-content:center; color:#fff; font-size:16px; flex-shrink:0;
               background:linear-gradient(135deg,#8b5cf6,#7c3aed); }
    .ba-step.wa { background:#25D366; }
    .ba-head h6 { margin:0; font-weight:700; font-size:15px; }
    .ba-head p { margin:0; font-size:12.5px; color:#6b7280; }
    .ba-card .form-label { font-weight:600; font-size:13px; margin-bottom:4px; }
    .ba-card .form-text { font-size:12px; }
    .ba-toggle { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:12px 14px; border:1px solid #e9ecf3; border-radius:12px; background:#fafbfe; }
    .ba-toggle strong { font-size:13.5px; display:block; }
    .ba-toggle span.desc { font-size:12px; color:#6b7280; }
    .ba-toggle .form-switch .form-check-input { width:2.6em; height:1.35em; cursor:pointer; }
    .ba-gymlist { border:1px solid #e9ecf3; border-radius:12px; max-height:240px; overflow-y:auto; }
    .ba-gymlist label { display:flex; gap:10px; align-items:center; padding:8px 12px; margin:0; border-bottom:1px solid #f1f3f9; cursor:pointer; font-size:13px; }
    .ba-gymlist label:last-child { border-bottom:0; }
    .ba-gymlist label:hover { background:#f8f7ff; }
    .ba-gymlist label.on { background:#f3efff; }
    .ba-advanced { display:none; border-top:1px dashed #e5e7eb; margin-top:16px; padding-top:16px; }
    .ba-advanced.show { display:block; }
    .ba-savebar { position:sticky; bottom:0; background:rgba(255,255,255,.92); backdrop-filter:blur(6px); border-top:1px solid #e9ecf3; padding:12px 0; margin-top:6px; display:flex; gap:10px; align-items:center; }
    .ba-var { font-size:11px; background:#f1f3f9; color:#4b5563; border-radius:6px; padding:2px 7px; font-weight:600; }
    .ba-test { background:#f0fdf4; border:1px solid #bbf7d0; border-radius:12px; padding:14px 16px; }
    .ba-warn { background:#fffbeb; border:1px solid #fde68a; color:#92400e; border-radius:10px; padding:10px 12px; font-size:12.5px; }
</style>

<div class="ba-wrap">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="mb-0 fw-bold"><i class="bi bi-phone-flip me-2" style="color:#8b5cf6;"></i>{{ $app->exists ? 'Edit Branded App' : 'Add Branded App' }}</h5>
            @if($app->exists)<div class="text-muted small font-monospace mt-1">{{ $app->package_name }}</div>@endif
        </div>
        <a href="{{ route('admin.branded-apps.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <strong>Please fix:</strong>
            <ul class="mb-0 mt-1">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ $app->exists ? route('admin.branded-apps.update', $app) : route('admin.branded-apps.store') }}" method="POST" id="baForm">
        @csrf
        @if($app->exists) @method('PUT') @endif

        <div class="row g-3 align-items-start">
        <div class="col-xl-6">

        {{-- 1. Identity --}}
        <div class="ba-card">
            <div class="ba-head">
                <div class="ba-step"><i class="bi bi-app-indicator"></i></div>
                <div><h6>App identity</h6><p>Which build is this and who it belongs to.</p></div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Gym / App name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $app->name) }}" placeholder="Spartan Gym" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Package name <span class="text-danger">*</span></label>
                    <input type="text" name="package_name" class="form-control font-monospace" value="{{ old('package_name', $app->package_name) }}" placeholder="com.spartangymcc.app" required {{ $app->exists ? 'readonly' : '' }}>
                    <div class="form-text">Android <code>applicationId</code>. {{ $app->exists ? 'Locked after creation.' : 'Must match exactly.' }}</div>
                </div>
                <div class="col-12">
                    <div class="ba-toggle">
                        <div><strong>Active</strong><span class="desc">When off, this package uses the default GymXBook update settings.</span></div>
                        <div class="form-check form-switch m-0">
                            <input type="hidden" name="is_active" value="0">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="isActive" {{ old('is_active', $app->is_active) ? 'checked' : '' }}>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- 2. Updates --}}
        <div class="ba-card">
            <div class="ba-head">
                <div class="ba-step"><i class="bi bi-cloud-arrow-down"></i></div>
                <div><h6>App update</h6><p>What this app's users see when a newer build exists.</p></div>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Latest version <span class="text-danger">*</span></label>
                    <input type="text" name="app_version" class="form-control" value="{{ old('app_version', $app->app_version) }}" placeholder="1.0.0" required>
                    <div class="form-text">Lower installed version → "Update available".</div>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Download link</label>
                    <input type="url" name="download_url" class="form-control" value="{{ old('download_url', $app->download_url) }}" placeholder="https://play.google.com/store/apps/details?id=…">
                </div>
                <div class="col-12">
                    <label class="form-label">Update message</label>
                    <input type="text" name="update_message" class="form-control" value="{{ old('update_message', $app->update_message) }}" placeholder="A new version of Spartan Gym app is available.">
                </div>
                <div class="col-12">
                    <div class="ba-toggle">
                        <div><strong>Force update</strong><span class="desc">Users cannot dismiss the update sheet.</span></div>
                        <div class="form-check form-switch m-0">
                            <input type="hidden" name="force_update" value="0">
                            <input class="form-check-input" type="checkbox" name="force_update" value="1" id="forceUpdate" {{ old('force_update', $app->force_update) ? 'checked' : '' }}>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- 5. Notes --}}
        <div class="ba-card">
            <div class="ba-head">
                <div class="ba-step"><i class="bi bi-journal-text"></i></div>
                <div><h6>Internal notes</h6><p>Only visible to super admins.</p></div>
            </div>
            <textarea name="notes" class="form-control" rows="3" placeholder="Owner contact, build details…">{{ old('notes', $app->notes) }}</textarea>
        </div>

        </div>{{-- /left column --}}
        <div class="col-xl-6">

        {{-- 3. Linked gyms --}}
        <div class="ba-card">
            <div class="ba-head">
                <div class="ba-step"><i class="bi bi-buildings-fill"></i></div>
                <div><h6>Linked gyms</h6><p>Owner accounts that log in with this app. Tick each one.</p></div>
                <span class="ms-auto badge bg-light text-dark border" id="gymCount">0 selected</span>
            </div>
            @if(!($canLinkGyms ?? false))
                <div class="ba-warn mb-2">Column <code>users.branded_app_id</code> missing — run <code>sql_create_branded_apps.sql</code> first.</div>
            @endif
            <input type="text" class="form-control form-control-sm mb-2" id="gymFilter" placeholder="Search by name, phone or id…" {{ ($canLinkGyms ?? false) ? '' : 'disabled' }}>
            <div class="ba-gymlist" id="gymList">
                @forelse(($gyms ?? []) as $g)
                    @php($checked = in_array((int) $g->id, $linkedIds ?? [], true))
                    @php($otherApp = !$checked && !empty($g->branded_app_id))
                    @php($gymName = $g->gym_name ?? $g->name)
                    <label class="gym-row {{ $checked ? 'on' : '' }}" data-text="{{ strtolower($g->id . ' ' . $gymName . ' ' . $g->name . ' ' . $g->email . ' ' . $g->phone_number) }}">
                        <input type="checkbox" name="gym_ids[]" value="{{ $g->id }}" class="form-check-input m-0" {{ $checked ? 'checked' : '' }} {{ ($canLinkGyms ?? false) ? '' : 'disabled' }}>
                        <span class="flex-grow-1">
                            <span class="fw-semibold"><i class="bi bi-buildings-fill"></i> {{ $gymName }}</span>
                            <span class="text-muted small d-block">Owner: {{ $g->name }} · #{{ $g->id }}{{ $g->phone_number ? ' · ' . $g->phone_number : '' }}</span>
                        </span>
                        @if($otherApp)<span class="badge bg-warning text-dark">app #{{ $g->branded_app_id }}</span>@endif
                    </label>
                @empty
                    <div class="text-muted small p-3">No gym owner accounts found.</div>
                @endforelse
            </div>
            <div class="form-text mt-1">Duplicate owner accounts with the same phone/email are linked automatically.</div>
        </div>

        {{-- 4. WhatsApp --}}
        <div class="ba-card" id="whatsapp">
            <div class="ba-head">
                <div class="ba-step wa"><i class="bi bi-whatsapp"></i></div>
                <div><h6>WhatsApp sender</h6><p>Send this gym's member messages from its own WhatsApp number.</p></div>
            </div>

            @if(!$waReady)
                <div class="ba-warn">WhatsApp columns missing on <code>branded_apps</code> — run the WhatsApp SQL in <code>sql_create_branded_apps.sql</code> first.</div>
            @else
                <div class="ba-toggle">
                    <div>
                        <strong>Use own WhatsApp number</strong>
                        <span class="desc">Off = messages go from the GymXBook number (default). On = from the number below. No app change needed.</span>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input type="hidden" name="whatsapp_enabled" value="0">
                        <input class="form-check-input" type="checkbox" name="whatsapp_enabled" value="1" id="waEnabled" {{ $waOn ? 'checked' : '' }}>
                    </div>
                </div>

                <div id="waFields" class="{{ $waOn ? '' : 'd-none' }}">
                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Phone Number ID <span class="text-danger">*</span></label>
                            <input type="text" name="whatsapp_phone_number_id" class="form-control font-monospace" value="{{ old('whatsapp_phone_number_id', $app->whatsapp_phone_number_id) }}" placeholder="1234567890123456" inputmode="numeric">
                            <div class="form-text">Meta → WhatsApp → API Setup → <em>Phone number ID</em>.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Display number <span class="text-muted fw-normal">(label only)</span></label>
                            <input type="text" name="whatsapp_display_number" class="form-control" value="{{ old('whatsapp_display_number', $app->whatsapp_display_number) }}" placeholder="+91 98765 43210">
                        </div>
                    </div>

                    <div class="form-text mt-3">
                        <i class="bi bi-info-circle me-1"></i>
                        If this number was added to <strong>your own</strong> Meta account, you're done — the GymXBook token and templates are reused.
                        Only open the advanced section if the gym has its <strong>own separate</strong> Meta Business account.
                    </div>

                    <button type="button" class="btn btn-link btn-sm px-0 mt-2 text-decoration-none" id="waAdvBtn">
                        <i class="bi bi-chevron-right me-1" id="waAdvIcon"></i> Advanced: separate Meta account (own token &amp; template names)
                    </button>

                    <div class="ba-advanced {{ $advanced ? 'show' : '' }}" id="waAdvanced">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Access token</label>
                                <input type="password" name="whatsapp_access_token" class="form-control font-monospace" value="" autocomplete="new-password"
                                       placeholder="{{ $hasToken ? '•••••••• saved — type to replace' : 'Permanent System User token' }}">
                                <div class="form-text">Stored encrypted, never shown again. Blank = use GymXBook token.</div>
                                @if($hasToken)
                                    <div class="form-check mt-1">
                                        <input type="hidden" name="whatsapp_clear_token" value="0">
                                        <input class="form-check-input" type="checkbox" name="whatsapp_clear_token" value="1" id="waClearToken">
                                        <label class="form-check-label small text-danger" for="waClearToken">Remove saved token</label>
                                    </div>
                                @endif
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">WABA ID</label>
                                <input type="text" name="whatsapp_waba_id" class="form-control font-monospace" value="{{ old('whatsapp_waba_id', $app->whatsapp_waba_id) }}" placeholder="optional" inputmode="numeric">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">API version</label>
                                <input type="text" name="whatsapp_api_version" class="form-control font-monospace" value="{{ old('whatsapp_api_version', $app->whatsapp_api_version) }}" placeholder="v20.0">
                            </div>

                            <div class="col-12">
                                <label class="form-label mb-0">Template names</label>
                                <div class="form-text mb-2">Same body text &amp; same variables as GymXBook's templates. Blank = default name.</div>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <label class="form-label fw-normal small">Add member (welcome) <span class="ba-var">name · gym · expiry</span></label>
                                        <input type="text" name="whatsapp_templates[member_welcome]" class="form-control form-control-sm font-monospace" value="{{ $tpl['member_welcome'] ?? '' }}" placeholder="gymxbook_member_welcome">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-normal small">Renewal <span class="ba-var">name · gym · expiry · amount</span></label>
                                        <input type="text" name="whatsapp_templates[member_renew]" class="form-control form-control-sm font-monospace" value="{{ $tpl['member_renew'] ?? '' }}" placeholder="gymxbook_member_renew">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-normal small">Expiry reminder <span class="ba-var">name · expiry</span></label>
                                        <input type="text" name="whatsapp_templates[member_expired]" class="form-control form-control-sm font-monospace" value="{{ $tpl['member_expired'] ?? '' }}" placeholder="gymxbook_member_expired">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-normal small">Login OTP <span class="ba-var">otp + copy button</span></label>
                                        <input type="text" name="whatsapp_templates[otp]" class="form-control form-control-sm font-monospace" value="{{ $tpl['otp'] ?? '' }}" placeholder="gymxbook_otp">
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="ba-toggle">
                                    <div><strong>Also send login OTP from this number</strong><span class="desc">Keep off unless the OTP template is approved on this account.</span></div>
                                    <div class="form-check form-switch m-0">
                                        <input type="hidden" name="whatsapp_otp_from_branded" value="0">
                                        <input class="form-check-input" type="checkbox" name="whatsapp_otp_from_branded" value="1" id="waOtp" {{ old('whatsapp_otp_from_branded', $app->whatsapp_otp_from_branded) ? 'checked' : '' }}>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        </div>{{-- /right column --}}
        </div>{{-- /row --}}

        <div class="ba-savebar">
            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2 me-1"></i> {{ $app->exists ? 'Save changes' : 'Add branded app' }}</button>
            <a href="{{ route('admin.branded-apps.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>

    {{-- Test sender (separate form) --}}
    @if($app->exists && $waReady)
        <div class="ba-test mt-3">
            <div class="d-flex align-items-center gap-2 mb-1">
                <i class="bi bi-send-check" style="color:#16a34a;"></i>
                <strong class="small">Send a test WhatsApp from this number</strong>
            </div>
            <div class="form-text mb-2">Uses the <strong>saved</strong> settings — save first, then test.</div>
            <form action="{{ url('/admin/branded-apps/' . $app->id . '/whatsapp-test') }}" method="POST" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-5">
                    <input type="text" name="test_phone" class="form-control form-control-sm" placeholder="Send to: 9198XXXXXXXX" required {{ $canTest ? '' : 'disabled' }}>
                </div>
                <div class="col-md-4">
                    <select name="test_kind" class="form-select form-select-sm" {{ $canTest ? '' : 'disabled' }}>
                        <option value="member_welcome">Add member (welcome)</option>
                        <option value="member_renew">Renewal</option>
                        <option value="member_expired">Expiry reminder</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-sm btn-success w-100" {{ $canTest ? '' : 'disabled' }}><i class="bi bi-whatsapp me-1"></i> Send test</button>
                </div>
            </form>
            @if(!$canTest)
                <div class="form-text mt-1">Turn on "Use own WhatsApp number", enter a Phone Number ID and save to enable testing.</div>
            @endif
        </div>
    @endif
</div>

<script>
(function () {
    // Gym filter + counter
    var f = document.getElementById('gymFilter'), list = document.getElementById('gymList'), count = document.getElementById('gymCount');
    function updateCount() {
        if (!list || !count) return;
        var n = list.querySelectorAll('input[type=checkbox]:checked').length;
        count.textContent = n + ' selected';
        count.className = 'ms-auto badge ' + (n ? 'bg-primary' : 'bg-light text-dark border');
    }
    if (list) {
        list.addEventListener('change', function (e) {
            if (e.target.type === 'checkbox') { e.target.closest('label').classList.toggle('on', e.target.checked); updateCount(); }
        });
        updateCount();
    }
    if (f) f.addEventListener('input', function () {
        var q = this.value.toLowerCase().trim();
        list.querySelectorAll('.gym-row').forEach(function (row) {
            row.style.display = (!q || row.dataset.text.indexOf(q) !== -1) ? '' : 'none';
        });
    });

    // WhatsApp show/hide
    var waEnabled = document.getElementById('waEnabled'), waFields = document.getElementById('waFields');
    if (waEnabled && waFields) waEnabled.addEventListener('change', function () { waFields.classList.toggle('d-none', !this.checked); });

    var advBtn = document.getElementById('waAdvBtn'), adv = document.getElementById('waAdvanced'), advIcon = document.getElementById('waAdvIcon');
    function syncIcon() { if (advIcon) advIcon.className = 'bi me-1 ' + (adv.classList.contains('show') ? 'bi-chevron-down' : 'bi-chevron-right'); }
    if (advBtn && adv) { advBtn.addEventListener('click', function () { adv.classList.toggle('show'); syncIcon(); }); syncIcon(); }

    if (location.hash === '#whatsapp') { var el = document.getElementById('whatsapp'); el && el.scrollIntoView({behavior: 'smooth', block: 'start'}); }
})();
</script>
@endsection
