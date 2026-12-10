@extends('admin.layouts.app')

@section('title', 'Trial Funnel')

@section('content')
<style>
    .tf-step { flex:1; min-width:120px; background:#fff; border:1px solid #eef0f4; border-radius:14px; padding:14px 16px; position:relative; }
    .tf-step .n { font-size:26px; font-weight:800; line-height:1; }
    .tf-step .l { font-size:12px; color:#6b7280; margin-top:4px; }
    .tf-step .p { font-size:11px; font-weight:700; color:#FF6B2C; margin-top:6px; }
    .tf-step:not(:last-child)::after { content:'›'; position:absolute; right:-14px; top:50%; transform:translateY(-50%); color:#cbd5e1; font-size:26px; }
    .tf-pill { display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; }
    .tf-dot { display:inline-block; width:16px; height:16px; border-radius:50%; margin-right:3px; font-size:10px; line-height:16px; text-align:center; color:#fff; }
    .tf-bar { height:8px; border-radius:999px; background:#f1f5f9; overflow:hidden; }
    .tf-bar > div { height:100%; background:linear-gradient(90deg,#FF6B2C,#FFB020); }
</style>

@php
    $phaseColor = ['trial' => '#3B9EFF', 'readonly' => '#FFA726', 'locked' => '#FF4D4F', 'paid' => '#16C784', 'expired' => '#9ca3af', 'unknown' => '#9ca3af'];
@endphp

<div class="table-card">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="mb-0">Trial Funnel</h5>
            <small class="text-muted">Gyms that signed up in the last {{ $days }} days — where they are on the guided trial.</small>
        </div>
        <form method="GET" class="d-flex gap-2 align-items-center">
            <select name="days" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach([7, 14, 30, 60, 90, 180] as $d)
                    <option value="{{ $d }}" {{ $days == $d ? 'selected' : '' }}>Last {{ $d }} days</option>
                @endforeach
            </select>
        </form>
    </div>

    @if(!$ready)
        <div class="alert alert-warning">The <code>trial_events</code> table does not exist yet. Run <strong>System Update</strong> to apply the migration.</div>
    @endif

    {{-- Funnel --}}
    <div class="d-flex gap-4 flex-wrap mb-4">
        <div class="tf-step"><div class="n">{{ $f['signed_up'] }}</div><div class="l">Signed up</div><div class="p">100%</div></div>
        <div class="tf-step"><div class="n">{{ $f['activated'] }}</div><div class="l">Activated (≥1 milestone)</div><div class="p">{{ $pct($f['activated']) }}%</div></div>
        <div class="tf-step"><div class="n">{{ $f['setup_done'] }}</div><div class="l">Setup complete (all 5)</div><div class="p">{{ $pct($f['setup_done']) }}%</div></div>
        <div class="tf-step" style="border-color:#16C78455;background:#f0fdf8"><div class="n" style="color:#16C784">{{ $f['paid'] }}</div><div class="l">Paid</div><div class="p" style="color:#16C784">{{ $pct($f['paid']) }}%</div></div>
    </div>

    <div class="row g-3 mb-4">
        {{-- Current phases --}}
        <div class="col-md-4">
            <div class="card h-100" style="border-radius:14px;border:1px solid #eef0f4">
                <div class="card-body">
                    <h6 class="mb-3">Where they are now</h6>
                    @foreach(['trial' => 'In trial', 'readonly' => 'View-only week', 'locked' => 'Locked', 'paid' => 'Paid'] as $k => $label)
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span><span class="tf-dot" style="background:{{ $phaseColor[$k] }}"></span> {{ $label }}</span>
                            <strong>{{ $f[$k] }}</strong>
                        </div>
                        <div class="tf-bar mb-2"><div style="width:{{ $pct($f[$k]) }}%;background:{{ $phaseColor[$k] }}"></div></div>
                    @endforeach
                </div>
            </div>
        </div>
        {{-- Stuck on --}}
        <div class="col-md-4">
            <div class="card h-100" style="border-radius:14px;border:1px solid #eef0f4">
                <div class="card-body">
                    <h6 class="mb-1">Unpaid trials are stuck on…</h6>
                    <small class="text-muted d-block mb-3">First incomplete milestone. Fix the biggest bar first.</small>
                    @php $maxStuck = max(1, max($stuck ?: [1])); @endphp
                    @foreach($stepKeys as $k)
                        <div class="d-flex justify-content-between mb-1"><span>{{ $stepLabels[$k] }}</span><strong>{{ $stuck[$k] }}</strong></div>
                        <div class="tf-bar mb-2"><div style="width:{{ round($stuck[$k] * 100 / $maxStuck) }}%"></div></div>
                    @endforeach
                </div>
            </div>
        </div>
        {{-- Nudges --}}
        <div class="col-md-4">
            <div class="card h-100" style="border-radius:14px;border:1px solid #eef0f4">
                <div class="card-body">
                    <h6 class="mb-1">Nudges delivered</h6>
                    <small class="text-muted d-block mb-3">Push / WhatsApp sent by <code>trial:nudge</code> (10:00 IST).</small>
                    @forelse($nudges as $n)
                        <div class="d-flex justify-content-between mb-1"><code style="font-size:11px">{{ $n->event }}</code><strong>{{ $n->c }}</strong></div>
                    @empty
                        <span class="text-muted">None yet.</span>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- Daily signups vs paid --}}
    @if(count($byDay))
    <div class="card mb-4" style="border-radius:14px;border:1px solid #eef0f4">
        <div class="card-body">
            <h6 class="mb-3">Signups vs paid by signup date</h6>
            <div style="position:relative;height:220px;"><canvas id="tfChart"></canvas></div>
        </div>
    </div>
    @endif

    {{-- Table --}}
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Gym</th><th>Signed up</th><th>Day</th><th>Phase</th><th>Members</th>
                    <th title="Members · Plan · Reminder · Check-in · Member app">Milestones</th>
                    <th>Bonus</th><th>Expires</th><th>Last login</th>
                </tr>
            </thead>
            <tbody>
            @forelse($rows as $r)
                <tr>
                    <td>
                        <a href="{{ route('admin.gyms.show', $r['id']) }}" class="fw-semibold text-decoration-none">{{ $r['name'] }}</a>
                        <div class="text-muted" style="font-size:11px">{{ $r['phone'] }}</div>
                    </td>
                    <td>{{ $r['created'] }}</td>
                    <td>{{ $r['trial_day'] }}</td>
                    <td><span class="tf-pill" style="background:{{ $phaseColor[$r['phase']] ?? '#9ca3af' }}22;color:{{ $phaseColor[$r['phase']] ?? '#9ca3af' }}">{{ strtoupper($r['phase']) }}</span></td>
                    <td>{{ $r['members'] }}</td>
                    <td>
                        @foreach($stepKeys as $k)
                            @php $ok = in_array($k, $r['done'], true); @endphp
                            <span class="tf-dot" title="{{ $stepLabels[$k] }}" style="background:{{ $ok ? '#16C784' : '#e5e7eb' }};color:{{ $ok ? '#fff' : '#9ca3af' }}">{{ $ok ? '✓' : '·' }}</span>
                        @endforeach
                    </td>
                    <td>{{ $r['earned'] > 0 ? '+' . $r['earned'] . 'd' : '—' }}</td>
                    <td>{{ $r['expires'] }}</td>
                    <td>{{ $r['last_login'] }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-4">No signups in this window.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
@if(count($byDay))
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    var el = document.getElementById('tfChart');
    if (!el || typeof Chart === 'undefined') return;
    new Chart(el, {
        type: 'bar',
        data: {
            labels: @json(array_keys($byDay)),
            datasets: [
                { label: 'Signups', data: @json(array_column($byDay, 'signups')), backgroundColor: '#3B9EFF88', borderRadius: 6 },
                { label: 'Paid', data: @json(array_column($byDay, 'paid')), backgroundColor: '#16C784', borderRadius: 6 }
            ]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
})();
</script>
@endif
@endpush
