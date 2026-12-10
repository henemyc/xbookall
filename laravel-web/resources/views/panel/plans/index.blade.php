@extends('panel.layouts.app')

@section('title', 'Membership Plans')

@section('content')
<style>
    .plan-box{position:relative;overflow:hidden}
    .offer-ribbon{position:absolute;top:14px;right:-34px;transform:rotate(45deg);background:linear-gradient(135deg,#ff8a3d,#ff6b2c);color:#fff;font-size:10.5px;font-weight:800;letter-spacing:.3px;padding:4px 40px;box-shadow:0 2px 8px rgba(255,107,44,.35)}
    .offer-ribbon.off{background:linear-gradient(135deg,#94a3b8,#64748b)}
    .offer-line{display:flex;align-items:center;gap:8px;background:rgba(255,107,44,.08);border:1px dashed rgba(255,107,44,.45);border-radius:10px;padding:7px 10px;font-size:12.5px;font-weight:600;color:#c2410c;margin-bottom:10px}
    .offer-line.off{background:#f1f5f9;border-color:#cbd5e1;color:#64748b}
    .offer-box{background:linear-gradient(135deg,rgba(255,107,44,.06),rgba(255,107,44,.02));border:1px solid rgba(255,107,44,.25);border-radius:14px;padding:14px}
    .offer-box .form-text{font-size:11.5px}
    .quick-bonus .btn{font-size:12px;padding:3px 10px;border-radius:20px}
</style>

<div class="table-card">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h5 class="mb-1"><i class="bi bi-award me-2" style="color: var(--primary);"></i> Membership Plans</h5>
            <small class="text-muted" id="plansCount">{{ $plans->count() }} plans</small>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPlanModal">
            <i class="bi bi-plus-circle me-2"></i> Add Plan
        </button>
    </div>

    <div class="row g-3" id="plansGrid">
        @forelse($plans as $plan)
            @php
                $pj = [
                    'id' => $plan->id, 'title' => $plan->title, 'amount' => $plan->amount, 'package' => $plan->package, 'notes' => $plan->notes,
                    'member_count' => $plan->member_count ?? 0,
                    'offer_bonus_days' => (int) $plan->offer_bonus_days, 'offer_label' => $plan->offer_label,
                    'offer_from' => $plan->offer_from?->toDateString(), 'offer_to' => $plan->offer_to?->toDateString(),
                    'offer' => $plan->offer,
                ];
            @endphp
            <div class="col-md-4 plan-card" data-id="{{ $plan->id }}" data-plan="{{ json_encode($pj) }}"></div>
        @empty
            <div class="col-12 text-center py-5" id="noPlansMessage">
                <i class="bi bi-award fs-1 d-block mb-3" style="opacity: 0.2;"></i>
                <p class="text-muted">No plans created yet</p>
            </div>
        @endforelse
    </div>
</div>

{{-- Shared offer fieldset (used by both modals via JS clone) --}}
<template id="offerFieldsTpl">
    <div class="col-12">
        <div class="offer-box">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold"><i class="bi bi-gift-fill me-1" style="color:#ff6b2c"></i> Offer <span class="text-muted fw-normal small">(optional)</span></div>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input offer-toggle" type="checkbox" role="switch">
                </div>
            </div>
            <div class="offer-fields" style="display:none">
                <div class="row g-2">
                    <div class="col-md-5">
                        <label class="form-label mb-1">Bonus days <span class="text-danger">*</span></label>
                        <input type="number" class="form-control offer-days" min="1" max="365" placeholder="e.g. 15">
                        <div class="quick-bonus mt-1 d-flex flex-wrap gap-1">
                            <button type="button" class="btn btn-outline-secondary" data-days="7">+7</button>
                            <button type="button" class="btn btn-outline-secondary" data-days="15">+15</button>
                            <button type="button" class="btn btn-outline-secondary" data-days="30">+1 mo</button>
                            <button type="button" class="btn btn-outline-secondary" data-days="60">+2 mo</button>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label mb-1">Offer name</label>
                        <input type="text" class="form-control offer-label" maxlength="60" placeholder="e.g. Diwali Offer">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label mb-1">Valid from</label>
                        <input type="date" class="form-control offer-from">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label mb-1">Valid till</label>
                        <input type="date" class="form-control offer-to">
                    </div>
                    <div class="col-12 form-text">
                        Members who join or renew on this plan while the offer is on get the bonus days added to their expiry automatically.
                        Leave dates empty to keep it always on. <span class="offer-preview fw-semibold"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<!-- Add Plan Modal -->
<div class="modal fade" id="addPlanModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 20px;">
            <div style="background: linear-gradient(135deg, #0f172a, #1e293b); padding: 20px; border-radius: 20px 20px 0 0;">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="mb-0" style="color: white;">Add New Plan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body">
                <div class="row g-3" id="addPlanFields">
                    <div class="col-12">
                        <label class="form-label">Plan Name <span class="text-danger">*</span></label>
                        <input type="text" id="planTitle" class="form-control" placeholder="e.g., Monthly Premium" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Amount (₹) <span class="text-danger">*</span></label>
                        <input type="number" id="planAmount" class="form-control" min="0" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Package <span class="text-danger">*</span></label>
                        <select id="planPackage" class="form-select" required>
                            <option value="monthly">Monthly</option>
                            <option value="quarterly">Quarterly</option>
                            <option value="half-yearly">Half Yearly</option>
                            <option value="yearly">Yearly</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea id="planNotes" class="form-control" rows="2" placeholder="Optional notes..."></textarea>
                    </div>
                    {{-- offer fieldset injected here --}}
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="addPlanBtn" onclick="submitPlan()">
                    <i class="bi bi-check-circle me-2"></i> Create Plan
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Plan Modal -->
<div class="modal fade" id="editPlanModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 20px;">
            <div style="background: linear-gradient(135deg, #0f172a, #1e293b); padding: 20px; border-radius: 20px 20px 0 0;">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="mb-0" style="color: white;">Edit Plan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body">
                <input type="hidden" id="editPlanId">
                <div class="row g-3" id="editPlanFields">
                    <div class="col-12">
                        <label class="form-label">Plan Name <span class="text-danger">*</span></label>
                        <input type="text" id="editPlanTitle" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Amount (₹) <span class="text-danger">*</span></label>
                        <input type="number" id="editPlanAmount" class="form-control" min="0" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Package <span class="text-danger">*</span></label>
                        <select id="editPlanPackage" class="form-select" required>
                            <option value="monthly">Monthly</option>
                            <option value="quarterly">Quarterly</option>
                            <option value="half-yearly">Half Yearly</option>
                            <option value="yearly">Yearly</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea id="editPlanNotes" class="form-control" rows="2"></textarea>
                    </div>
                    {{-- offer fieldset injected here --}}
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="updatePlanBtn" onclick="updatePlan()">
                    <i class="bi bi-save me-2"></i> Save Changes
                </button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fmtDate = (d) => d ? new Date(d + 'T00:00:00').toLocaleDateString('en-IN', {day:'numeric', month:'short'}) : '';

    // ── Offer fieldset ──────────────────────────────────────────────────────
    function mountOfferFields(containerId) {
        const host = document.getElementById(containerId);
        const node = document.getElementById('offerFieldsTpl').content.cloneNode(true);
        host.appendChild(node);
        const box = host.querySelector('.offer-box');
        const toggle = box.querySelector('.offer-toggle');
        const fields = box.querySelector('.offer-fields');
        toggle.addEventListener('change', () => { fields.style.display = toggle.checked ? '' : 'none'; if (toggle.checked && !box.querySelector('.offer-days').value) box.querySelector('.offer-days').focus(); });
        box.querySelectorAll('.quick-bonus .btn').forEach(b => b.addEventListener('click', () => { box.querySelector('.offer-days').value = b.dataset.days; previewOffer(box); }));
        box.querySelectorAll('input').forEach(i => i.addEventListener('input', () => previewOffer(box)));
        return box;
    }
    function previewOffer(box) {
        const d = parseInt(box.querySelector('.offer-days').value || '0', 10);
        const el = box.querySelector('.offer-preview');
        if (!d) { el.textContent = ''; return; }
        const from = box.querySelector('.offer-from').value, to = box.querySelector('.offer-to').value;
        const txt = d % 30 === 0 ? `+${d/30} month${d>30?'s':''} free` : `+${d} days free`;
        el.textContent = `Preview: ${txt}` + (from || to ? ` (${from ? 'from ' + fmtDate(from) : ''}${from && to ? ' ' : ''}${to ? 'till ' + fmtDate(to) : ''})` : ' (always on)');
    }
    function readOffer(box) {
        const on = box.querySelector('.offer-toggle').checked;
        const days = on ? parseInt(box.querySelector('.offer-days').value || '0', 10) : 0;
        return {
            offer_bonus_days: days,
            offer_label: on ? box.querySelector('.offer-label').value.trim() : '',
            offer_from: on ? box.querySelector('.offer-from').value : '',
            offer_to: on ? box.querySelector('.offer-to').value : '',
        };
    }
    function fillOffer(box, plan) {
        const days = parseInt(plan.offer_bonus_days || 0, 10);
        box.querySelector('.offer-toggle').checked = days > 0;
        box.querySelector('.offer-fields').style.display = days > 0 ? '' : 'none';
        box.querySelector('.offer-days').value = days > 0 ? days : '';
        box.querySelector('.offer-label').value = plan.offer_label || '';
        box.querySelector('.offer-from').value = plan.offer_from || '';
        box.querySelector('.offer-to').value = plan.offer_to || '';
        previewOffer(box);
    }
    function appendOffer(fd, box) {
        const o = readOffer(box);
        if (box.querySelector('.offer-toggle').checked && !o.offer_bonus_days) { window.showToast('Enter bonus days for the offer, or turn the offer off', 'error'); return false; }
        if (o.offer_from && o.offer_to && o.offer_to < o.offer_from) { window.showToast('Offer "valid till" must be after "valid from"', 'error'); return false; }
        Object.entries(o).forEach(([k, v]) => fd.append(k, v));
        return true;
    }
    const addOfferBox = mountOfferFields('addPlanFields');
    const editOfferBox = mountOfferFields('editPlanFields');

    // ── Cards ───────────────────────────────────────────────────────────────
    function offerState(plan) {
        const o = plan.offer; if (!o || !o.bonus_days) return null;
        const today = new Date().toISOString().slice(0, 10);
        let status = 'live';
        if (o.from && today < o.from) status = 'scheduled';
        if (o.to && today > o.to) status = 'ended';
        return { ...o, status };
    }
    function renderPlanCard(col, plan) {
        col.dataset.id = plan.id;
        col.dataset.plan = JSON.stringify(plan);
        col.dataset.title = (plan.title || '').toLowerCase();
        col.dataset.amount = plan.amount || 0;
        col.dataset.package = (plan.package || '').toLowerCase();
        const o = offerState(plan);
        const count = parseInt(plan.member_count || 0, 10);
        const pkgLabel = plan.package ? plan.package.charAt(0).toUpperCase() + plan.package.slice(1) : '';
        const window_ = o && (o.from || o.to) ? ` · ${o.from ? fmtDate(o.from) : ''}${o.from && o.to ? '–' : ''}${o.to ? fmtDate(o.to) : ''}` : '';
        col.innerHTML = `
            <div class="p-4 rounded plan-box" style="background: var(--bg); border: 1px solid var(--border);">
                ${o ? `<div class="offer-ribbon ${o.status === 'live' ? '' : 'off'}">${o.status === 'live' ? 'OFFER' : o.status.toUpperCase()}</div>` : ''}
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <h5 class="mb-1" style="font-family: 'Space Grotesk', sans-serif;">${esc(plan.title)}</h5>
                        <span class="badge bg-primary">${esc(pkgLabel)}</span>
                    </div>
                    <div class="text-end">
                        <div style="font-family: 'Space Grotesk', sans-serif; font-size: 24px; font-weight: 700; color: var(--primary);">₹${Number(plan.amount).toLocaleString('en-IN')}</div>
                        <small class="text-muted">/ ${esc(plan.package)}</small>
                    </div>
                </div>
                ${o ? `<div class="offer-line ${o.status === 'live' ? '' : 'off'}"><i class="bi bi-gift-fill"></i><span>${esc(o.text)}${esc(window_)}</span></div>` : ''}
                <div class="d-flex justify-content-between py-2 border-top">
                    <span class="text-muted">Members</span>
                    <span class="fw-bold plan-member-count">${count}</span>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-sm btn-outline-primary flex-grow-1 edit-plan-btn" data-id="${plan.id}"><i class="bi bi-pencil me-1"></i> Edit</button>
                    ${count > 0
                        ? `<button class="btn btn-sm btn-outline-secondary flex-grow-1" disabled title="Cannot delete - members using this plan"><i class="bi bi-lock me-1"></i> In Use</button>`
                        : `<button class="btn btn-sm btn-outline-danger flex-grow-1 delete-plan-btn" data-id="${plan.id}" data-title="${esc(plan.title)}"><i class="bi bi-trash3 me-1"></i> Delete</button>`}
                </div>
            </div>`;
    }
    function addPlanCard(plan) {
        const grid = document.getElementById('plansGrid');
        document.getElementById('noPlansMessage')?.remove();
        const col = document.createElement('div');
        col.className = 'col-md-4 plan-card';
        renderPlanCard(col, plan);
        grid.appendChild(col);
        updatePlansCount();
    }
    function updatePlanCard(id, plan) {
        const col = document.querySelector(`.plan-card[data-id="${id}"]`);
        if (!col) return;
        const prev = JSON.parse(col.dataset.plan || '{}');
        renderPlanCard(col, { ...prev, ...plan, member_count: plan.member_count ?? prev.member_count ?? 0 });
    }
    function updatePlansCount() {
        const el = document.getElementById('plansCount');
        if (el) el.textContent = `${document.querySelectorAll('.plan-card').length} plans`;
    }

    // Prevent duplicate plans (name + price + duration)
    function isDuplicatePlan(title, amount, pkg, excludeId = null) {
        for (const card of document.querySelectorAll('.plan-card')) {
            if (excludeId && card.dataset.id == excludeId) continue;
            if ((card.dataset.title || '') === title.toLowerCase() && parseFloat(card.dataset.amount || '0') === parseFloat(amount) && (card.dataset.package || '') === pkg.toLowerCase()) return true;
        }
        return false;
    }

    // ── Create ──────────────────────────────────────────────────────────────
    async function submitPlan() {
        const btn = document.getElementById('addPlanBtn'); const orig = btn.innerHTML;
        const title = document.getElementById('planTitle').value.trim();
        const amount = document.getElementById('planAmount').value;
        const pkg = document.getElementById('planPackage').value;
        const notes = document.getElementById('planNotes').value.trim();
        if (!title || !amount || !pkg) return window.showToast('Please fill required fields', 'error');
        if (isDuplicatePlan(title, amount, pkg)) return window.showToast('A plan with same name, price and duration already exists!', 'error');

        const fd = new FormData();
        fd.append('title', title); fd.append('amount', amount); fd.append('package', pkg); if (notes) fd.append('notes', notes);
        if (!appendOffer(fd, addOfferBox)) return;

        btn.disabled = true; btn.innerHTML = '⏳ Creating...';
        try {
            const res = await fetch('/panel/plans', { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: fd });
            const data = await res.json();
            if (res.ok && data.success) {
                window.showToast(data.message || 'Plan created successfully!', 'success');
                bootstrap.Modal.getInstance(document.getElementById('addPlanModal')).hide();
                document.getElementById('addPlanModal').querySelectorAll('input:not([type=checkbox]), textarea').forEach(el => el.value = '');
                document.getElementById('planPackage').value = 'monthly';
                fillOffer(addOfferBox, {});
                addPlanCard(data.plan);
            } else {
                window.showToast(data.error || 'Failed to create plan', 'error');
            }
        } catch (e) { window.showToast('Network error', 'error'); }
        finally { btn.disabled = false; btn.innerHTML = orig; }
    }

    // ── Edit ────────────────────────────────────────────────────────────────
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.edit-plan-btn'); if (!btn) return;
        const plan = JSON.parse(btn.closest('.plan-card').dataset.plan || '{}');
        document.getElementById('editPlanId').value = plan.id;
        document.getElementById('editPlanTitle').value = plan.title || '';
        document.getElementById('editPlanAmount').value = plan.amount || '';
        document.getElementById('editPlanPackage').value = plan.package || 'monthly';
        document.getElementById('editPlanNotes').value = plan.notes || '';
        fillOffer(editOfferBox, plan);
        new bootstrap.Modal(document.getElementById('editPlanModal')).show();
    });

    async function updatePlan() {
        const btn = document.getElementById('updatePlanBtn'); const orig = btn.innerHTML;
        const id = document.getElementById('editPlanId').value;
        const title = document.getElementById('editPlanTitle').value.trim();
        const amount = document.getElementById('editPlanAmount').value;
        const pkg = document.getElementById('editPlanPackage').value;
        const notes = document.getElementById('editPlanNotes').value.trim();
        if (isDuplicatePlan(title, amount, pkg, id)) return window.showToast('Another plan with same name, price and duration exists!', 'error');

        const fd = new FormData();
        fd.append('_method', 'PUT'); fd.append('title', title); fd.append('amount', amount); fd.append('package', pkg); fd.append('notes', notes);
        if (!appendOffer(fd, editOfferBox)) return;

        btn.disabled = true; btn.innerHTML = '⏳ Saving...';
        try {
            const res = await fetch(`/panel/plans/${id}`, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: fd });
            const data = await res.json();
            if (res.ok && data.success) {
                window.showToast('Plan updated successfully!', 'success');
                bootstrap.Modal.getInstance(document.getElementById('editPlanModal')).hide();
                updatePlanCard(id, data.plan || { title, amount, package: pkg, notes });
            } else {
                window.showToast(data.error || 'Failed to update', 'error');
            }
        } catch (e) { window.showToast('Network error', 'error'); }
        finally { btn.disabled = false; btn.innerHTML = orig; }
    }

    // ── Delete ──────────────────────────────────────────────────────────────
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.delete-plan-btn'); if (!btn) return;
        document.getElementById('deleteConfirmMessage').textContent = `Delete "${btn.dataset.title}"?`;
        const modal = new bootstrap.Modal(document.getElementById('deleteConfirmModal'));
        const confirmBtn = document.getElementById('deleteConfirmBtn');
        const fresh = confirmBtn.cloneNode(true); confirmBtn.parentNode.replaceChild(fresh, confirmBtn);
        fresh.onclick = () => { modal.hide(); deletePlan(btn.dataset.id, btn); };
        modal.show();
    });
    async function deletePlan(id, btnElement) {
        const orig = btnElement.innerHTML; btnElement.disabled = true; btnElement.innerHTML = '⏳';
        try {
            const res = await fetch(`/panel/plans/${id}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
            const data = await res.json();
            if (data.success) { btnElement.closest('.plan-card')?.remove(); window.showToast('Plan deleted successfully', 'success'); updatePlansCount(); }
            else { window.showToast(data.error || 'Cannot delete plan', 'error'); btnElement.innerHTML = orig; btnElement.disabled = false; }
        } catch (e) { window.showToast('Error deleting plan', 'error'); btnElement.innerHTML = orig; btnElement.disabled = false; }
    }

    // ── Init: render server-provided cards ──────────────────────────────────
    document.querySelectorAll('.plan-card[data-plan]').forEach(col => renderPlanCard(col, JSON.parse(col.dataset.plan)));
</script>
@endpush
