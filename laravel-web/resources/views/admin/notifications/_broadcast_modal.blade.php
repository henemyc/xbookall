{{-- Super Admin → Notifications → Broadcast composer (two-pane: recipients | message) --}}
@php
    $tplList = [
        ['key' => 'feature',  'label' => '✨ New feature',        'type' => 'info',    'title' => '✨ New in GymXBook', 'message' => "We just launched {feature}! Open the app to try it.\n\nUpdate to the latest version from the Play Store / App Store."],
        ['key' => 'renew',    'label' => '⏰ Subscription renewal','type' => 'warning', 'title' => '⏰ Your plan expires soon', 'message' => "Hi {gym}, your GymXBook subscription ends on {date}. Renew now from Settings → Subscription to avoid interruption."],
        ['key' => 'offer',    'label' => '🎉 Offer',              'type' => 'success', 'title' => '🎉 Limited-time offer', 'message' => "Upgrade to a yearly plan this week and get {offer}. Open Settings → Subscription to claim."],
        ['key' => 'maint',    'label' => '🛠️ Maintenance',        'type' => 'warning', 'title' => '🛠️ Scheduled maintenance', 'message' => "GymXBook will be under maintenance on {date} from {time} for about {duration}. Attendance QR will keep working."],
        ['key' => 'tip',      'label' => '💡 Tip',                'type' => 'info',    'title' => '💡 Did you know?', 'message' => "You can send WhatsApp payment reminders to all expiring members in one tap from Reports → Expiring in 7 days."],
        ['key' => 'urgent',   'label' => '🚨 Urgent',             'type' => 'error',   'title' => '🚨 Action required', 'message' => "{message}"],
    ];
    $emojis = ['🔥','🎉','✨','⏰','💪','🏋️','📣','✅','⚠️','🚨','💡','🎁','💰','📅','🙏','❤️'];
@endphp

<style>
#broadcastModal .modal-dialog { max-width: 1100px; }
#broadcastModal .bc-pane { max-height: 70vh; overflow: auto; }
#broadcastModal .bc-chip { border: 1px solid #e5e7eb; background: #fff; border-radius: 999px; padding: 3px 11px; font-size: 12px; cursor: pointer; user-select: none; white-space: nowrap; }
#broadcastModal .bc-chip.active { background: #8b5cf6; border-color: #8b5cf6; color: #fff; }
#broadcastModal .bc-row { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 10px; cursor: pointer; }
#broadcastModal .bc-row:hover { background: #f5f3ff; }
#broadcastModal .bc-row.checked { background: #f3e8ff; }
#broadcastModal .bc-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
#broadcastModal .bc-badge { font-size: 10.5px; padding: 2px 7px; border-radius: 6px; background: #f3f4f6; color: #374151; }
#broadcastModal .bc-emoji { font-size: 18px; line-height: 1; cursor: pointer; padding: 2px 4px; border-radius: 6px; }
#broadcastModal .bc-emoji:hover { background: #f3f4f6; }
#broadcastModal .bc-phone { background: #111827; border-radius: 26px; padding: 14px; color: #fff; }
#broadcastModal .bc-notif { background: rgba(255,255,255,.96); color: #111827; border-radius: 16px; padding: 12px 14px; }
#broadcastModal .bc-notif .t { font-weight: 700; font-size: 13.5px; }
#broadcastModal .bc-notif .m { font-size: 12.5px; color: #374151; white-space: pre-wrap; max-height: 90px; overflow: hidden; }
#broadcastModal .bc-count { font-variant-numeric: tabular-nums; }
</style>

<div class="modal fade" id="broadcastModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:18px;">
            <form action="{{ route('admin.notifications.broadcast') }}" method="POST" id="broadcastForm">
                @csrf
                <div id="bcHiddenIds"></div>
                <div class="modal-header border-0 pb-2">
                    <div>
                        <h5 class="modal-title fw-bold mb-0"><i class="bi bi-megaphone me-2" style="color:#8b5cf6"></i>Broadcast Notification</h5>
                        <div class="small text-muted">Push + in-app message to gym owners. Emojis supported.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body pt-0">
                    <div class="row g-4">
                        {{-- ================= LEFT: Recipients ================= --}}
                        <div class="col-lg-6 border-end">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="fw-semibold">Recipients <span class="badge rounded-pill bc-count" style="background:#8b5cf6" id="bcSelectedBadge">All</span></div>
                                <div class="small">
                                    <a href="#" class="me-2" id="bcSelectShown">Select shown</a>
                                    <a href="#" class="text-muted" id="bcClear">Clear</a>
                                </div>
                            </div>
                            <div class="input-group input-group-sm mb-2">
                                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" id="bcSearch" placeholder="Search gym, owner, city, phone, email…">
                            </div>
                            <div class="d-flex flex-wrap gap-1 mb-1" id="bcStatusChips">
                                <span class="bc-chip active" data-filter="status" data-value="">All</span>
                                <span class="bc-chip" data-filter="status" data-value="active">● Active</span>
                                <span class="bc-chip" data-filter="status" data-value="expiring">● Expiring ≤7d</span>
                                <span class="bc-chip" data-filter="status" data-value="expired">● Expired</span>
                                <span class="bc-chip" data-filter="platform" data-value="android"><i class="bi bi-android2"></i> Android</span>
                                <span class="bc-chip" data-filter="platform" data-value="ios"><i class="bi bi-apple"></i> iOS</span>
                                <span class="bc-chip" data-filter="platform" data-value="none">No app</span>
                            </div>
                            @if(!empty($tiers) || !empty($cities))
                            <div class="d-flex gap-2 mb-2">
                                @if(!empty($tiers))
                                <select class="form-select form-select-sm" id="bcTier" style="max-width:160px;">
                                    <option value="">All plans</option>
                                    @foreach($tiers as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
                                    <option value="__none">No plan</option>
                                </select>
                                @endif
                                @if(!empty($cities))
                                <select class="form-select form-select-sm" id="bcCity" style="max-width:180px;">
                                    <option value="">All cities</option>
                                    @foreach($cities as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                                </select>
                                @endif
                                <select class="form-select form-select-sm" id="bcSort" style="max-width:150px;">
                                    <option value="name">Sort: Name</option>
                                    <option value="members">Sort: Members</option>
                                    <option value="expiry">Sort: Expiry</option>
                                    <option value="joined">Sort: Newest</option>
                                </select>
                            </div>
                            @endif
                            <div class="small text-muted mb-1"><span id="bcShownCount">0</span> shown · <span id="bcPushable">0</span> with app installed</div>
                            <div class="bc-pane border rounded-3 p-1" id="bcList" style="max-height:46vh;"></div>
                            <div class="form-text mt-1"><i class="bi bi-info-circle me-1"></i>Nothing selected = every active gym. Gyms without the app installed get the in-app message only.</div>
                        </div>

                        {{-- ================= RIGHT: Composer ================= --}}
                        <div class="col-lg-6">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="fw-semibold">Message</div>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="bi bi-file-earmark-text me-1"></i>Templates</button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        @foreach($tplList as $tpl)
                                            <li><a class="dropdown-item bc-template" href="#" data-title="{{ $tpl['title'] }}" data-message="{{ $tpl['message'] }}" data-type="{{ $tpl['type'] }}">{{ $tpl['label'] }}</a></li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between"><label class="form-label mb-1">Title</label><span class="small text-muted"><span id="bcTitleCount">0</span>/60</span></div>
                                <input type="text" name="title" id="bcTitle" class="form-control" maxlength="255" required value="{{ old('title') }}" placeholder="e.g. 🔥 New feature: WhatsApp reminders">
                            </div>
                            <div class="d-flex flex-wrap gap-1 mb-2" id="bcEmojiBar" title="Insert emoji at cursor">
                                @foreach($emojis as $e)<span class="bc-emoji" data-emoji="{{ $e }}">{{ $e }}</span>@endforeach
                            </div>
                            <div class="mb-2">
                                <div class="d-flex justify-content-between"><label class="form-label mb-1">Message</label><span class="small text-muted"><span id="bcMsgCount">0</span> chars · push shows ~<span id="bcMsgLines">0</span> lines</span></div>
                                <textarea name="message" id="bcMessage" class="form-control" rows="5" required placeholder="Write your message… Use {gym} to insert the gym's business name.">{{ old('message') }}</textarea>
                                <div class="form-text">Placeholder <code>{gym}</code> is replaced per recipient. Keep the first line punchy — it's what shows in the notification tray.</div>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label mb-1">Type</label>
                                    <select name="type" id="bcType" class="form-select">
                                        <option value="info" {{ old('type') === 'info' ? 'selected' : '' }}>ℹ️ Info</option>
                                        <option value="success" {{ old('type') === 'success' ? 'selected' : '' }}>✅ Success</option>
                                        <option value="warning" {{ old('type') === 'warning' ? 'selected' : '' }}>⚠️ Warning</option>
                                        <option value="error" {{ old('type') === 'error' ? 'selected' : '' }}>🚨 Urgent</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-1">When</label>
                                    <div class="btn-group w-100" role="group">
                                        <input type="radio" class="btn-check" name="send_mode" id="sendModeNow" value="now" {{ old('send_mode', 'now') === 'now' ? 'checked' : '' }} onchange="toggleSchedule()">
                                        <label class="btn btn-outline-secondary btn-sm" for="sendModeNow"><i class="bi bi-send me-1"></i>Now</label>
                                        <input type="radio" class="btn-check" name="send_mode" id="sendModeSchedule" value="schedule" {{ old('send_mode') === 'schedule' ? 'checked' : '' }} onchange="toggleSchedule()" {{ ($scheduleReady ?? false) ? '' : 'disabled' }}>
                                        <label class="btn btn-outline-secondary btn-sm" for="sendModeSchedule"><i class="bi bi-clock-history me-1"></i>Schedule</label>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3" id="scheduleBox" style="display:none;">
                                <div class="d-flex gap-2 align-items-center">
                                    <input type="datetime-local" name="scheduled_at" id="scheduledAt" class="form-control form-control-sm" min="{{ now()->addMinutes(5)->format('Y-m-d\TH:i') }}" value="{{ old('scheduled_at') }}">
                                    <div class="d-flex gap-1">
                                        <span class="bc-chip bc-quick" data-min="60">+1h</span>
                                        <span class="bc-chip bc-quick" data-tomorrow="09:00">Tmrw 9 AM</span>
                                        <span class="bc-chip bc-quick" data-tomorrow="18:00">Tmrw 6 PM</span>
                                    </div>
                                </div>
                                <div class="form-text">IST (Asia/Kolkata). Sent automatically by the cron within a minute.</div>
                            </div>

                            {{-- Live preview --}}
                            <div class="bc-phone">
                                <div class="d-flex justify-content-between small mb-2" style="opacity:.6"><span>GymXBook</span><span>now</span></div>
                                <div class="bc-notif">
                                    <div class="t" id="bcPrevTitle">Notification title</div>
                                    <div class="m" id="bcPrevMsg">Your message preview appears here.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 d-flex justify-content-between">
                    <div class="small text-muted" id="bcSummary"></div>
                    <div>
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="broadcastSubmit" style="background:#8b5cf6;border-color:#8b5cf6;">
                            <i class="bi bi-send me-2"></i><span id="bcSubmitLabel">Send to all gyms</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const GYMS = @json($recipients ?? []);
    const TOTAL = GYMS.length;
    const selected = new Set(@json(collect(old('gym_ids', []))->map(fn ($i) => (int) $i)->values()));
    const state = { q: '', status: '', platform: '', tier: '', city: '', sort: 'name' };

    const $ = (id) => document.getElementById(id);
    const list = $('bcList');

    function matches(g) {
        if (state.status && g.status !== state.status) return false;
        if (state.platform === 'none' && g.platforms.length) return false;
        if (state.platform && state.platform !== 'none' && !g.platforms.includes(state.platform)) return false;
        if (state.tier === '__none' && g.tier) return false;
        if (state.tier && state.tier !== '__none' && g.tier !== state.tier) return false;
        if (state.city && g.city !== state.city) return false;
        if (state.q) {
            const hay = [g.name, g.business, g.city, g.phone, g.email, g.tier].join(' ').toLowerCase();
            if (!hay.includes(state.q)) return false;
        }
        return true;
    }
    function sortFn(a, b) {
        switch (state.sort) {
            case 'members': return b.members - a.members;
            case 'expiry': return (a.days_left ?? 9e9) - (b.days_left ?? 9e9);
            case 'joined': return b.id - a.id;
            default: return (a.business || a.name).localeCompare(b.business || b.name);
        }
    }
    const dot = { active: '#16c784', expiring: '#f59e0b', expired: '#ef4444' };
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    let shown = [];
    function render() {
        shown = GYMS.filter(matches).sort(sortFn);
        $('bcShownCount').textContent = shown.length;
        $('bcPushable').textContent = shown.filter(g => g.platforms.length).length;
        if (!shown.length) { list.innerHTML = '<div class="text-muted small p-3 text-center">No gyms match.</div>'; updateSummary(); return; }
        list.innerHTML = shown.map(g => {
            const on = selected.has(g.id);
            const plat = g.platforms.map(p => p === 'ios' ? '<i class="bi bi-apple" title="iOS"></i>' : '<i class="bi bi-android2" title="Android"></i>').join(' ')
                || '<i class="bi bi-phone-slash text-muted" title="App not installed — in-app only"></i>';
            const exp = g.status === 'expired' ? `Expired ${esc(g.expiry)}` : (g.days_left !== null ? `${g.days_left}d left` : 'No expiry');
            return `<label class="bc-row ${on ? 'checked' : ''}" data-id="${g.id}">
                <input type="checkbox" class="form-check-input m-0" ${on ? 'checked' : ''}>
                <span class="bc-dot" style="background:${dot[g.status] || '#9ca3af'}" title="${g.status}"></span>
                <span class="flex-grow-1" style="min-width:0">
                    <span class="d-block text-truncate fw-semibold" style="font-size:13px">${esc(g.business)}${g.business !== g.name ? ` <span class="text-muted fw-normal">· ${esc(g.name)}</span>` : ''}</span>
                    <span class="d-block text-muted" style="font-size:11px">${esc(g.city || '—')} · ${g.members} members · ${exp}${g.last_login ? ` · seen ${esc(g.last_login)} ago` : ''}</span>
                </span>
                ${g.tier ? `<span class="bc-badge">${esc(g.tier)}</span>` : ''}
                <span class="text-secondary" style="font-size:13px">${plat}</span>
            </label>`;
        }).join('');
        updateSummary();
    }
    list.addEventListener('change', (e) => {
        const row = e.target.closest('.bc-row'); if (!row) return;
        const id = parseInt(row.dataset.id, 10);
        if (e.target.checked) selected.add(id); else selected.delete(id);
        row.classList.toggle('checked', e.target.checked);
        updateSummary();
    });

    function updateSummary() {
        const n = selected.size;
        $('bcSelectedBadge').textContent = n ? n : 'All';
        const target = n ? `${n} selected gym${n === 1 ? '' : 's'}` : `all ${TOTAL} active gyms`;
        const pushable = (n ? GYMS.filter(g => selected.has(g.id)) : GYMS).filter(g => g.platforms.length).length;
        $('bcSummary').innerHTML = `<i class="bi bi-people me-1"></i>${target} · <i class="bi bi-phone me-1"></i>${pushable} will get a push`;
        const schedule = $('sendModeSchedule')?.checked;
        $('bcSubmitLabel').textContent = (schedule ? 'Schedule for ' : 'Send to ') + target;
        // hidden inputs
        $('bcHiddenIds').innerHTML = [...selected].map(id => `<input type="hidden" name="gym_ids[]" value="${id}">`).join('');
    }

    // Filters
    $('bcSearch').addEventListener('input', (e) => { state.q = e.target.value.trim().toLowerCase(); render(); });
    document.querySelectorAll('#bcStatusChips .bc-chip').forEach(chip => chip.addEventListener('click', () => {
        const f = chip.dataset.filter, v = chip.dataset.value;
        if (f === 'status') {
            state.status = v;
            document.querySelectorAll('#bcStatusChips .bc-chip[data-filter="status"]').forEach(c => c.classList.toggle('active', c === chip));
        } else {
            state.platform = (state.platform === v) ? '' : v;
            document.querySelectorAll('#bcStatusChips .bc-chip[data-filter="platform"]').forEach(c => c.classList.toggle('active', c.dataset.value === state.platform));
        }
        render();
    }));
    $('bcTier')?.addEventListener('change', (e) => { state.tier = e.target.value; render(); });
    $('bcCity')?.addEventListener('change', (e) => { state.city = e.target.value; render(); });
    $('bcSort')?.addEventListener('change', (e) => { state.sort = e.target.value; render(); });
    $('bcSelectShown').addEventListener('click', (e) => { e.preventDefault(); shown.forEach(g => selected.add(g.id)); render(); });
    $('bcClear').addEventListener('click', (e) => { e.preventDefault(); selected.clear(); render(); });

    // Composer: counters + preview
    const title = $('bcTitle'), msg = $('bcMessage');
    function preview() {
        $('bcTitleCount').textContent = title.value.length;
        $('bcMsgCount').textContent = msg.value.length;
        $('bcMsgLines').textContent = Math.max(1, Math.ceil(msg.value.length / 40) + (msg.value.match(/\n/g) || []).length);
        $('bcPrevTitle').textContent = title.value || 'Notification title';
        $('bcPrevMsg').textContent = (msg.value || 'Your message preview appears here.').replace(/\{gym\}/g, 'Iron Paradise Gym');
    }
    title.addEventListener('input', preview); msg.addEventListener('input', preview);

    // Emoji insert at cursor (last focused field; default title)
    let lastField = title;
    [title, msg].forEach(f => f.addEventListener('focus', () => lastField = f));
    document.querySelectorAll('#bcEmojiBar .bc-emoji').forEach(el => el.addEventListener('click', () => {
        const f = lastField, e = el.dataset.emoji;
        const s = f.selectionStart ?? f.value.length, en = f.selectionEnd ?? f.value.length;
        f.value = f.value.slice(0, s) + e + f.value.slice(en);
        f.focus(); f.setSelectionRange(s + e.length, s + e.length); preview();
    }));

    // Templates
    document.querySelectorAll('.bc-template').forEach(a => a.addEventListener('click', (e) => {
        e.preventDefault();
        title.value = a.dataset.title; msg.value = a.dataset.message; $('bcType').value = a.dataset.type; preview();
        msg.focus();
    }));

    // Schedule helpers
    window.toggleSchedule = function () {
        const schedule = $('sendModeSchedule')?.checked;
        $('scheduleBox').style.display = schedule ? '' : 'none';
        $('scheduledAt').required = !!schedule;
        updateSummary();
    };
    const pad = (n) => String(n).padStart(2, '0');
    const toLocal = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    document.querySelectorAll('.bc-quick').forEach(c => c.addEventListener('click', () => {
        const d = new Date();
        if (c.dataset.min) d.setMinutes(d.getMinutes() + parseInt(c.dataset.min, 10));
        if (c.dataset.tomorrow) { d.setDate(d.getDate() + 1); const [h, m] = c.dataset.tomorrow.split(':'); d.setHours(+h, +m, 0, 0); }
        $('scheduledAt').value = toLocal(d);
    }));

    // Confirm before a big send
    $('broadcastForm').addEventListener('submit', (e) => {
        const n = selected.size || TOTAL;
        const schedule = $('sendModeSchedule')?.checked;
        if (!schedule && n >= 10 && !confirm(`Send this notification to ${n} gyms now?`)) e.preventDefault();
    });

    render(); preview(); toggleSchedule();
    @if(session('error') || $errors->any())
    document.addEventListener('DOMContentLoaded', () => new bootstrap.Modal($('broadcastModal')).show());
    @endif
})();
</script>
@endpush
