@extends('admin.layouts.app')

@section('title', $banner->exists ? 'Edit Banner' : 'New Banner')

@section('content')
@php
    $isEdit = $banner->exists;
    $v = fn ($k, $d = '') => old($k, $banner->$k ?? $d);
    $tv = fn ($k, $d = null) => old($k, $d);
    $selTiers   = old('t_tiers',   $t['tiers'] ?? []);
    $selApps    = old('t_branded', $t['branded_apps'] ?? []);
    $selInc     = array_map('intval', old('t_include', $t['include_gyms'] ?? []));
    $selExc     = array_map('intval', old('t_exclude', $t['exclude_gyms'] ?? []));
    $selRoles   = old('t_roles',   $t['roles'] ?? []);
    $selOs      = old('t_platforms', $t['platforms'] ?? []);
@endphp
<style>
    .bn-sec{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:20px 22px;margin-bottom:18px}
    .bn-sec h6{font-weight:800;margin-bottom:4px}
    .bn-sec p.hint{font-size:12.5px;color:#6b7280;margin-bottom:14px}
    .phone{width:300px;margin:0 auto;background:#0f1115;border-radius:34px;padding:14px 10px;box-shadow:0 20px 40px rgba(0,0,0,.25)}
    .phone .scr{background:#f6f7fb;border-radius:24px;padding:14px 12px;min-height:220px}
    .slide{border-radius:18px;height:95px;position:relative;overflow:hidden;color:#fff;display:flex;flex-direction:column;justify-content:center;padding:0 16px}
    .slide img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
    .slide .t{font-weight:800;font-size:14px;position:relative;line-height:1.2}
    .slide .s{font-size:11px;opacity:.85;position:relative;margin-top:3px}
    .slide .b{position:relative;margin-top:8px;display:inline-block;background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.35);font-size:10px;font-weight:700;padding:3px 9px;border-radius:20px;width:max-content}
    .g-fire{background:linear-gradient(135deg,#ff8a3d,#ff6b2c,#f43f1c)}.g-dark{background:linear-gradient(135deg,#241a15,#120c0a)}.g-purple{background:linear-gradient(135deg,#8b5cf6,#7c3aed)}.g-green{background:linear-gradient(135deg,#16c784,#0ea371)}.g-blue{background:linear-gradient(135deg,#3b9eff,#2563eb)}
    .dots{display:flex;gap:4px;justify-content:center;margin-top:8px}.dots i{width:5px;height:5px;border-radius:5px;background:#d1d5db;display:block}.dots i.on{width:14px;background:#ff6b2c}
    .gymlist{max-height:180px;overflow:auto;border:1px solid #e5e7eb;border-radius:10px;padding:6px 10px;font-size:13px}
    .gymlist label{display:flex;gap:8px;align-items:center;padding:3px 0;cursor:pointer}
    .chip{display:inline-flex;align-items:center;gap:6px;border:1px solid #e5e7eb;border-radius:20px;padding:5px 12px;font-size:12.5px;cursor:pointer;margin:0 6px 6px 0}
    .chip input{margin:0}
    .chip:has(input:checked){background:#f5f3ff;border-color:#8b5cf6;color:#6d28d9;font-weight:600}
</style>

<form method="post" action="{{ $isEdit ? url('/admin/banners/' . $banner->id) : url('/admin/banners') }}" enctype="multipart/form-data" id="bnForm">
@csrf @if($isEdit) @method('PUT') @endif

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h5 class="mb-0"><i class="bi bi-images me-2" style="color:#8b5cf6"></i> {{ $isEdit ? 'Edit Banner' : 'New Banner' }}</h5>
        <div class="small text-muted">Changes go live in the app within a minute — no rebuild.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ url('/admin/banners') }}" class="btn btn-outline-secondary">Cancel</a>
        <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i> Save banner</button>
    </div>
</div>

<div class="row g-4">
<div class="col-lg-8">

    {{-- 1. Content --}}
    <div class="bn-sec">
        <h6>1. Content</h6>
        <p class="hint">Recommended image: <strong>1200 × 375 px</strong> (16:5), JPG/WebP, under 600 KB. Text is optional on image slides (rendered as an overlay).</p>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Internal name *</label>
                <input type="text" name="name" class="form-control" value="{{ $v('name') }}" required placeholder="e.g. Diwali offer – Gold upgrade">
            </div>
            <div class="col-md-6">
                <label class="form-label">Slide type</label>
                <div class="d-flex gap-2">
                    <label class="chip"><input type="radio" name="type" value="image" {{ $v('type', 'image') === 'image' ? 'checked' : '' }}> <i class="bi bi-image"></i> Image</label>
                    <label class="chip"><input type="radio" name="type" value="text" {{ $v('type') === 'text' ? 'checked' : '' }}> <i class="bi bi-fonts"></i> Text / gradient</label>
                </div>
            </div>
            <div class="col-md-6" data-only="image">
                <label class="form-label">Banner image {{ $isEdit && $banner->image_path ? '(leave empty to keep current)' : '*' }}</label>
                <input type="file" name="image" class="form-control" accept="image/*" id="imgInput">
                @if($banner->image_path)<div class="form-text">Current: <a href="{{ url($banner->image_path) }}" target="_blank">{{ basename($banner->image_path) }}</a></div>@endif
            </div>
            <div class="col-md-6" data-only="text">
                <label class="form-label">Background</label>
                <select name="gradient" class="form-select" id="gradSel">
                    @foreach($gradients as $k => $label)<option value="{{ $k }}" @selected($v('gradient', 'fire') === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Title</label>
                <input type="text" name="title" class="form-control" value="{{ $v('title') }}" maxlength="120" placeholder="Refer a gym, earn 30 days">
            </div>
            <div class="col-md-6">
                <label class="form-label">Subtitle</label>
                <input type="text" name="subtitle" class="form-control" value="{{ $v('subtitle') }}" maxlength="255" placeholder="Your friend gets 7 bonus days too">
            </div>
            <div class="col-md-4">
                <label class="form-label">Button label</label>
                <input type="text" name="button_label" class="form-control" value="{{ $v('button_label') }}" maxlength="40" placeholder="Invite now">
            </div>
            <div class="col-md-4" data-only="text">
                <label class="form-label">Icon (Material name)</label>
                <input type="text" name="icon" class="form-control" value="{{ $v('icon') }}" placeholder="card_giftcard">
                <div class="form-text">e.g. card_giftcard, workspace_premium, campaign, bolt</div>
            </div>
        </div>
    </div>

    {{-- 2. Action --}}
    <div class="bn-sec">
        <h6>2. Tap action</h6>
        <p class="hint">What happens when the gym owner taps the slide.</p>
        <div class="row g-3">
            <div class="col-md-4">
                <select name="action_type" class="form-select" id="actType">
                    <option value="none" @selected($v('action_type', 'none') === 'none')>Nothing</option>
                    <option value="route" @selected($v('action_type') === 'route')>Open app screen</option>
                    <option value="url" @selected($v('action_type') === 'url')>Open website / link</option>
                </select>
            </div>
            <div class="col-md-8">
                <select class="form-select" id="routeSel" style="display:none">
                    @foreach($routes as $r => $label)<option value="{{ $r }}" @selected($v('action_value') === $r)>{{ $label }} ({{ $r }})</option>@endforeach
                </select>
                <input type="url" class="form-control" id="urlInput" placeholder="https://…" value="{{ $v('action_type') === 'url' ? $v('action_value') : '' }}" style="display:none">
                <input type="hidden" name="action_value" id="actValue" value="{{ $v('action_value') }}">
            </div>
        </div>
    </div>

    {{-- 3. Audience --}}
    <div class="bn-sec">
        <h6>3. Audience</h6>
        <p class="hint">Leave a group empty to mean <em>any</em>. Groups combine with AND (e.g. <em>Silver or Gold</em> AND <em>expiring within 7 days</em>).</p>

        <label class="form-label fw-semibold">Plan</label>
        <div class="mb-3">
            @foreach($tiers as $tier)
                <label class="chip"><input type="checkbox" name="t_tiers[]" value="{{ $tier['code'] }}" {{ in_array($tier['code'], $selTiers) ? 'checked' : '' }}> {{ $tier['name'] }}</label>
            @endforeach
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label">Subscription expiring within</label>
                <div class="input-group"><input type="number" name="t_expiring" class="form-control" min="1" max="365" value="{{ $tv('t_expiring', $t['expiring_within_days'] ?? '') }}"><span class="input-group-text">days</span></div>
            </div>
            <div class="col-md-4">
                <label class="form-label">Trial day window</label>
                <div class="input-group">
                    <input type="number" name="t_trial_from" class="form-control" min="1" max="60" placeholder="from" value="{{ $tv('t_trial_from', $t['trial_day_from'] ?? '') }}">
                    <input type="number" name="t_trial_to" class="form-control" min="1" max="60" placeholder="to" value="{{ $tv('t_trial_to', $t['trial_day_to'] ?? '') }}">
                </div>
            </div>
            <div class="col-md-4">
                <label class="form-label">Gym age (days since signup)</label>
                <div class="input-group">
                    <input type="number" name="t_age_min" class="form-control" min="0" placeholder="min" value="{{ $tv('t_age_min', $t['gym_age_min_days'] ?? '') }}">
                    <input type="number" name="t_age_max" class="form-control" min="0" placeholder="max" value="{{ $tv('t_age_max', $t['gym_age_max_days'] ?? '') }}">
                </div>
            </div>
        </div>

        <label class="form-label fw-semibold">App build</label>
        <div class="mb-3">
            <label class="chip"><input type="checkbox" name="t_branded[]" value="default" {{ in_array('default', $selApps) ? 'checked' : '' }}> GymXBook (default)</label>
            @foreach($brandedApps as $app)
                <label class="chip"><input type="checkbox" name="t_branded[]" value="{{ $app->id }}" {{ in_array($app->id, array_map(fn($x)=>$x==='default'?$x:(int)$x, $selApps), true) ? 'checked' : '' }}> {{ $app->name }}</label>
            @endforeach
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label">Cities (comma separated)</label>
                <input type="text" name="t_cities" class="form-control" value="{{ $tv('t_cities', implode(', ', $t['cities'] ?? [])) }}" placeholder="Lucknow, Kanpur">
            </div>
            <div class="col-md-2">
                <label class="form-label">Who</label>
                <div>
                    <label class="chip"><input type="checkbox" name="t_roles[]" value="owner" {{ in_array('owner', $selRoles) ? 'checked' : '' }}> Owner</label>
                    <label class="chip"><input type="checkbox" name="t_roles[]" value="staff" {{ in_array('staff', $selRoles) ? 'checked' : '' }}> Staff</label>
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label">Platform <small class="text-muted">(none = both)</small></label>
                <div>
                    <label class="chip"><input type="checkbox" name="t_platforms[]" value="android" {{ in_array('android', $selOs) ? 'checked' : '' }}> <i class="bi bi-android2"></i> Android</label>
                    <label class="chip"><input type="checkbox" name="t_platforms[]" value="ios" {{ in_array('ios', $selOs) ? 'checked' : '' }}> <i class="bi bi-apple"></i> iOS</label>
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label">Min app version</label>
                <input type="text" name="t_min_version" class="form-control" value="{{ $tv('t_min_version', $t['min_app_version'] ?? '') }}" placeholder="1.2.6">
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-semibold">Only these gyms <span class="text-muted fw-normal">(overrides everything else)</span></label>
                <input type="text" class="form-control form-control-sm mb-1" placeholder="Search…" oninput="filterList('incList', this.value)">
                <div class="gymlist" id="incList">
                    @foreach($gyms as $g)<label data-text="{{ strtolower($g->gym_name . ' ' . $g->name . ' ' . $g->id . ' ' . $g->phone_number) }}"><input type="checkbox" name="t_include[]" value="{{ $g->id }}" {{ in_array((int)$g->id, $selInc, true) ? 'checked' : '' }}> {{ $g->gym_name }} <span class="text-muted">#{{ $g->id }}</span></label>@endforeach
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Never show to these gyms</label>
                <input type="text" class="form-control form-control-sm mb-1" placeholder="Search…" oninput="filterList('excList', this.value)">
                <div class="gymlist" id="excList">
                    @foreach($gyms as $g)<label data-text="{{ strtolower($g->gym_name . ' ' . $g->name . ' ' . $g->id . ' ' . $g->phone_number) }}"><input type="checkbox" name="t_exclude[]" value="{{ $g->id }}" {{ in_array((int)$g->id, $selExc, true) ? 'checked' : '' }}> {{ $g->gym_name }} <span class="text-muted">#{{ $g->id }}</span></label>@endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- 4. Schedule & behaviour --}}
    <div class="bn-sec">
        <h6>4. Schedule &amp; behaviour</h6>
        <p class="hint">Times are in IST.</p>
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label">Starts</label><input type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at', $banner->starts_at?->format('Y-m-d\TH:i')) }}"></div>
            <div class="col-md-3"><label class="form-label">Ends</label><input type="datetime-local" name="ends_at" class="form-control" value="{{ old('ends_at', $banner->ends_at?->format('Y-m-d\TH:i')) }}"></div>
            <div class="col-md-3">
                <label class="form-label">Show frequency</label>
                <select name="frequency" class="form-select">
                    <option value="always" @selected($v('frequency', 'always') === 'always')>Every time</option>
                    <option value="daily" @selected($v('frequency') === 'daily')>Once per day</option>
                    <option value="once" @selected($v('frequency') === 'once')>Only once</option>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label">Sort order</label><input type="number" name="sort_order" class="form-control" min="0" value="{{ $v('sort_order', 0) }}"></div>
            <div class="col-12 d-flex flex-wrap gap-4 mt-2">
                <div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" {{ $v('is_active', true) ? 'checked' : '' }}><label class="form-check-label" for="act">Active</label></div>
                <div class="form-check form-switch"><input type="hidden" name="pinned" value="0"><input class="form-check-input" type="checkbox" name="pinned" value="1" id="pin" {{ $v('pinned') ? 'checked' : '' }}><label class="form-check-label" for="pin">Pin right after greeting</label></div>
                <div class="form-check form-switch"><input type="hidden" name="dismissible" value="0"><input class="form-check-input" type="checkbox" name="dismissible" value="1" id="dis" {{ $v('dismissible') ? 'checked' : '' }}><label class="form-check-label" for="dis">Owner can dismiss (×)</label></div>
            </div>
        </div>
    </div>
</div>

{{-- Live preview --}}
<div class="col-lg-4">
    <div class="bn-sec" style="position:sticky;top:20px">
        <h6>Live preview</h6>
        <p class="hint">How the slide looks in the app hero (same height as the greeting card).</p>
        <div class="phone"><div class="scr">
            <div class="small text-muted mb-2" style="font-size:10px">Dashboard</div>
            <div class="slide g-{{ $v('gradient','fire') }}" id="pv">
                <img id="pvImg" src="{{ $banner->image_path ? url($banner->image_path) : '' }}" style="{{ $banner->image_path ? '' : 'display:none' }}" alt="">
                <div id="pvShade" style="position:absolute;inset:0;background:linear-gradient(90deg,rgba(0,0,0,.55),rgba(0,0,0,0));{{ $banner->image_path ? '' : 'display:none' }}"></div>
                <div class="t" id="pvT">{{ $v('title') ?: 'Your title here' }}</div>
                <div class="s" id="pvS">{{ $v('subtitle') ?: 'Subtitle text' }}</div>
                <div class="b" id="pvB" style="{{ $v('button_label') ? '' : 'display:none' }}">{{ $v('button_label') }}</div>
            </div>
            <div class="dots"><i></i><i class="on"></i><i></i></div>
        </div></div>
    </div>
</div>
</div>
</form>

<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const typeRadios = document.querySelectorAll('input[name="type"]');
    function applyType() {
        const t = document.querySelector('input[name="type"]:checked').value;
        document.querySelectorAll('[data-only]').forEach(el => el.style.display = el.dataset.only === t ? '' : 'none');
        const hasImg = t === 'image' && ($('pvImg').getAttribute('src') || '') !== '';
        $('pvImg').style.display = hasImg ? '' : 'none';
        $('pvShade').style.display = hasImg ? '' : 'none';
        $('pv').className = 'slide ' + (t === 'text' || !hasImg ? 'g-' + $('gradSel').value : '');
    }
    typeRadios.forEach(r => r.addEventListener('change', applyType));
    $('gradSel').addEventListener('change', applyType);
    $('imgInput').addEventListener('change', e => {
        const f = e.target.files[0]; if (!f) return;
        $('pvImg').src = URL.createObjectURL(f); applyType();
    });
    const bind = (name, id, fallback) => { const el = document.querySelector(`[name="${name}"]`); el.addEventListener('input', () => { $(id).textContent = el.value || fallback; if (id === 'pvB') $(id).style.display = el.value ? '' : 'none'; }); };
    bind('title', 'pvT', 'Your title here'); bind('subtitle', 'pvS', 'Subtitle text'); bind('button_label', 'pvB', '');

    // action
    function applyAction() {
        const t = $('actType').value;
        $('routeSel').style.display = t === 'route' ? '' : 'none';
        $('urlInput').style.display = t === 'url' ? '' : 'none';
        $('actValue').value = t === 'route' ? $('routeSel').value : (t === 'url' ? $('urlInput').value : '');
    }
    $('actType').addEventListener('change', applyAction);
    $('routeSel').addEventListener('change', applyAction);
    $('urlInput').addEventListener('input', applyAction);

    // include/exclude are mutually exclusive per gym
    document.querySelectorAll('#incList input').forEach(cb => cb.addEventListener('change', () => { if (cb.checked) { const o = document.querySelector(`#excList input[value="${cb.value}"]`); if (o) o.checked = false; } }));
    document.querySelectorAll('#excList input').forEach(cb => cb.addEventListener('change', () => { if (cb.checked) { const o = document.querySelector(`#incList input[value="${cb.value}"]`); if (o) o.checked = false; } }));

    window.filterList = (id, q) => { q = q.toLowerCase(); document.querySelectorAll('#' + id + ' label').forEach(l => l.style.display = l.dataset.text.includes(q) ? '' : 'none'); };

    applyType(); applyAction();
})();
</script>
@endsection
