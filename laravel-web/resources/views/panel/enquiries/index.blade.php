@extends('panel.layouts.app')

@section('title', 'Enquiries')

@section('content')
@php
    $panelUser = auth()->user();
    $canPanel = function (...$permissions) use ($panelUser) {
        if (!$panelUser) return false;
        if (in_array($panelUser->type ?? '', ['admin', 'owner'])) return true;
        if (($panelUser->type ?? '') !== 'staff') return false;
        return $panelUser->hasAnyStaffPermission($permissions);
    };
@endphp
<style>
    .enq-tiles { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:12px; margin-bottom:18px; }
    .enq-tile { background:#fff; border:1px solid var(--border,#e9ecf3); border-radius:14px; padding:14px 16px; cursor:pointer; transition:.15s; text-decoration:none; color:inherit; display:block; }
    .enq-tile:hover { transform:translateY(-2px); box-shadow:0 6px 18px rgba(0,0,0,.06); }
    .enq-tile.active { border-color:var(--primary,#ff6b2c); box-shadow:0 0 0 2px rgba(255,107,44,.15); }
    .enq-tile .n { font-size:24px; font-weight:800; line-height:1.1; }
    .enq-tile .l { font-size:12px; color:#6b7280; font-weight:600; }
    .enq-tile.danger .n { color:#dc2626; } .enq-tile.warn .n { color:#d97706; } .enq-tile.ok .n { color:#059669; } .enq-tile.info .n { color:#2563eb; }
    .enq-filters .form-select, .enq-filters .form-control { font-size:13px; }
    .status-pill { font-size:11px; font-weight:700; padding:3px 9px; border-radius:20px; white-space:nowrap; }
    .st-new{background:#e0f2fe;color:#075985} .st-contacted{background:#ede9fe;color:#5b21b6} .st-follow_up{background:#fef3c7;color:#92400e}
    .st-trial{background:#dcfce7;color:#166534} .st-negotiation{background:#ffedd5;color:#9a3412} .st-converted{background:#d1fae5;color:#065f46} .st-lost{background:#fee2e2;color:#991b1b}
    .prio { width:8px; height:8px; border-radius:50%; display:inline-block; margin-right:6px; }
    .prio-hot{background:#ef4444} .prio-warm{background:#f59e0b} .prio-cold{background:#94a3b8}
    .due-overdue { color:#dc2626; font-weight:700; } .due-today { color:#d97706; font-weight:700; }
    .enq-row td { vertical-align:middle; }
    .bulkbar { display:none; background:#111827; color:#fff; border-radius:12px; padding:10px 14px; margin-bottom:10px; align-items:center; gap:10px; }
    .bulkbar.show { display:flex; flex-wrap:wrap; }
</style>

@php
    $s = $stats;
@endphp
<div class="enq-tiles">
    <a class="enq-tile {{ ($filters['status'] ?? 'open') === 'open' && empty($filters['due']) ? 'active' : '' }}" href="{{ route('panel.enquiries.index') }}"><div class="n">{{ $s['open'] }}</div><div class="l">Open leads</div></a>
    <a class="enq-tile danger {{ ($filters['due'] ?? '') === 'overdue' ? 'active' : '' }}" href="{{ route('panel.enquiries.index', ['due' => 'overdue']) }}"><div class="n">{{ $s['overdue'] }}</div><div class="l">Overdue follow-ups</div></a>
    <a class="enq-tile warn {{ ($filters['due'] ?? '') === 'today' ? 'active' : '' }}" href="{{ route('panel.enquiries.index', ['due' => 'today']) }}"><div class="n">{{ $s['due_today'] }}</div><div class="l">Due today</div></a>
    <a class="enq-tile info {{ ($filters['priority'] ?? '') === 'hot' ? 'active' : '' }}" href="{{ route('panel.enquiries.index', ['priority' => 'hot']) }}"><div class="n">{{ $s['hot'] }}</div><div class="l">Hot leads</div></a>
    <a class="enq-tile ok {{ ($filters['status'] ?? '') === 'trial' ? 'active' : '' }}" href="{{ route('panel.enquiries.index', ['status' => 'trial']) }}"><div class="n">{{ $s['trial_active'] }}</div><div class="l">On trial</div></a>
    <a class="enq-tile ok {{ ($filters['status'] ?? '') === 'converted' ? 'active' : '' }}" href="{{ route('panel.enquiries.index', ['status' => 'converted']) }}"><div class="n">{{ $s['conversion_rate'] }}%</div><div class="l">Conversion this month ({{ $s['converted_month'] }}/{{ $s['this_month'] }})</div></a>
</div>

<div class="table-card">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h5 class="mb-0"><i class="bi bi-person-plus me-2"></i> Enquiries <span class="text-muted fs-6" id="enqTotal">({{ $enquiries->total() }})</span></h5>
        <div class="d-flex gap-2">
            <a href="{{ route('panel.enquiries.board') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-kanban me-1"></i> Board</a>
            @if($canPanel('enquiries.create'))
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addEnquiryModal"><i class="bi bi-plus-circle me-1"></i> Add Enquiry</button>
            @endif
        </div>
    </div>

    <form id="enqFilters" class="row g-2 enq-filters mb-3" onsubmit="return false;">
        <div class="col-md-3"><input type="text" name="search" class="form-control" placeholder="🔍 Name, phone, goal…" value="{{ $filters['search'] ?? '' }}"></div>
        <div class="col-md-2">
            <select name="status" class="form-select">
                <option value="open" {{ ($filters['status'] ?? 'open') === 'open' ? 'selected' : '' }}>All open</option>
                @foreach($catalog['statuses'] as $k => $v)<option value="{{ $k }}" {{ ($filters['status'] ?? '') === $k ? 'selected' : '' }}>{{ $v }}</option>@endforeach
                <option value="all" {{ ($filters['status'] ?? '') === 'all' ? 'selected' : '' }}>Everything</option>
            </select>
        </div>
        <div class="col-md-2">
            <select name="due" class="form-select">
                <option value="">Any follow-up</option>
                <option value="overdue" {{ ($filters['due'] ?? '') === 'overdue' ? 'selected' : '' }}>Overdue</option>
                <option value="today" {{ ($filters['due'] ?? '') === 'today' ? 'selected' : '' }}>Due today</option>
                <option value="upcoming" {{ ($filters['due'] ?? '') === 'upcoming' ? 'selected' : '' }}>Upcoming</option>
                <option value="none" {{ ($filters['due'] ?? '') === 'none' ? 'selected' : '' }}>No date set</option>
            </select>
        </div>
        <div class="col-md-2">
            <select name="source" class="form-select">
                <option value="">Any source</option>
                @foreach($catalog['sources'] as $k => $v)<option value="{{ $k }}" {{ ($filters['source'] ?? '') === $k ? 'selected' : '' }}>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-1">
            <select name="priority" class="form-select">
                <option value="">Priority</option>
                @foreach($catalog['priorities'] as $k => $v)<option value="{{ $k }}" {{ ($filters['priority'] ?? '') === $k ? 'selected' : '' }}>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2">
            <select name="assigned_to" class="form-select">
                <option value="">Anyone</option>
                @foreach($staff as $u)<option value="{{ $u['id'] }}" {{ (string)($filters['assigned_to'] ?? '') === (string)$u['id'] ? 'selected' : '' }}>{{ $u['name'] }}</option>@endforeach
            </select>
        </div>
    </form>

    <div class="bulkbar" id="bulkBar">
        <strong><span id="bulkCount">0</span> selected</strong>
        @if($canPanel('enquiries.edit'))
        <select id="bulkAssign" class="form-select form-select-sm" style="width:auto"><option value="">Assign to…</option>@foreach($staff as $u)<option value="{{ $u['id'] }}">{{ $u['name'] }}</option>@endforeach</select>
        <select id="bulkStatus" class="form-select form-select-sm" style="width:auto"><option value="">Move to…</option>@foreach($catalog['statuses'] as $k => $v)@if($k !== 'converted')<option value="{{ $k }}">{{ $v }}</option>@endif @endforeach</select>
        @endif
        @if($canPanel('enquiries.delete'))<button class="btn btn-sm btn-outline-light" onclick="bulkAct('delete')"><i class="bi bi-trash"></i> Delete</button>@endif
        <button class="btn btn-sm btn-link text-white ms-auto" onclick="clearBulk()">Clear</button>
    </div>

    <div class="table-responsive" id="enqTableWrap">
        @include('panel.enquiries._table', ['enquiries' => $enquiries])
    </div>
    <div id="enqPagination">@include('panel.enquiries._pagination', ['enquiries' => $enquiries])</div>
</div>

@include('panel.enquiries._add_modal')

<script>
(function () {
    const form = document.getElementById('enqFilters');
    const wrap = document.getElementById('enqTableWrap');
    const pag  = document.getElementById('enqPagination');
    let t;

    async function load(url) {
        const params = new URLSearchParams(new FormData(form));
        params.set('partial', '1');
        const target = url ? url + (url.includes('?') ? '&' : '?') + params.toString() : '{{ route('panel.enquiries.index') }}?' + params.toString();
        wrap.style.opacity = .5;
        try {
            const r = await fetch(target, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
            const d = await r.json();
            wrap.innerHTML = d.html; pag.innerHTML = d.pagination;
            document.getElementById('enqTotal').textContent = '(' + d.total + ')';
            const clean = new URL(window.location); clean.search = params.toString().replace(/&?partial=1/, ''); history.replaceState(null, '', clean);
            clearBulk();
        } finally { wrap.style.opacity = 1; }
    }
    form.querySelectorAll('select').forEach(s => s.addEventListener('change', () => load()));
    form.querySelector('[name=search]').addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => load(), 350); });
    document.addEventListener('click', e => {
        const a = e.target.closest('#enqPagination a[href]');
        if (a) { e.preventDefault(); load(a.getAttribute('href')); }
    });
    window.reloadEnquiries = () => load();
    if (location.hash === '#add' && document.getElementById('addEnquiryModal')) new bootstrap.Modal('#addEnquiryModal').show();

    // bulk
    window.selectedIds = () => [...document.querySelectorAll('.enq-check:checked')].map(c => c.value);
    document.addEventListener('change', e => {
        if (e.target.id === 'enqCheckAll') document.querySelectorAll('.enq-check').forEach(c => c.checked = e.target.checked);
        if (e.target.classList.contains('enq-check') || e.target.id === 'enqCheckAll') {
            const n = selectedIds().length;
            document.getElementById('bulkCount').textContent = n;
            document.getElementById('bulkBar').classList.toggle('show', n > 0);
        }
    });
    window.clearBulk = () => { document.querySelectorAll('.enq-check, #enqCheckAll').forEach(c => c.checked = false); document.getElementById('bulkBar').classList.remove('show'); };
    window.bulkAct = async (action, extra = {}) => {
        const ids = selectedIds(); if (!ids.length) return;
        if (action === 'delete' && !confirm('Delete ' + ids.length + ' enquiries?')) return;
        const r = await fetch('{{ route('panel.enquiries.bulk') }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ ids, action, ...extra }) });
        const d = await r.json().catch(() => ({}));
        showToast(d.message || d.error || 'Done', d.success ? 'success' : 'error');
        load();
    };
    document.getElementById('bulkAssign')?.addEventListener('change', function () { if (this.value) { bulkAct('assign', { assigned_to: this.value }); this.value = ''; } });
    document.getElementById('bulkStatus')?.addEventListener('change', function () {
        if (!this.value) return;
        const extra = { status: this.value };
        if (this.value === 'lost') extra.lost_reason = prompt('Lost reason (price / distance / joined_other / not_interested / no_response / timing / other):', 'not_interested') || 'other';
        bulkAct('status', extra); this.value = '';
    });
})();
</script>
@endsection
