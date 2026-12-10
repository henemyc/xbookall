@extends('admin.layouts.app')

@section('title', 'Refer & Earn – Settings')

@section('content')
<form method="post" action="{{ url('/admin/referrals/settings') }}">
@csrf

<div class="table-card mb-3">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <h5 class="mb-1"><i class="bi bi-sliders me-2" style="color:#8b5cf6"></i> Reward Matrix & Settings</h5>
            <div class="text-muted small">Everything here applies instantly to the app — no rebuild needed.</div>
        </div>
        <a href="{{ url('/admin/referrals') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back to referrals</a>
    </div>

    @if(!$tableReady)
        <div class="alert alert-warning"><strong>Table missing.</strong> Import <code>sql_create_referrals.sql</code> first.</div>
    @endif

    <h6 class="mb-2">Days the <u>referrer</u> earns</h6>
    <p class="small text-muted mb-3">
        Row = plan the <strong>referrer</strong> is currently on · Column = plan the <strong>referred gym</strong> buys.<br>
        Example: a Silver gym refers a friend who buys Bronze → referrer gets the <em>Silver → Bronze</em> value.
        If the referrer is on trial / expired, the days are <strong>banked</strong> and added on their next purchase (Bronze row is used).
    </p>

    @if($tiers->count())
    <div class="table-responsive">
        <table class="table table-bordered align-middle text-center" style="max-width:720px">
            <thead class="table-light">
                <tr>
                    <th class="text-start" style="min-width:180px">Referrer on ↓ &nbsp;/&nbsp; Friend buys →</th>
                    @foreach($tiers as $t)
                        <th>{{ $t->name }} <div class="small text-muted fw-normal text-uppercase">{{ $t->code }}</div></th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
            @foreach($tiers as $row)
                @php $rc = strtolower($row->code); @endphp
                <tr>
                    <th class="text-start">{{ $row->name }} <span class="small text-muted fw-normal text-uppercase">({{ $rc }})</span></th>
                    @foreach($tiers as $col)
                        @php $cc = strtolower($col->code); @endphp
                        <td>
                            <div class="input-group input-group-sm justify-content-center" style="max-width:130px;margin:auto">
                                <input type="number" min="0" max="730" class="form-control text-center" name="matrix[{{ $rc }}][{{ $cc }}]" value="{{ $matrix[$rc][$cc] ?? 30 }}">
                                <span class="input-group-text">days</span>
                            </div>
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @else
        <div class="alert alert-light border small">No subscription tiers found. Create tiers under <em>SaaS Plans</em> first.</div>
    @endif
</div>

<div class="table-card mb-3">
    <h6 class="mb-3">Programme settings</h6>
    <div class="row g-3">
        <div class="col-md-3">
            <label class="form-label">Programme</label>
            <div class="form-check form-switch mt-1">
                <input type="hidden" name="referral_enabled" value="0">
                <input class="form-check-input" type="checkbox" role="switch" id="enabled" name="referral_enabled" value="1" @checked($settings['enabled'])>
                <label class="form-check-label" for="enabled">Refer &amp; Earn enabled</label>
            </div>
            <div class="form-text">When off, the app hides the menu item and codes are not accepted at signup.</div>
        </div>
        <div class="col-md-3">
            <label class="form-label">Yearly multiplier</label>
            <div class="input-group">
                <span class="input-group-text">×</span>
                <input type="number" step="0.1" min="1" max="10" class="form-control" name="referral_yearly_multiplier" value="{{ $settings['yearly_multiplier'] }}">
            </div>
            <div class="form-text">Applied when the referred gym buys 12+ months. 1 = no bonus.</div>
        </div>
        <div class="col-md-3">
            <label class="form-label">Referred gym bonus</label>
            <div class="input-group">
                <input type="number" min="0" max="365" class="form-control" name="referral_referred_bonus_days" value="{{ $settings['referred_bonus_days'] }}">
                <span class="input-group-text">days</span>
            </div>
            <div class="form-text">Extra days the new gym gets on its first paid plan. 0 = none.</div>
        </div>
        <div class="col-md-3">
            <label class="form-label">Max reward days / gym / year</label>
            <div class="input-group">
                <input type="number" min="1" max="3650" class="form-control" name="referral_max_days_per_year" value="{{ $settings['max_days_per_year'] }}">
                <span class="input-group-text">days</span>
            </div>
            <div class="form-text">Anti-abuse cap on days one referrer can earn in a rolling 365 days.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label">Play Store / download URL (used on the share landing page)</label>
            <input type="url" class="form-control" name="referral_play_store_url" value="{{ $playUrl }}">
            <div class="form-text">Share links look like <code>{{ $shareBase }}</code>.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label">WhatsApp share text</label>
            <textarea class="form-control" rows="4" name="referral_share_text">{{ $settings['share_text'] }}</textarea>
            <div class="form-text">Placeholders: <code>{code}</code> and <code>{link}</code>.</div>
        </div>
    </div>
</div>

<div class="d-flex justify-content-end">
    <button class="btn btn-primary btn-lg"><i class="bi bi-check2 me-1"></i> Save settings</button>
</div>
</form>
@endsection
