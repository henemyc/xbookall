@extends('admin.layouts.app')

@section('title', 'Banners')

@section('content')
<style>
    .bn-thumb{width:150px;height:47px;border-radius:10px;object-fit:cover;background:#f1f3f9;border:1px solid #e5e7eb}
    .bn-text{width:150px;height:47px;border-radius:10px;color:#fff;display:flex;align-items:center;padding:0 10px;font-size:11px;font-weight:700;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
    .g-fire{background:linear-gradient(135deg,#ff8a3d,#ff6b2c,#f43f1c)}.g-dark{background:linear-gradient(135deg,#241a15,#120c0a)}.g-purple{background:linear-gradient(135deg,#8b5cf6,#7c3aed)}.g-green{background:linear-gradient(135deg,#16c784,#0ea371)}.g-blue{background:linear-gradient(135deg,#3b9eff,#2563eb)}
    .bn-state{font-size:11px;font-weight:700;padding:3px 9px;border-radius:20px}
    .st-Live{background:#dcfce7;color:#15803d}.st-Paused{background:#f3f4f6;color:#6b7280}.st-Scheduled{background:#dbeafe;color:#1d4ed8}.st-Ended{background:#fee2e2;color:#b91c1c}
</style>

<div class="table-card">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <h5 class="mb-1"><i class="bi bi-images me-2" style="color:#8b5cf6"></i> Dashboard Banners</h5>
            <div class="text-muted small">
                Slides shown in the gym app's dashboard hero slider (after the greeting). Same banners for GymXBook and all branded apps — target by audience.
                Max {{ \App\Services\BannerService::MAX_SLIDES }} slides per gym; pinned first, then sort order.
            </div>
        </div>
        <a href="{{ url('/admin/banners/create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> New Banner</a>
    </div>

    @if(!$ready)
        <div class="alert alert-warning"><strong>Table missing.</strong> Run <em>System Update</em> or import <code>sql_create_app_banners.sql</code>.</div>
    @endif

    {{-- Preview as gym --}}
    <form method="get" class="d-flex flex-wrap align-items-end gap-2 mb-3 p-3 rounded-3" style="background:#f8f7ff;border:1px dashed #c4b5fd">
        <div style="min-width:280px">
            <label class="form-label small text-muted mb-1"><i class="bi bi-eye me-1"></i> Preview as gym</label>
            <select name="preview_gym" class="form-select form-select-sm">
                <option value="">— choose a gym —</option>
                @foreach($gyms as $g)
                    <option value="{{ $g->id }}" @selected(($previewGym->id ?? null) == $g->id)>{{ $g->gym_name }} · #{{ $g->id }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-sm btn-outline-primary">Show what they see</button>
        @if($previewGym)<a href="{{ url('/admin/banners') }}" class="btn btn-sm btn-outline-secondary">Clear</a>@endif
    </form>

    @if($preview !== null)
        @php $shown = collect($preview)->where('matched', true)->take(\App\Services\BannerService::MAX_SLIDES); @endphp
        <div class="alert alert-light border mb-4">
            <div class="fw-semibold mb-2"><i class="bi bi-buildings-fill me-1"></i>{{ $previewGym->name }} will see: <span class="badge bg-primary">{{ $shown->count() }} banner(s)</span> + greeting slide</div>
            @forelse($preview as $row)
                <div class="d-flex align-items-center gap-2 small py-1">
                    <i class="bi {{ $row['matched'] ? 'bi-check-circle-fill text-success' : 'bi-x-circle text-muted' }}"></i>
                    <span class="{{ $row['matched'] ? '' : 'text-muted' }}">{{ $row['banner']->name }}</span>
                    @if(!$row['matched'])<span class="text-muted">— {{ implode('; ', $row['reasons']) }}</span>@endif
                </div>
            @empty
                <div class="small text-muted">No live banners.</div>
            @endforelse
        </div>
    @endif

    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>Preview</th><th>Name</th><th>Audience</th><th>Schedule</th><th class="text-center">Views / Taps</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            @forelse($banners as $b)
                @php $st = $b->stateLabel(); $s = $stats[$b->id] ?? ['i' => 0, 't' => 0]; @endphp
                <tr>
                    <td>
                        @if($b->type === 'image' && $b->image_path)
                            <img src="{{ url($b->image_path) }}?v={{ $b->updated_at?->timestamp }}" class="bn-thumb" alt="">
                        @else
                            <div class="bn-text g-{{ $b->gradient }}">{{ $b->title ?: $b->name }}</div>
                        @endif
                    </td>
                    <td>
                        <div class="fw-semibold">{{ $b->name }} @if($b->pinned)<i class="bi bi-pin-angle-fill text-warning" title="Pinned"></i>@endif</div>
                        <div class="small text-muted">
                            {{ ucfirst($b->type) }} · order {{ $b->sort_order }} · {{ $b->frequency }}{{ $b->dismissible ? ' · dismissible' : '' }}
                            @if($b->action_type !== 'none') · tap → <code>{{ $b->action_value }}</code>@endif
                        </div>
                    </td>
                    <td class="small" style="max-width:220px">{{ $audience($b) }}</td>
                    <td class="small text-muted">
                        @if($b->starts_at || $b->ends_at)
                            {{ $b->starts_at?->format('d M Y H:i') ?? '—' }}<br>→ {{ $b->ends_at?->format('d M Y H:i') ?? 'no end' }}
                        @else Always @endif
                    </td>
                    <td class="text-center">
                        <div class="fw-semibold">{{ number_format($s['i']) }}</div>
                        <div class="small text-muted">{{ number_format($s['t']) }} taps{{ $s['i'] ? ' · ' . round($s['t'] / max(1, $s['i']) * 100, 1) . '%' : '' }}</div>
                    </td>
                    <td><span class="bn-state st-{{ $st }}">{{ $st }}</span></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ url('/admin/banners/' . $b->id . '/edit') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                        <form method="post" action="{{ url('/admin/banners/' . $b->id . '/toggle') }}" class="d-inline">@csrf
                            <button class="btn btn-sm {{ $b->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}" title="{{ $b->is_active ? 'Pause' : 'Go live' }}"><i class="bi {{ $b->is_active ? 'bi-pause-fill' : 'bi-play-fill' }}"></i></button>
                        </form>
                        <form method="post" action="{{ url('/admin/banners/' . $b->id) }}" class="d-inline" onsubmit="return confirm('Delete this banner?')">@csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-5"><i class="bi bi-images fs-2 d-block mb-2"></i>No banners yet. Gyms see only the greeting slide.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
