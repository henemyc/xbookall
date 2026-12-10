@extends('admin.layouts.app')

@section('title', 'Gym Management')

@section('content')
@php
    // Plain URLs (no route names) so the page never depends on route cache state.
    $gymsListUrl = url('/admin/gyms');
    $gymsStoreUrl = url('/admin/gyms');
    $statusLabels = ['' => 'All', 'active' => 'Active', 'expired' => 'Expired', 'inactive' => 'Inactive'];
@endphp

<div class="gx-scope">
{{-- ============ Page header ============ --}}
<div class="gx-header mb-4">
    <div>
        <h4 class="gx-page-title mb-1"><i class="bi bi-buildings-fill"></i> Gyms</h4>
        <div class="text-muted" style="font-size:13px;">Manage every gym account, subscription and activity from one place.</div>
    </div>
    <button type="button" class="btn gx-btn-primary" data-bs-toggle="modal" data-bs-target="#createGymModal">
        <i class="bi bi-plus-lg me-1"></i> Create Gym
    </button>
</div>

{{-- ============ Status summary cards (clickable filters) ============ --}}
<div class="row g-3 mb-4" id="gymStatusFilters">
    <div class="col-6 col-xl-3">
        <button type="button" data-status="" class="gx-stat {{ $status === '' ? 'active' : '' }}" style="--c:#8b5cf6;">
            <div class="gx-stat-icon"><i class="bi bi-buildings-fill"></i></div>
            <div><div class="gx-stat-value" data-count="all">{{ number_format($counts['all']) }}</div><div class="gx-stat-label">All gyms</div></div>
        </button>
    </div>
    <div class="col-6 col-xl-3">
        <button type="button" data-status="active" class="gx-stat {{ $status === 'active' ? 'active' : '' }}" style="--c:#16c784;">
            <div class="gx-stat-icon"><i class="bi bi-check-circle"></i></div>
            <div><div class="gx-stat-value" data-count="active">{{ number_format($counts['active']) }}</div><div class="gx-stat-label">Active</div></div>
        </button>
    </div>
    <div class="col-6 col-xl-3">
        <button type="button" data-status="expired" class="gx-stat {{ $status === 'expired' ? 'active' : '' }}" style="--c:#ff4d4f;">
            <div class="gx-stat-icon"><i class="bi bi-hourglass-bottom"></i></div>
            <div><div class="gx-stat-value" data-count="expired">{{ number_format($counts['expired']) }}</div><div class="gx-stat-label">Expired</div></div>
        </button>
    </div>
    <div class="col-6 col-xl-3">
        <button type="button" data-status="inactive" class="gx-stat {{ $status === 'inactive' ? 'active' : '' }}" style="--c:#6b7280;">
            <div class="gx-stat-icon"><i class="bi bi-pause-circle"></i></div>
            <div><div class="gx-stat-value" data-count="inactive">{{ number_format($counts['inactive']) }}</div><div class="gx-stat-label">Inactive</div></div>
        </button>
    </div>
</div>

{{-- ============ Table card ============ --}}
<div class="table-card gx-card">
    <div class="gx-toolbar">
        <form id="gymSearchForm" action="{{ $gymsListUrl }}" method="GET" autocomplete="off" class="gx-search">
            <input type="hidden" name="status" id="gymStatusInput" value="{{ $status }}">
            <input type="hidden" name="per_page" id="gymPerPageInput" value="{{ $perPage }}">
            <i class="bi bi-search gx-search-icon" id="gymSearchIcon"></i>
            <input type="text" name="search" id="gymSearchInput" class="form-control" placeholder="Search gym, owner, phone or ID…  ( / )" value="{{ $search }}">
            <button type="button" class="gx-search-clear {{ $search === '' ? 'd-none' : '' }}" id="gymSearchClear" title="Clear search"><i class="bi bi-x-lg"></i></button>
        </form>

        <div class="gx-toolbar-right">
            <span class="gx-filter-pill" id="gymActiveFilter" data-status="{{ $status }}">
                <i class="bi bi-funnel"></i> <span>{{ $statusLabels[$status] ?? 'All' }}</span>
            </span>
            <label class="gx-perpage">
                <span>Rows</span>
                <select class="form-select form-select-sm" id="gymPerPageSelect">
                    @foreach([10, 20, 50, 100] as $n)
                        <option value="{{ $n }}" {{ (int) $perPage === $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    <div id="gymTableWrap" class="gx-fade">
        @include('admin.gyms._table')
    </div>
</div>

{{-- ============ Create gym modal ============ --}}
<div class="modal fade" id="createGymModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <form class="modal-content gx-modal" id="createGymForm">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title"><i class="bi bi-buildings-fill"></i> Create Gym Account</h5>
                    <div class="text-muted small">Creates a Gym Owner directly — no WhatsApp OTP required for Super Admin.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Gym Name <span class="text-danger">*</span></label><input class="form-control" name="business_name" placeholder="e.g. Iron Paradise Fitness" required></div>
                    <div class="col-md-6"><label class="form-label">Owner Name <span class="text-danger">*</span></label><input class="form-control" name="owner_name" placeholder="Full name" required></div>
                    <div class="col-md-6"><label class="form-label">Phone <span class="text-danger">*</span></label><input class="form-control" name="phone_number" inputmode="numeric" placeholder="10-digit mobile" required></div>
                    <div class="col-md-6"><label class="form-label">Email <span class="text-muted">(optional)</span></label><input class="form-control" type="email" name="email" placeholder="owner@example.com"></div>
                    <div class="col-md-6"><label class="form-label">Password <span class="text-danger">*</span></label><input class="form-control" type="password" name="password" minlength="6" placeholder="Min 6 characters" required></div>
                    <div class="col-md-6"><label class="form-label">Source</label><select class="form-select" name="acquisition_source"><option value="super_admin">Super Admin</option><option value="google_search">Google Search</option><option value="play_store">Google Play Store</option><option value="social_media">Instagram / Facebook</option><option value="referral">Referral</option><option value="other">Other</option></select></div>
                    <div class="col-12"><label class="form-label">Address</label><textarea class="form-control" name="address" rows="2" placeholder="Street, city, state"></textarea></div>
                    <div class="col-12"><label class="form-label">Source detail / referral <span class="text-muted">(optional)</span></label><input class="form-control" name="acquisition_detail"></div>
                </div>
                <div class="alert alert-danger small mt-3 mb-0 d-none" id="createGymError"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn gx-btn-primary" id="createGymSubmit" type="submit"><i class="bi bi-check-lg me-1"></i>Create Gym</button>
            </div>
        </form>
    </div>
</div>
</div>{{-- /.gx-scope --}}

@push('styles')
<style>
/* ---------- Theme (Super Admin = purple) ---------- */
.gx-scope { --gx:#8b5cf6; --gx-dark:#7c3aed; --gx-rgb:139,92,246; }

/* ---------- Page header ---------- */
.gx-header { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; flex-wrap:wrap; }
.gx-page-title { font-family:'Space Grotesk',sans-serif; font-weight:800; font-size:24px; letter-spacing:-.3px; }
.gx-page-title i { color:var(--gx); }
.gx-btn-primary { background:linear-gradient(135deg,var(--gx),var(--gx-dark)); color:#fff; border:none; border-radius:12px; padding:10px 18px; font-weight:600; box-shadow:0 6px 16px rgba(var(--gx-rgb),.28); transition:transform .15s, box-shadow .15s; }
.gx-btn-primary:hover { color:#fff; transform:translateY(-1px); box-shadow:0 10px 22px rgba(var(--gx-rgb),.34); }

/* ---------- Stat filter cards ---------- */
.gx-stat { width:100%; text-align:left; display:flex; align-items:center; gap:14px; background:var(--card-bg); border:1.5px solid var(--border); border-radius:16px; padding:16px 18px; transition:all .2s cubic-bezier(.4,0,.2,1); cursor:pointer; position:relative; overflow:hidden; }
.gx-stat::after { content:''; position:absolute; inset:0 auto 0 0; width:4px; background:var(--c); opacity:0; transition:opacity .2s; }
.gx-stat:hover { border-color:color-mix(in srgb, var(--c) 45%, var(--border)); transform:translateY(-2px); box-shadow:0 10px 24px rgba(15,23,42,.06); }
.gx-stat.active { border-color:var(--c); box-shadow:0 0 0 4px color-mix(in srgb, var(--c) 14%, transparent); }
.gx-stat.active::after { opacity:1; }
.gx-stat-icon { width:44px; height:44px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:20px; color:var(--c); background:color-mix(in srgb, var(--c) 12%, transparent); flex-shrink:0; }
.gx-stat-value { font-family:'Space Grotesk',sans-serif; font-weight:800; font-size:24px; line-height:1.1; }
.gx-stat-label { font-size:12px; color:var(--text-secondary); font-weight:600; text-transform:uppercase; letter-spacing:.4px; margin-top:2px; }

/* ---------- Toolbar ---------- */
.gx-card { padding:0; overflow:hidden; }
.gx-toolbar { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; padding:16px 20px; border-bottom:1px solid var(--border); background:#fff; }
.gx-search { position:relative; flex:1 1 320px; max-width:520px; }
.gx-search .form-control { padding:10px 40px 10px 42px; border-radius:12px; border:1.5px solid var(--border); font-size:14px; transition:all .2s; }
.gx-search .form-control:focus { border-color:var(--gx); box-shadow:0 0 0 4px rgba(var(--gx-rgb),.12); }
.gx-search-icon { position:absolute; left:15px; top:50%; transform:translateY(-50%); color:var(--text-secondary); font-size:15px; pointer-events:none; }
.gx-search-clear { position:absolute; right:8px; top:50%; transform:translateY(-50%); border:none; background:var(--bg); color:var(--text-secondary); width:26px; height:26px; border-radius:8px; font-size:11px; display:flex; align-items:center; justify-content:center; }
.gx-search-clear:hover { background:var(--border); color:var(--text); }
.gx-toolbar-right { display:flex; align-items:center; gap:12px; }
.gx-filter-pill { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; color:var(--text-secondary); background:var(--bg); border:1px solid var(--border); border-radius:999px; padding:6px 12px; }
.gx-perpage { display:flex; align-items:center; gap:8px; font-size:12px; color:var(--text-secondary); font-weight:600; margin:0; }
.gx-perpage .form-select { width:auto; border-radius:10px; font-size:13px; padding-right:28px; }

/* ---------- Table ---------- */
.gx-table-wrap { min-height:200px; }
.gx-table thead th { white-space:nowrap; }
.gx-table tbody td { padding:14px 16px; }
.gx-row { cursor:pointer; }
.gx-row:hover { background:rgba(var(--gx-rgb),.04) !important; }
.gx-srno { font-size:12px; font-weight:600; }
.gx-avatar { width:42px; height:42px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-family:'Space Grotesk',sans-serif; font-weight:800; font-size:17px; flex-shrink:0; }
.gx-title { font-weight:600; font-size:14px; max-width:260px; }
.gx-sub { font-size:12px; color:var(--text-secondary); display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-top:1px; }
.gx-id { font-family:'Space Grotesk',sans-serif; font-weight:600; }
.gx-dot { width:3px; height:3px; border-radius:50%; background:var(--text-secondary); opacity:.5; display:inline-block; }
.gx-contact { font-size:13px; white-space:nowrap; }
.gx-contact i { color:var(--text-secondary); margin-right:4px; font-size:12px; }
.gx-chip { display:inline-block; font-size:11px; font-weight:700; padding:4px 10px; border-radius:8px; letter-spacing:.2px; white-space:nowrap; }
.gx-chip-soft { background:color-mix(in srgb, var(--c) 12%, transparent); color:var(--c); }
.gx-status { display:inline-flex; align-items:center; gap:7px; font-size:12px; font-weight:700; padding:5px 11px 5px 9px; border-radius:999px; white-space:nowrap; }
.gx-status .dot { width:7px; height:7px; border-radius:50%; background:currentColor; box-shadow:0 0 0 3px color-mix(in srgb, currentColor 20%, transparent); }
.gx-status-active { background:rgba(22,199,132,.1); color:#0d9c5f; }
.gx-status-expired { background:rgba(255,77,79,.1); color:#d9363e; }
.gx-status-inactive { background:rgba(107,114,128,.12); color:#4b5563; }
.gx-btn-view { width:34px; height:34px; border-radius:10px; border:1.5px solid var(--border); color:var(--text-secondary); display:inline-flex; align-items:center; justify-content:center; transition:all .15s; }
.gx-row:hover .gx-btn-view, .gx-btn-view:hover { background:var(--gx); border-color:var(--gx); color:#fff; transform:translateX(2px); }

/* ---------- Empty state ---------- */
.gx-empty { text-align:center; padding:56px 20px; }
.gx-empty-icon { width:64px; height:64px; border-radius:18px; margin:0 auto 14px; background:var(--bg); color:var(--text-secondary); display:flex; align-items:center; justify-content:center; font-size:28px; }
.gx-empty-title { font-family:'Space Grotesk',sans-serif; font-weight:700; font-size:16px; }
.gx-empty-sub { font-size:13px; color:var(--text-secondary); margin-top:4px; }

/* ---------- Pagination ---------- */
.gx-pagination { padding:14px 20px; border-top:1px solid var(--border); background:#fff; }
.gx-page-summary { font-size:13px; color:var(--text-secondary); }
.gx-page-summary strong { color:var(--text); font-weight:600; }
.gx-pages { list-style:none; display:flex; align-items:center; gap:4px; margin:0; padding:0; }
.gx-pages li a, .gx-pages li span { min-width:36px; height:36px; padding:0 10px; display:inline-flex; align-items:center; justify-content:center; border-radius:10px; font-size:13px; font-weight:600; color:var(--text-secondary); text-decoration:none; border:1.5px solid transparent; transition:all .15s; }
.gx-pages li a:hover { background:var(--bg); color:var(--text); border-color:var(--border); }
.gx-pages li.active span { background:linear-gradient(135deg,var(--gx),var(--gx-dark)); color:#fff; box-shadow:0 6px 14px rgba(var(--gx-rgb),.3); }
.gx-page-jump .form-control:focus { border-color:var(--gx); box-shadow:0 0 0 4px rgba(var(--gx-rgb),.12); }
.gx-pages li.disabled a { opacity:.35; pointer-events:none; }
.gx-pages li.gap span { min-width:24px; padding:0; color:var(--text-secondary); }
.gx-page-jump .form-control { border-radius:10px; text-align:center; font-weight:600; }

/* ---------- Loading / transition ---------- */
.gx-fade { transition:opacity .15s ease; }
.gx-fade.loading { opacity:.45; pointer-events:none; }
@keyframes gxSpin { to { transform:translateY(-50%) rotate(360deg); } }
.gx-search-icon.spin { animation:gxSpin .8s linear infinite; }

/* ---------- Modal ---------- */
.gx-modal { border:none; border-radius:20px; overflow:hidden; }
.gx-modal .modal-header { border-bottom:1px solid var(--border); padding:20px 24px; align-items:flex-start; }
.gx-modal .modal-title { font-family:'Space Grotesk',sans-serif; font-weight:700; }
.gx-modal .modal-body { padding:24px; }
.gx-modal .modal-footer { border-top:1px solid var(--border); padding:16px 24px; }
.gx-modal .form-label { font-size:13px; font-weight:600; }
.gx-modal .form-control, .gx-modal .form-select { border-radius:10px; }

@media (max-width: 768px) {
    .gx-stat-value { font-size:20px; }
    .gx-toolbar { padding:14px; }
    .gx-pagination { justify-content:center !important; }
    .gx-page-jump { display:none !important; }
}
</style>
@endpush

@push('scripts')
<script>
// ---------- Create gym ----------
document.getElementById('createGymForm').addEventListener('submit', async function (event) {
    event.preventDefault();
    const form = event.currentTarget;
    const error = document.getElementById('createGymError');
    const button = document.getElementById('createGymSubmit');
    error.classList.add('d-none');
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Creating…';
    try {
        const response = await fetch('{{ $gymsStoreUrl }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value, 'Accept': 'application/json' },
            body: new FormData(form)
        });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.error || 'Could not create gym account');
        window.location.href = data.redirect;
    } catch (e) {
        error.textContent = e.message;
        error.classList.remove('d-none');
        button.disabled = false;
        button.innerHTML = '<i class="bi bi-check-lg me-1"></i>Create Gym';
    }
});

// ---------- Live search / filter / pagination ----------
(function () {
    const listUrl = '{{ $gymsListUrl }}';
    const labels = @json($statusLabels);
    const wrap = document.getElementById('gymTableWrap');
    const searchInput = document.getElementById('gymSearchInput');
    const searchIcon = document.getElementById('gymSearchIcon');
    const clearBtn = document.getElementById('gymSearchClear');
    const statusInput = document.getElementById('gymStatusInput');
    const perPageInput = document.getElementById('gymPerPageInput');
    const perPageSelect = document.getElementById('gymPerPageSelect');
    const filterPill = document.getElementById('gymActiveFilter');
    const filterBtns = document.querySelectorAll('#gymStatusFilters [data-status]');
    let debounce = null, controller = null;

    function params(page) {
        const p = new URLSearchParams();
        const s = searchInput.value.trim();
        if (s) p.set('search', s);
        if (statusInput.value) p.set('status', statusInput.value);
        if (perPageInput.value && perPageInput.value !== '20') p.set('per_page', perPageInput.value);
        if (page && page > 1) p.set('page', page);
        return p;
    }

    async function load(page, opts = {}) {
        if (controller) controller.abort();
        controller = new AbortController();
        const q = params(page);
        const url = listUrl + (q.toString() ? '?' + q.toString() : '');
        wrap.classList.add('loading');
        searchIcon.classList.add('spin');
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, signal: controller.signal });
            const data = await res.json();
            if (data && data.html !== undefined) {
                wrap.innerHTML = data.html;
                if (data.counts) Object.keys(data.counts).forEach(k => {
                    const el = document.querySelector('[data-count="' + k + '"]');
                    if (el) el.textContent = Number(data.counts[k]).toLocaleString();
                });
                history.replaceState(null, '', url);
                if (opts.scroll) wrap.closest('.gx-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        } catch (e) {
            if (e.name !== 'AbortError') console.error(e);
        } finally {
            wrap.classList.remove('loading');
            searchIcon.classList.remove('spin');
        }
    }

    // Search
    searchInput.addEventListener('input', function () {
        clearBtn.classList.toggle('d-none', this.value === '');
        clearTimeout(debounce);
        debounce = setTimeout(() => load(1), 300);
    });
    document.getElementById('gymSearchForm').addEventListener('submit', e => { e.preventDefault(); clearTimeout(debounce); load(1); });
    clearBtn.addEventListener('click', () => { searchInput.value = ''; clearBtn.classList.add('d-none'); searchInput.focus(); load(1); });
    // "/" focuses search (like GitHub)
    document.addEventListener('keydown', e => {
        if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) { e.preventDefault(); searchInput.focus(); }
        if (e.key === 'Escape' && document.activeElement === searchInput && searchInput.value) { searchInput.value = ''; clearBtn.classList.add('d-none'); load(1); }
    });

    // Status filter cards
    filterBtns.forEach(btn => btn.addEventListener('click', function () {
        filterBtns.forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        statusInput.value = this.dataset.status;
        filterPill.querySelector('span').textContent = labels[this.dataset.status] || 'All';
        load(1);
    }));

    // Rows per page
    perPageSelect.addEventListener('change', function () { perPageInput.value = this.value; load(1); });

    // Pagination links, jump box, and row click (event delegation — content is replaced by AJAX)
    wrap.addEventListener('click', function (e) {
        const link = e.target.closest('.gx-pages a[data-page]');
        if (link) {
            e.preventDefault();
            if (link.parentElement.classList.contains('disabled')) return;
            load(parseInt(link.dataset.page, 10), { scroll: true });
            return;
        }
        if (e.target.closest('a, button, input')) return; // let real controls work
        const row = e.target.closest('tr.gx-row[data-href]');
        if (row) window.location.href = row.dataset.href;
    });
    wrap.addEventListener('keydown', function (e) {
        const jump = e.target.closest('[data-page-jump]');
        if (!jump || e.key !== 'Enter') return;
        e.preventDefault();
        const max = parseInt(jump.max, 10) || 1;
        const val = Math.min(max, Math.max(1, parseInt(jump.value, 10) || 1));
        load(val, { scroll: true });
    });
    wrap.addEventListener('change', function (e) {
        const jump = e.target.closest('[data-page-jump]');
        if (!jump) return;
        const max = parseInt(jump.max, 10) || 1;
        const val = Math.min(max, Math.max(1, parseInt(jump.value, 10) || 1));
        if (val !== parseInt(jump.defaultValue, 10)) load(val, { scroll: true });
    });
})();
</script>
@endpush
@endsection
