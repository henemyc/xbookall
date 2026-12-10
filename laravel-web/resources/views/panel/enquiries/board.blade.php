@extends('panel.layouts.app')

@section('title', 'Enquiry Board')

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
    .kb { display:flex; gap:12px; overflow-x:auto; padding-bottom:10px; min-height:60vh; }
    .kb-col { flex:0 0 270px; background:#f3f4f6; border-radius:14px; display:flex; flex-direction:column; max-height:78vh; }
    .kb-head { padding:12px 14px; font-weight:700; font-size:13px; display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid transparent; }
    .kb-head .cnt { background:#fff; border-radius:12px; padding:1px 8px; font-size:11px; }
    .kb-body { padding:8px; overflow-y:auto; flex:1; min-height:80px; }
    .kb-body.over { background:#eef2ff; border-radius:0 0 14px 14px; }
    .kb-card { background:#fff; border-radius:10px; padding:10px 12px; margin-bottom:8px; border:1px solid #e5e7eb; cursor:grab; font-size:13px; box-shadow:0 1px 2px rgba(0,0,0,.03); }
    .kb-card:active { cursor:grabbing; } .kb-card.dragging { opacity:.4; }
    .kb-card .nm { font-weight:700; } .kb-card .mt { color:#6b7280; font-size:11.5px; }
    .kb-card .due { font-size:11px; margin-top:6px; font-weight:600; } .due.od{color:#dc2626} .due.td{color:#d97706} .due.ok{color:#6b7280}
    .prio { width:8px;height:8px;border-radius:50%;display:inline-block;margin-right:6px } .prio-hot{background:#ef4444}.prio-warm{background:#f59e0b}.prio-cold{background:#94a3b8}
    .c-new .kb-head{border-color:#0ea5e9} .c-contacted .kb-head{border-color:#8b5cf6} .c-follow_up .kb-head{border-color:#f59e0b} .c-trial .kb-head{border-color:#22c55e} .c-negotiation .kb-head{border-color:#f97316}
    .kb-col.term { flex-basis:170px; background:#fafafa; border:1px dashed #d1d5db; } .kb-col.term .kb-body { display:flex; align-items:center; justify-content:center; color:#9ca3af; font-size:12px; text-align:center; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h5 class="mb-0"><i class="bi bi-kanban me-2"></i> Enquiry Board <span class="text-muted fs-6">— drag a card to move stage</span></h5>
    <div class="d-flex gap-2">
        <a href="{{ route('panel.enquiries.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-list-ul me-1"></i> List</a>
        @if($canPanel('enquiries.create'))<button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addEnquiryModal"><i class="bi bi-plus-circle me-1"></i> Add Enquiry</button>@endif
    </div>
</div>

@php
    $today = now('Asia/Kolkata')->toDateString();
@endphp
<div class="kb">
    @foreach($columns as $st => $rows)
    <div class="kb-col c-{{ $st }}" data-status="{{ $st }}">
        <div class="kb-head"><span>{{ $catalog['statuses'][$st] }}</span><span class="cnt">{{ $rows->count() }}</span></div>
        <div class="kb-body" ondragover="kbOver(event)" ondragleave="kbLeave(event)" ondrop="kbDrop(event, '{{ $st }}')">
            @foreach($rows as $e)
                @php $d = $e->next_follow_up_at?->setTimezone('Asia/Kolkata'); $ds = $d?->toDateString(); $cls = !$d ? 'ok' : ($ds < $today ? 'od' : ($ds === $today ? 'td' : 'ok')); @endphp
                <div class="kb-card" draggable="true" data-id="{{ $e->id }}" ondragstart="kbStart(event)" ondragend="kbEnd(event)" onclick="if(!kbDragged) location.href='{{ route('panel.enquiries.show', $e->id) }}'">
                    <div class="nm"><span class="prio prio-{{ $e->priority }}"></span>{{ $e->name }}</div>
                    <div class="mt">{{ $e->phone }} · {{ \App\Models\Enquiry::SOURCES[$e->source] ?? $e->source }}</div>
                    @if($e->interestedPlan)<div class="mt">{{ $e->interestedPlan->title }}</div>@endif
                    <div class="due {{ $cls }}">
                        @if($d)<i class="bi bi-alarm"></i> {{ $cls === 'od' ? 'Overdue · ' : ($cls === 'td' ? 'Today · ' : '') }}{{ $d->format('d M, h:i A') }}@else No follow-up set @endif
                        @if($e->assignee) · {{ explode(' ', $e->assignee->name)[0] }}@endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endforeach
    @if($canPanel('enquiries.edit'))
    <div class="kb-col term" data-status="lost"><div class="kb-head"><span>Lost</span></div>
        <div class="kb-body" ondragover="kbOver(event)" ondragleave="kbLeave(event)" ondrop="kbDrop(event, 'lost')">Drop here to mark lost</div></div>
    @endif
</div>

@include('panel.enquiries._add_modal')

<script>
let kbDragged = null, kbDragTimer = null;
function kbStart(e) { kbDragged = e.currentTarget; e.currentTarget.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; }
function kbEnd(e) { e.currentTarget.classList.remove('dragging'); clearTimeout(kbDragTimer); kbDragTimer = setTimeout(() => kbDragged = null, 50); }
function kbOver(e) { e.preventDefault(); e.currentTarget.classList.add('over'); }
function kbLeave(e) { e.currentTarget.classList.remove('over'); }
async function kbDrop(e, status) {
    e.preventDefault(); e.currentTarget.classList.remove('over');
    if (!kbDragged) return;
    const card = kbDragged, id = card.dataset.id, from = card.closest('.kb-col').dataset.status;
    if (from === status) return;
    const body = { status };
    if (status === 'lost') {
        const key = prompt('Lost reason: price / distance / joined_other / not_interested / no_response / timing / other', 'not_interested');
        if (!key) return; body.lost_reason = key;
    }
    try {
        const r = await fetch('{{ url('/panel/enquiries') }}/' + id + '/status', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify(body) });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || d.success === false) throw new Error(d.error || 'Failed');
        if (status === 'lost') card.remove(); else e.currentTarget.prepend(card);
        document.querySelectorAll('.kb-col').forEach(c => { const n = c.querySelector('.cnt'); if (n) n.textContent = c.querySelectorAll('.kb-card').length; });
        showToast('Moved to ' + status.replace('_', ' '), 'success');
    } catch (err) { showToast(err.message, 'error'); }
}
</script>
@endsection
