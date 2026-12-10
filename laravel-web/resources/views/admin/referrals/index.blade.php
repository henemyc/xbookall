@extends('admin.layouts.app')

@section('title', 'Refer & Earn')

@section('content')
@php
    $badge = function ($s) {
        return match ($s) {
            'rewarded' => '<span class="badge bg-success">Rewarded</span>',
            'revoked'  => '<span class="badge bg-danger">Revoked</span>',
            default    => '<span class="badge bg-warning text-dark">Pending</span>',
        };
    };
@endphp

<div class="row g-3 mb-3">
    @foreach([
        ['Total referrals', $stats['total'], 'bi-people', '#8b5cf6'],
        ['Pending', $stats['pending'], 'bi-hourglass-split', '#f59e0b'],
        ['Rewarded', $stats['rewarded'], 'bi-gift', '#10b981'],
        ['Days given away', $stats['days'], 'bi-calendar-plus', '#7c3aed'],
    ] as [$label, $val, $icon, $color])
    <div class="col-6 col-lg-3">
        <div class="table-card h-100 py-3">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width:44px;height:44px;background:{{ $color }}1a;color:{{ $color }};font-size:20px"><i class="bi {{ $icon }}"></i></div>
                <div>
                    <div class="fs-4 fw-bold lh-1">{{ number_format($val) }}</div>
                    <div class="text-muted small">{{ $label }}</div>
                </div>
            </div>
        </div>
    </div>
    @endforeach
</div>

<div class="table-card">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <h5 class="mb-1"><i class="bi bi-gift me-2" style="color:#8b5cf6"></i> Gym → Gym Referrals</h5>
            <div class="text-muted small">
                A referral turns <strong>Rewarded</strong> automatically when the referred gym buys its first paid plan.
                Programme is currently
                @if($settings['enabled']) <span class="badge bg-success">ON</span> @else <span class="badge bg-secondary">OFF</span> @endif
                · yearly ×{{ rtrim(rtrim(number_format($settings['yearly_multiplier'], 2), '0'), '.') }}
                · referred bonus {{ $settings['referred_bonus_days'] }}d
                · cap {{ $settings['max_days_per_year'] }}d/yr
            </div>
        </div>
        <a href="{{ url('/admin/referrals/settings') }}" class="btn btn-primary"><i class="bi bi-sliders me-1"></i> Reward Matrix & Settings</a>
    </div>

    @if(!$tableReady)
        <div class="alert alert-warning">
            <strong>Tables missing.</strong> Import <code>sql_create_referrals.sql</code> in phpMyAdmin to enable Refer & Earn.
        </div>
    @endif

    <form method="get" class="row g-2 align-items-end mb-3">
        <div class="col-md-4">
            <label class="form-label small text-muted mb-1">Search</label>
            <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Gym name, phone or code">
        </div>
        <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Status</label>
            <select name="status" class="form-select">
                <option value="">All</option>
                @foreach(['pending' => 'Pending', 'rewarded' => 'Rewarded', 'revoked' => 'Revoked'] as $k => $v)
                    <option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $v }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-auto">
            <button class="btn btn-outline-primary"><i class="bi bi-funnel me-1"></i> Filter</button>
            <a href="{{ url('/admin/referrals') }}" class="btn btn-outline-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Referrer (earns)</th>
                    <th>Referred gym</th>
                    <th>Code</th>
                    <th>Purchased</th>
                    <th class="text-center">Reward</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            @forelse($referrals as $r)
                <tr>
                    <td class="text-muted">{{ $r->id }}</td>
                    <td>
                        <div class="fw-semibold"><i class="bi bi-buildings-fill me-1 text-muted"></i>{{ $r->referrer->name ?? '—' }}</div>
                        <div class="small text-muted">{{ $r->referrer->phone_number ?? '' }} @if($r->referrer_tier_code)· <span class="text-uppercase">{{ $r->referrer_tier_code }}</span>@endif</div>
                    </td>
                    <td>
                        <div class="fw-semibold"><i class="bi bi-buildings-fill me-1 text-muted"></i>{{ $r->referred->name ?? '—' }}</div>
                        <div class="small text-muted">{{ $r->referred->phone_number ?? '' }}</div>
                    </td>
                    <td><code>{{ $r->code_used }}</code></td>
                    <td>
                        @if($r->purchased_tier_code)
                            <span class="text-uppercase fw-semibold">{{ $r->purchased_tier_code }}</span>
                            <div class="small text-muted">{{ $r->duration_months ? $r->duration_months . ' mo' : '' }} {{ $r->billing_cycle }}</div>
                        @else
                            <span class="text-muted small">Not yet</span>
                        @endif
                    </td>
                    <td class="text-center">
                        @if($r->status === 'rewarded')
                            <div class="fw-bold text-success">+{{ $r->reward_days }}d</div>
                            <div class="small text-muted">
                                {{ $r->base_days }} × {{ rtrim(rtrim(number_format($r->multiplier, 2), '0'), '.') }}
                                @if(!$r->applied_immediately) · <span title="Referrer had no active paid plan; days banked and applied on next purchase">banked</span>@endif
                            </div>
                        @elseif($r->status === 'revoked' && $r->reward_days)
                            <div class="text-decoration-line-through text-muted">+{{ $r->reward_days }}d</div>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>{!! $badge($r->status) !!}
                        @if($r->notes)<div class="small text-muted" style="max-width:180px">{{ $r->notes }}</div>@endif
                    </td>
                    <td class="small text-muted">
                        {{ $r->created_at?->format('d M Y') }}
                        @if($r->rewarded_at)<div>✓ {{ $r->rewarded_at->format('d M Y') }}</div>@endif
                    </td>
                    <td class="text-end text-nowrap">
                        @if($r->status !== 'rewarded')
                            <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#rewardModal{{ $r->id }}" title="Reward manually"><i class="bi bi-gift"></i></button>
                        @endif
                        @if($r->status !== 'revoked')
                            <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#revokeModal{{ $r->id }}" title="Revoke"><i class="bi bi-x-circle"></i></button>
                        @endif
                    </td>
                </tr>

                {{-- Reward modal --}}
                <div class="modal fade" id="rewardModal{{ $r->id }}" tabindex="-1">
                    <div class="modal-dialog"><div class="modal-content">
                        <form method="post" action="{{ url('/admin/referrals/' . $r->id . '/reward') }}">
                            @csrf
                            <div class="modal-header"><h6 class="modal-title">Reward referral #{{ $r->id }}</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <p class="small text-muted">Credits days to <strong>{{ $r->referrer->name ?? '' }}</strong>. Leave days empty to use the matrix value for the referrer's current tier.</p>
                                <div class="mb-2">
                                    <label class="form-label">Days (optional override)</label>
                                    <input type="number" name="days" min="1" max="730" class="form-control" placeholder="e.g. 30">
                                </div>
                                <div>
                                    <label class="form-label">Note</label>
                                    <input type="text" name="note" maxlength="200" class="form-control" placeholder="Reason (optional)">
                                </div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Reward</button></div>
                        </form>
                    </div></div>
                </div>

                {{-- Revoke modal --}}
                <div class="modal fade" id="revokeModal{{ $r->id }}" tabindex="-1">
                    <div class="modal-dialog"><div class="modal-content">
                        <form method="post" action="{{ url('/admin/referrals/' . $r->id . '/revoke') }}">
                            @csrf
                            <div class="modal-header"><h6 class="modal-title">Revoke referral #{{ $r->id }}</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <p class="small text-muted">
                                    @if($r->status === 'rewarded')
                                        This will <strong>remove {{ $r->reward_days }} days</strong> from {{ $r->referrer->name ?? 'the referrer' }}'s subscription (or pending credit).
                                    @else
                                        The referral will be marked revoked and will never be rewarded automatically.
                                    @endif
                                </p>
                                <label class="form-label">Reason</label>
                                <input type="text" name="note" maxlength="200" class="form-control" placeholder="e.g. duplicate / fraud">
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Revoke</button></div>
                        </form>
                    </div></div>
                </div>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-5"><i class="bi bi-gift fs-2 d-block mb-2"></i>No referrals yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if(method_exists($referrals, 'links'))
        <div class="mt-3">{{ $referrals->links() }}</div>
    @endif
</div>

@if($stats['top']->count())
<div class="table-card mt-3">
    <h6 class="mb-3"><i class="bi bi-trophy me-2" style="color:#8b5cf6"></i> Top referrers</h6>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Gym</th><th>Code</th><th class="text-center">Rewarded referrals</th><th class="text-center">Days earned</th></tr></thead>
            <tbody>
            @foreach($stats['top'] as $t)
                <tr><td><i class="bi bi-buildings-fill me-1 text-muted"></i>{{ $t['name'] }}</td><td><code>{{ $t['code'] }}</code></td><td class="text-center">{{ $t['cnt'] }}</td><td class="text-center fw-semibold">+{{ $t['days'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
