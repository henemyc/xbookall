{{-- Add Enquiry modal. Expects $catalog, $plans, $staff (falls back safely if missing). --}}
@php
    $catalog = $catalog ?? \App\Models\Enquiry::catalog();
    $plans   = $plans   ?? collect();
    $staff   = $staff   ?? [];
@endphp
<div class="modal fade" id="addEnquiryModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form id="addEnquiryForm" onsubmit="submitEnquiry(event)">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-person-plus me-2"></i> New Enquiry</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h6 class="text-muted small fw-bold text-uppercase mb-2">Contact</h6>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4"><label class="form-label">Name <span class="text-danger">*</span></label><input name="name" class="form-control" required maxlength="150"></div>
                        <div class="col-md-4"><label class="form-label">Mobile <span class="text-danger">*</span></label><input name="phone" class="form-control" required inputmode="numeric" maxlength="13" placeholder="10 digits"></div>
                        <div class="col-md-4"><label class="form-label">Email</label><input name="email" type="email" class="form-control"></div>
                        <div class="col-md-3"><label class="form-label">Gender</label>
                            <select name="gender" class="form-select"><option value="">—</option><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select></div>
                        <div class="col-md-2"><label class="form-label">Age</label><input name="age" type="number" min="5" max="100" class="form-control"></div>
                        <div class="col-md-7"><label class="form-label">Address / area</label><input name="address" class="form-control"></div>
                    </div>

                    <h6 class="text-muted small fw-bold text-uppercase mb-2">Interest</h6>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4"><label class="form-label">Source</label>
                            <select name="source" class="form-select">@foreach($catalog['sources'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                        <div class="col-md-4" id="refWrap" style="display:none"><label class="form-label">Referred by</label><input name="referred_by" class="form-control" placeholder="Member name / phone"></div>
                        <div class="col-md-4"><label class="form-label">Interested plan</label>
                            <select name="interested_plan_id" class="form-select"><option value="">Not decided</option>@foreach($plans as $p)<option value="{{ $p->id }}">{{ $p->title }} — ₹{{ number_format($p->amount) }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label">Goal</label><input name="goal" class="form-control" placeholder="Weight loss, muscle gain…"></div>
                        <div class="col-md-3"><label class="form-label">Budget (₹/month)</label><input name="budget" type="number" min="0" class="form-control"></div>
                        <div class="col-md-3"><label class="form-label">Expected join date</label><input name="expected_join_date" type="date" class="form-control"></div>
                        <div class="col-md-3"><label class="form-label">Preferred time</label>
                            <select name="preferred_time" class="form-select"><option value="">Any</option><option>Morning</option><option>Afternoon</option><option>Evening</option><option>Night</option></select></div>
                    </div>

                    <h6 class="text-muted small fw-bold text-uppercase mb-2">Follow-up</h6>
                    <div class="row g-3">
                        <div class="col-md-3"><label class="form-label">Priority</label>
                            <select name="priority" class="form-select"><option value="warm">Warm</option><option value="hot">Hot</option><option value="cold">Cold</option></select></div>
                        <div class="col-md-4"><label class="form-label">Next follow-up</label><input name="next_follow_up_at" type="datetime-local" class="form-control" value="{{ now('Asia/Kolkata')->addDay()->format('Y-m-d\T10:00') }}"></div>
                        <div class="col-md-5"><label class="form-label">Assign to</label>
                            <select name="assigned_to" class="form-select"><option value="">Unassigned</option>@foreach($staff as $u)<option value="{{ $u['id'] }}">{{ $u['name'] }} ({{ ucfirst($u['type']) }})</option>@endforeach</select></div>
                        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control" placeholder="What did they ask? Any objections?"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="addEnquiryBtn"><i class="bi bi-check2 me-1"></i> Save Enquiry</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
document.querySelector('#addEnquiryForm [name=source]')?.addEventListener('change', function () {
    document.getElementById('refWrap').style.display = this.value === 'referral' ? '' : 'none';
});
async function submitEnquiry(ev) {
    ev.preventDefault();
    const form = ev.target, btn = document.getElementById('addEnquiryBtn'), old = btn.innerHTML;
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
    try {
        const r = await fetch('{{ route('panel.enquiries.store') }}', {
            method: 'POST', body: new FormData(form),
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || d.success === false) throw new Error(d.error || (d.errors ? Object.values(d.errors).flat()[0] : 'Failed'));
        showToast(d.message || 'Enquiry added', 'success');
        bootstrap.Modal.getInstance(document.getElementById('addEnquiryModal'))?.hide();
        form.reset();
        if (window.reloadEnquiries) reloadEnquiries(); else if (d.redirect) location.href = d.redirect; else location.reload();
    } catch (e) { showToast(e.message, 'error'); }
    finally { btn.disabled = false; btn.innerHTML = old; }
}
</script>
