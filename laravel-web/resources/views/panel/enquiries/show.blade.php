@extends('panel.layouts.app')

@section('title', 'Enquiry · ' . $enquiry->name)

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
    .status-pill { font-size:12px; font-weight:700; padding:4px 11px; border-radius:20px; }
    .st-new{background:#e0f2fe;color:#075985} .st-contacted{background:#ede9fe;color:#5b21b6} .st-follow_up{background:#fef3c7;color:#92400e}
    .st-trial{background:#dcfce7;color:#166534} .st-negotiation{background:#ffedd5;color:#9a3412} .st-converted{background:#d1fae5;color:#065f46} .st-lost{background:#fee2e2;color:#991b1b}
    .pipe { display:flex; gap:4px; margin:14px 0 4px; }
    .pipe span { flex:1; height:6px; border-radius:4px; background:#e5e7eb; }
    .pipe span.done { background:#22c55e; } .pipe span.cur { background:var(--primary,#ff6b2c); } .pipe span.lost { background:#ef4444; }
    .pipe-labels { display:flex; gap:4px; font-size:10.5px; color:#6b7280; } .pipe-labels span { flex:1; text-align:center; }
    .kv { display:grid; grid-template-columns:130px 1fr; gap:6px 12px; font-size:13.5px; } .kv dt { color:#6b7280; font-weight:500; } .kv dd { margin:0; font-weight:600; }
    .tl { position:relative; padding-left:26px; } .tl:before { content:''; position:absolute; left:9px; top:6px; bottom:6px; width:2px; background:#e5e7eb; }
    .tl-item { position:relative; padding-bottom:16px; }
    .tl-item .dot { position:absolute; left:-26px; top:2px; width:20px; height:20px; border-radius:50%; background:#fff; border:2px solid #cbd5e1; display:flex; align-items:center; justify-content:center; font-size:10px; color:#475569; }
    .tl-item.call .dot{border-color:#3b82f6;color:#3b82f6} .tl-item.whatsapp .dot{border-color:#22c55e;color:#22c55e} .tl-item.visit .dot{border-color:#f59e0b;color:#f59e0b} .tl-item.note .dot{border-color:#94a3b8}
    .tl-item .when { font-size:11.5px; color:#9ca3af; }
    .quick-actions .btn { border-radius:10px; }
    .card-sec { background:#fff; border:1px solid var(--border,#e9ecf3); border-radius:16px; padding:20px 22px; margin-bottom:16px; }
    .card-sec h6 { font-weight:700; margin-bottom:12px; }
    .overdue-banner { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; border-radius:12px; padding:10px 14px; font-size:13px; }
</style>

@php
    $e = $enquiry;
    $steps = ['new','contacted','follow_up','trial','negotiation','converted'];
    $curIdx = array_search($e->status, $steps, true);
    $isLost = $e->status === 'lost';
    $today = now('Asia/Kolkata');
    $canEdit = $canPanel('enquiries.edit');
    $canConvert = $canEdit && $canPanel('members.create') && $e->status !== 'converted';
@endphp

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <a href="{{ route('panel.enquiries.index') }}" class="text-muted small text-decoration-none"><i class="bi bi-arrow-left"></i> Enquiries</a>
        <h4 class="mb-0 mt-1 fw-bold">{{ $e->name }}
            <span class="status-pill st-{{ $e->status }} ms-2 align-middle">{{ $e->status_label }}</span>
            <span class="badge bg-light text-dark border ms-1 align-middle">{{ ucfirst($e->priority) }}</span>
        </h4>
        <div class="text-muted small mt-1">#{{ $e->id }} · {{ \App\Models\Enquiry::SOURCES[$e->source] ?? $e->source }} · added {{ $e->created_at->setTimezone('Asia/Kolkata')->format('d M Y') }} · {{ $e->days_in_pipeline }} day{{ $e->days_in_pipeline === 1 ? '' : 's' }} in pipeline</div>
    </div>
    <div class="d-flex gap-2 quick-actions flex-wrap">
        <a class="btn btn-outline-secondary" href="tel:+91{{ $e->phone }}"><i class="bi bi-telephone me-1"></i> Call</a>
        <a class="btn btn-success" href="{{ $whatsappLink }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-1"></i> WhatsApp</a>
        @if($canConvert)
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#convertModal"><i class="bi bi-person-check me-1"></i> Convert to member</button>
        @elseif($e->status === 'converted' && $e->member)
            <a class="btn btn-outline-success" href="{{ route('panel.members.show', $e->converted_member_id) }}"><i class="bi bi-check2-circle me-1"></i> Member #{{ $e->converted_member_id }} · {{ $e->member->name }}</a>
        @endif
    </div>
</div>

@if($e->isOpen() && $e->is_overdue)
    <div class="overdue-banner mb-3"><i class="bi bi-exclamation-triangle me-1"></i> Follow-up was due {{ $e->next_follow_up_at->setTimezone('Asia/Kolkata')->diffForHumans() }}. Log the outcome below.</div>
@endif

{{-- Pipeline bar --}}
<div class="card-sec py-3">
    <div class="pipe">
        @foreach($steps as $i => $st)
            <span class="{{ $isLost ? 'lost' : ($curIdx !== false && $i < $curIdx ? 'done' : ($i === $curIdx ? 'cur' : '')) }}"></span>
        @endforeach
    </div>
    <div class="pipe-labels">@foreach($steps as $st)<span>{{ \App\Models\Enquiry::STATUSES[$st] }}</span>@endforeach</div>
    @if($isLost)<div class="small text-danger mt-2"><i class="bi bi-x-circle me-1"></i> Marked lost — {{ \App\Models\Enquiry::LOST_REASONS[$e->lost_reason] ?? $e->lost_reason }}. @if($canEdit)<a href="#" onclick="quickStatus('follow_up');return false;">Reopen</a>@endif</div>@endif
</div>

<div class="row g-3">
    {{-- LEFT: follow-up form + timeline --}}
    <div class="col-lg-7">
        @if($canEdit && $e->isOpen())
        <div class="card-sec">
            <h6><i class="bi bi-journal-plus me-1"></i> Log a follow-up</h6>
            <form id="fuForm" onsubmit="saveFollowup(event)">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small">Type</label>
                        <select name="type" class="form-select form-select-sm">@foreach($catalog['followup_types'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Outcome</label>
                        <select name="outcome" class="form-select form-select-sm" onchange="fuOutcome(this.value)"><option value="">—</option>@foreach($catalog['followup_outcomes'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">Next follow-up</label>
                        <div class="input-group input-group-sm">
                            <input name="next_follow_up_at" type="datetime-local" class="form-control" id="fuNext">
                            <button class="btn btn-outline-secondary" type="button" onclick="fuIn(1)">+1d</button>
                            <button class="btn btn-outline-secondary" type="button" onclick="fuIn(3)">+3d</button>
                            <button class="btn btn-outline-secondary" type="button" onclick="fuIn(7)">+1w</button>
                        </div>
                    </div>
                    <div class="col-12" id="trialWrap" style="display:none">
                        <div class="row g-2">
                            <div class="col-6"><label class="form-label small">Trial start</label><input name="trial_start" type="date" class="form-control form-control-sm" value="{{ $today->toDateString() }}"></div>
                            <div class="col-6"><label class="form-label small">Trial end</label><input name="trial_end" type="date" class="form-control form-control-sm" value="{{ $today->copy()->addDays(3)->toDateString() }}"></div>
                        </div>
                    </div>
                    <div class="col-12" id="lostWrap" style="display:none">
                        <label class="form-label small">Lost reason</label>
                        <select name="lost_reason" class="form-select form-select-sm">@foreach($catalog['lost_reasons'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="col-12"><textarea name="remark" rows="2" class="form-control form-control-sm" placeholder="What was discussed? Objections? Promised callback?"></textarea></div>
                    <div class="col-12 d-flex justify-content-between align-items-center">
                        <div class="small text-muted">Status moves automatically from the outcome, or pick: 
                            <select name="status" class="form-select form-select-sm d-inline-block w-auto"><option value="">auto</option>@foreach($catalog['statuses'] as $k => $v)@if($k !== 'converted')<option value="{{ $k }}">{{ $v }}</option>@endif @endforeach</select>
                        </div>
                        <button class="btn btn-primary btn-sm" id="fuBtn"><i class="bi bi-check2 me-1"></i> Save</button>
                    </div>
                </div>
            </form>
        </div>
        @endif

        <div class="card-sec">
            <h6><i class="bi bi-clock-history me-1"></i> Timeline <span class="text-muted fw-normal small">({{ $e->followups->count() }})</span></h6>
            <div class="tl">
                @forelse($e->followups as $f)
                    <div class="tl-item {{ $f->type }}">
                        <div class="dot"><i class="bi {{ ['call'=>'bi-telephone','whatsapp'=>'bi-whatsapp','visit'=>'bi-geo-alt','email'=>'bi-envelope','note'=>'bi-sticky'][$f->type] ?? 'bi-dot' }}"></i></div>
                        <div class="d-flex justify-content-between">
                            <div class="fw-semibold small">{{ $f->type_label }}@if($f->outcome_label) · {{ $f->outcome_label }}@endif
                                @if($f->status_after)<span class="status-pill st-{{ $f->status_after }} ms-1" style="font-size:10px;padding:2px 7px">{{ \App\Models\Enquiry::STATUSES[$f->status_after] ?? $f->status_after }}</span>@endif
                            </div>
                            <div class="when">{{ $f->created_at->setTimezone('Asia/Kolkata')->format('d M, h:i A') }}@if($f->creator) · {{ $f->creator->name }}@endif</div>
                        </div>
                        @if($f->remark)<div class="small mt-1">{{ $f->remark }}</div>@endif
                        @if($f->next_follow_up_at)<div class="small text-muted mt-1"><i class="bi bi-alarm"></i> Next: {{ $f->next_follow_up_at->setTimezone('Asia/Kolkata')->format('d M, h:i A') }}</div>@endif
                    </div>
                @empty
                    <div class="text-muted small">No follow-ups yet.</div>
                @endforelse
                <div class="tl-item note"><div class="dot"><i class="bi bi-plus"></i></div><div class="small text-muted">Enquiry created {{ $e->created_at->setTimezone('Asia/Kolkata')->format('d M Y, h:i A') }}@if($e->creator) by {{ $e->creator->name }}@endif</div></div>
            </div>
        </div>
    </div>

    {{-- RIGHT: details + edit --}}
    <div class="col-lg-5">
        <div class="card-sec">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="mb-0"><i class="bi bi-person-lines-fill me-1"></i> Details</h6>
                @if($canEdit)<button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal"><i class="bi bi-pencil"></i> Edit</button>@endif
            </div>
            <dl class="kv">
                <dt>Mobile</dt><dd>{{ $e->phone }}</dd>
                <dt>Email</dt><dd>{{ $e->email ?: '—' }}</dd>
                <dt>Gender / age</dt><dd>{{ $e->gender ? ucfirst($e->gender) : '—' }}{{ $e->age ? ' · ' . $e->age . ' yrs' : '' }}</dd>
                <dt>Address</dt><dd>{{ $e->address ?: '—' }}</dd>
                <dt>Interested plan</dt><dd>{{ $e->interestedPlan ? $e->interestedPlan->title . ' · ₹' . number_format($e->interestedPlan->amount) : 'Not decided' }}</dd>
                <dt>Goal</dt><dd>{{ $e->goal ?: '—' }}</dd>
                <dt>Budget</dt><dd>{{ $e->budget ? '₹' . number_format($e->budget) : '—' }}</dd>
                <dt>Expected join</dt><dd>{{ $e->expected_join_date ? $e->expected_join_date->format('d M Y') : '—' }}</dd>
                <dt>Preferred time</dt><dd>{{ $e->preferred_time ?: 'Any' }}</dd>
                @if($e->source === 'referral')<dt>Referred by</dt><dd>{{ $e->referred_by ?: '—' }}</dd>@endif
                @if($e->status === 'trial')<dt>Trial</dt><dd>{{ $e->trial_start?->format('d M') }} → {{ $e->trial_end?->format('d M') }}</dd>@endif
                <dt>Next follow-up</dt><dd class="{{ $e->is_overdue ? 'text-danger' : '' }}">{{ $e->next_follow_up_at ? $e->next_follow_up_at->setTimezone('Asia/Kolkata')->format('d M Y, h:i A') : '—' }}</dd>
                <dt>Last contacted</dt><dd>{{ $e->last_contacted_at ? $e->last_contacted_at->setTimezone('Asia/Kolkata')->diffForHumans() : 'Never' }}</dd>
                <dt>Assigned to</dt>
                <dd>
                    @if($canEdit)
                        <select class="form-select form-select-sm d-inline-block w-auto" onchange="assignTo(this.value)">
                            <option value="">Unassigned</option>
                            @foreach($staff as $u)<option value="{{ $u['id'] }}" {{ (int)$e->assigned_to === (int)$u['id'] ? 'selected' : '' }}>{{ $u['name'] }}</option>@endforeach
                        </select>
                    @else {{ $e->assignee->name ?? '—' }} @endif
                </dd>
            </dl>
            @if($e->notes)<div class="mt-3 small bg-light rounded p-2"><strong>Notes:</strong> {{ $e->notes }}</div>@endif
        </div>

        @if($canEdit && $e->isOpen())
        <div class="card-sec">
            <h6><i class="bi bi-lightning me-1"></i> Quick move</h6>
            <div class="d-flex flex-wrap gap-2">
                @foreach(['contacted','follow_up','trial','negotiation'] as $st)
                    @if($st !== $e->status)<button class="btn btn-sm btn-outline-secondary" onclick="quickStatus('{{ $st }}')">{{ \App\Models\Enquiry::STATUSES[$st] }}</button>@endif
                @endforeach
                <button class="btn btn-sm btn-outline-danger" onclick="markLost()">Mark lost</button>
            </div>
        </div>
        @endif

        @if($canPanel('enquiries.delete'))
        <div class="text-end"><button class="btn btn-sm btn-link text-danger" onclick="deleteEnquiry()"><i class="bi bi-trash"></i> Delete enquiry</button></div>
        @endif
    </div>
</div>

{{-- Edit modal --}}
@if($canEdit)
<div class="modal fade" id="editModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <form onsubmit="saveEdit(event)">
        <div class="modal-header"><h5 class="modal-title">Edit enquiry</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-3">
            <div class="col-md-4"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ $e->name }}" required></div>
            <div class="col-md-4"><label class="form-label">Mobile</label><input name="phone" class="form-control" value="{{ $e->phone }}" required></div>
            <div class="col-md-4"><label class="form-label">Email</label><input name="email" type="email" class="form-control" value="{{ $e->email }}"></div>
            <div class="col-md-3"><label class="form-label">Gender</label><select name="gender" class="form-select"><option value="">—</option>@foreach(['male','female','other'] as $g)<option value="{{ $g }}" {{ $e->gender === $g ? 'selected' : '' }}>{{ ucfirst($g) }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Age</label><input name="age" type="number" class="form-control" value="{{ $e->age }}"></div>
            <div class="col-md-7"><label class="form-label">Address</label><input name="address" class="form-control" value="{{ $e->address }}"></div>
            <div class="col-md-4"><label class="form-label">Source</label><select name="source" class="form-select">@foreach($catalog['sources'] as $k => $v)<option value="{{ $k }}" {{ $e->source === $k ? 'selected' : '' }}>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Referred by</label><input name="referred_by" class="form-control" value="{{ $e->referred_by }}"></div>
            <div class="col-md-4"><label class="form-label">Interested plan</label><select name="interested_plan_id" class="form-select"><option value="">Not decided</option>@foreach($plans as $p)<option value="{{ $p->id }}" {{ (int)$e->interested_plan_id === (int)$p->id ? 'selected' : '' }}>{{ $p->title }} — ₹{{ number_format($p->amount) }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Goal</label><input name="goal" class="form-control" value="{{ $e->goal }}"></div>
            <div class="col-md-3"><label class="form-label">Budget</label><input name="budget" type="number" class="form-control" value="{{ $e->budget }}"></div>
            <div class="col-md-3"><label class="form-label">Expected join</label><input name="expected_join_date" type="date" class="form-control" value="{{ $e->expected_join_date?->toDateString() }}"></div>
            <div class="col-md-2"><label class="form-label">Priority</label><select name="priority" class="form-select">@foreach($catalog['priorities'] as $k => $v)<option value="{{ $k }}" {{ $e->priority === $k ? 'selected' : '' }}>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Preferred time</label><input name="preferred_time" class="form-control" value="{{ $e->preferred_time }}"></div>
            <div class="col-md-4"><label class="form-label">Next follow-up</label><input name="next_follow_up_at" type="datetime-local" class="form-control" value="{{ $e->next_follow_up_at?->setTimezone('Asia/Kolkata')->format('Y-m-d\TH:i') }}"></div>
            <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="3" class="form-control">{{ $e->notes }}</textarea></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
    </form>
</div></div></div>
@endif

{{-- Convert modal: minimal — plan, dates, payment. Reuses members.store --}}
@if($canConvert)
<div class="modal fade" id="convertModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <form onsubmit="convertNow(event)">
        <div class="modal-header bg-success text-white"><h5 class="modal-title"><i class="bi bi-person-check me-2"></i> Convert to member</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="small text-muted mb-3">Name, phone, email, gender, address and goal are copied from the enquiry. Just confirm the plan and payment.</div>
            <div class="row g-3">
                <div class="col-12"><label class="form-label">Membership plan <span class="text-danger">*</span></label>
                    <select name="membership_plan" class="form-select" required onchange="cvPlan()" id="cvPlan">
                        <option value="">Select plan</option>
                        @foreach($plans as $p)<option value="{{ $p->id }}" data-amount="{{ $p->amount }}" {{ (int)$prefill['membership_plan'] === (int)$p->id ? 'selected' : '' }}>{{ $p->title }} — ₹{{ number_format($p->amount) }}{{ $p->package ? ' · ' . $p->package : '' }}</option>@endforeach
                    </select></div>
                <div class="col-6"><label class="form-label">Start date</label><input name="membership_start_date" type="date" class="form-control" value="{{ $prefill['membership_start_date'] }}"></div>
                <div class="col-6"><label class="form-label">Registration fee</label><input name="registration_fee" type="number" min="0" class="form-control" value="0" oninput="cvPlan()"></div>
                <div class="col-6"><label class="form-label">Discount</label><input name="discount_amount" type="number" min="0" class="form-control" value="0" oninput="cvPlan()"></div>
                <div class="col-6"><label class="form-label">Paid now</label><input name="paid_amount" type="number" min="0" class="form-control" id="cvPaid"></div>
                <div class="col-6"><label class="form-label">Payment method</label>
                    <select name="payment_method" class="form-select"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option><option value="bank">Bank transfer</option><option value="online">Online</option></select></div>
                <div class="col-6 d-flex align-items-end"><div class="small text-muted">Total: <strong id="cvTotal">₹0</strong></div></div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success" id="cvBtn"><i class="bi bi-check2-circle me-1"></i> Create member</button></div>
    </form>
</div></div></div>
@endif

<script>
const ENQ_ID = {{ $e->id }};
const CSRF = document.querySelector('meta[name=csrf-token]').content;
const HDR = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF };

async function post(url, body, method = 'POST') {
    const isForm = body instanceof FormData;
    if (isForm && method !== 'POST') { body.append('_method', method); method = 'POST'; }
    const r = await fetch(url, { method, headers: isForm ? HDR : { ...HDR, 'Content-Type': 'application/json' }, body: isForm ? body : JSON.stringify(body) });
    const d = await r.json().catch(() => ({}));
    if (!r.ok || d.success === false) throw new Error(d.error || (d.errors ? Object.values(d.errors).flat()[0] : 'Failed'));
    return d;
}
function fuIn(days) { const d = new Date(); d.setDate(d.getDate() + days); d.setHours(10, 0, 0, 0); document.getElementById('fuNext').value = d.toISOString().slice(0, 16); }
function fuOutcome(v) {
    document.getElementById('trialWrap').style.display = v === 'trial_booked' ? '' : 'none';
    document.getElementById('lostWrap').style.display = v === 'not_interested' ? '' : 'none';
    if (v === 'call_back' && !document.getElementById('fuNext').value) fuIn(1);
    if (v === 'not_reachable' && !document.getElementById('fuNext').value) fuIn(1);
}
async function saveFollowup(ev) {
    ev.preventDefault(); const b = document.getElementById('fuBtn'); b.disabled = true;
    try { await post('{{ route('panel.enquiries.followup', $e->id) }}', new FormData(ev.target)); showToast('Follow-up saved', 'success'); location.reload(); }
    catch (e) { showToast(e.message, 'error'); b.disabled = false; }
}
async function quickStatus(status, extra = {}) {
    try { await post('{{ route('panel.enquiries.status', $e->id) }}', { status, ...extra }); location.reload(); } catch (e) { showToast(e.message, 'error'); }
}
function markLost() {
    const reasons = @json($catalog['lost_reasons']);
    const key = prompt('Lost reason:\n' + Object.entries(reasons).map(([k, v]) => k + ' = ' + v).join('\n'), 'not_interested');
    if (key && reasons[key]) quickStatus('lost', { lost_reason: key }); else if (key) showToast('Unknown reason key', 'error');
}
async function assignTo(v) { try { await post('{{ route('panel.enquiries.assign', $e->id) }}', { assigned_to: v || null }); showToast('Assigned', 'success'); } catch (e) { showToast(e.message, 'error'); } }
async function saveEdit(ev) { ev.preventDefault(); try { await post('{{ route('panel.enquiries.update', $e->id) }}', new FormData(ev.target), 'PUT'); location.reload(); } catch (e) { showToast(e.message, 'error'); } }
async function deleteEnquiry() { if (!confirm('Delete this enquiry?')) return; try { const d = await post('{{ route('panel.enquiries.destroy', $e->id) }}', {}, 'DELETE'); location.href = d.redirect || '{{ route('panel.enquiries.index') }}'; } catch (e) { showToast(e.message, 'error'); } }

// ---- convert
const PREFILL = @json($prefill);
function cvPlan() {
    const sel = document.getElementById('cvPlan'); if (!sel) return;
    const amt = parseFloat(sel.selectedOptions[0]?.dataset.amount || 0);
    const reg = parseFloat(document.querySelector('[name=registration_fee]').value || 0);
    const disc = parseFloat(document.querySelector('[name=discount_amount]').value || 0);
    const total = Math.max(0, amt + reg - disc);
    document.getElementById('cvTotal').textContent = '₹' + total.toLocaleString('en-IN');
    const paid = document.getElementById('cvPaid'); if (paid && !paid.dataset.touched) paid.value = total;
}
document.getElementById('cvPaid')?.addEventListener('input', function () { this.dataset.touched = 1; });
document.getElementById('convertModal')?.addEventListener('shown.bs.modal', cvPlan);
async function convertNow(ev) {
    ev.preventDefault(); const b = document.getElementById('cvBtn'); b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Creating…';
    const fd = new FormData(ev.target); const body = { ...PREFILL };
    fd.forEach((v, k) => { if (v !== '') body[k] = v; });
    body.enquiry_id = ENQ_ID;
    try {
        const d = await post('{{ route('panel.members.store') }}', body);
        showToast('Member created 🎉', 'success');
        location.href = d.member?.id ? '{{ url('/panel/members') }}/' + d.member.id : location.href;
    } catch (e) { showToast(e.message, 'error'); b.disabled = false; b.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Create member'; }
}
</script>
@endsection
