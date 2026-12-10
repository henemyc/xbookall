@extends('panel.layouts.app')

@section('title', 'Subscription')

@push('styles')
<style>
    /* ── Hero ─────────────────────────────────────────────── */
    .sub-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 58%, #7c2d12 130%);
        color: #fff; border-radius: 22px; padding: 22px; position: relative; overflow: hidden;
        box-shadow: 0 18px 45px rgba(15,23,42,.18);
    }
    .sub-hero::after { content:''; position:absolute; right:-80px; top:-90px; width:260px; height:260px; border-radius:50%; background: radial-gradient(circle, rgba(255,107,44,.4), transparent 65%); }
    .sub-hero > div { position: relative; z-index: 1; }
    .sub-hero h3 { font-family:'Space Grotesk',sans-serif; font-weight:800; font-size: clamp(20px, 5vw, 28px); }
    .current-plan-pill { display:inline-flex; align-items:center; gap:8px; border:1px solid rgba(255,255,255,.22); border-radius:999px; padding:6px 11px; font-size:12px; font-weight:800; background:rgba(255,255,255,.1); backdrop-filter:blur(8px); }
    .current-plan-dot { width:9px; height:9px; border-radius:999px; display:inline-block; box-shadow:0 0 0 4px rgba(255,255,255,.12); }
    .days-ring { width:64px; height:64px; border-radius:50%; display:grid; place-items:center; font-weight:800; font-size:15px; background:conic-gradient(var(--ring,#16c784) calc(var(--pct,0)*1%), rgba(255,255,255,.14) 0); position:relative; flex-shrink:0; }
    .days-ring::before { content:''; position:absolute; inset:5px; border-radius:50%; background:#1e293b; }
    .days-ring span { position:relative; line-height:1; text-align:center; font-size:14px; }
    .days-ring small { display:block; font-size:9px; opacity:.7; font-weight:700; letter-spacing:.06em; }

    /* ── Tier switcher (mobile) ───────────────────────────── */
    .tier-switch { display:none; background:#fff; border:1px solid var(--border); border-radius:16px; padding:5px; gap:4px; position:sticky; top:8px; z-index:20; box-shadow:0 6px 20px rgba(15,23,42,.06); }
    .tier-switch button { flex:1; border:0; background:transparent; border-radius:12px; padding:10px 6px; font-weight:800; font-size:13px; color:#64748b; position:relative; transition:.15s; }
    .tier-switch button.active { background:var(--tier-color); color:#fff; box-shadow:0 8px 18px -8px var(--tier-color); }
    .tier-switch button .tag { position:absolute; top:-9px; left:50%; transform:translateX(-50%); background:#2563eb; color:#fff; font-size:8.5px; letter-spacing:.06em; padding:2px 7px; border-radius:999px; white-space:nowrap; }
    .tier-switch button.active .tag { background:#fff; color:var(--tier-color); }

    /* ── Tier cards ───────────────────────────────────────── */
    .tier-card {
        background:#fff; border:1px solid var(--border); border-radius:22px; height:100%; display:flex; flex-direction:column;
        box-shadow:0 1px 3px rgba(0,0,0,.04); transition:.18s ease; position:relative; overflow:hidden;
    }
    .tier-card::before { content:''; position:absolute; left:0; right:0; top:0; height:5px; background:var(--tier-color, #b45309); }
    .tier-card.current { border-color:var(--tier-color, #b45309); box-shadow:0 16px 38px rgba(15,23,42,.12); }
    .tier-body { padding:22px 20px 20px; display:flex; flex-direction:column; flex:1; }
    .tier-icon { width:50px; height:50px; border-radius:16px; display:flex; align-items:center; justify-content:center; font-size:24px; background:var(--tier-soft); color:var(--tier-color); flex-shrink:0; }
    .tier-name-badge { display:inline-flex; align-items:center; border-radius:999px; padding:4px 10px; font-size:11px; font-weight:800; background:var(--tier-soft); color:var(--tier-color); border:1px solid var(--tier-border); }
    .popular-ribbon { position:absolute; right:0; top:5px; background:var(--tier-color,#2563eb); color:#fff; padding:6px 14px; font-size:10px; font-weight:900; letter-spacing:.08em; border-bottom-left-radius:12px; }

    .feature-list { display:grid; gap:8px; margin:14px 0 6px; }
    .feature-line { display:flex; gap:9px; align-items:flex-start; font-size:13px; }
    .feature-line .fi { flex-shrink:0; font-size:16px; }
    .feature-line .fi.on { color:#16a34a; }
    .feature-line .fi.off { color:#cbd5e1; }
    .feature-line .feature-label { flex:1; min-width:0; color:#334155; font-weight:600; line-height:1.4; }
    .feature-line.off .feature-label { color:#94a3b8; }
    .feature-line.extra { display:none; }
    .feature-list.expanded .feature-line.extra { display:flex; }
    .feature-more { border:0; background:transparent; color:var(--tier-color); font-weight:800; font-size:12.5px; padding:4px 0 0; text-align:left; }
    .feature-tooltip { color:#f59e0b; cursor:help; flex-shrink:0; margin-top:1px; }

    /* Duration options (radio pills) */
    .dur-grid { display:grid; gap:8px; margin-top:14px; }
    .dur-opt { position:relative; display:block; cursor:pointer; margin:0; }
    .dur-opt input { position:absolute; opacity:0; pointer-events:none; }
    .dur-box { border:1.5px solid var(--border); border-radius:14px; padding:11px 13px; background:#fff; display:flex; justify-content:space-between; align-items:center; gap:10px; transition:.15s; }
    .dur-opt input:checked + .dur-box { border-color:var(--tier-color); background:var(--tier-soft); box-shadow:0 0 0 3px var(--tier-border); }
    .dur-opt.disabled .dur-box { opacity:.55; cursor:not-allowed; }
    .dur-box .amt { font-family:'Space Grotesk',sans-serif; font-weight:800; font-size:17px; color:var(--tier-color); white-space:nowrap; }
    .dur-box .per { font-size:11px; color:#64748b; font-weight:600; }
    .dur-box .save { display:inline-block; font-size:10px; font-weight:800; color:#15803d; background:#dcfce7; border-radius:6px; padding:2px 6px; margin-left:6px; vertical-align:middle; }
    .dur-check { width:18px; height:18px; border-radius:50%; border:2px solid #cbd5e1; flex-shrink:0; display:grid; place-items:center; }
    .dur-opt input:checked + .dur-box .dur-check { border-color:var(--tier-color); background:var(--tier-color); }
    .dur-opt input:checked + .dur-box .dur-check::after { content:''; width:7px; height:7px; border-radius:50%; background:#fff; }

    .cta-choose {
        display:flex; align-items:center; justify-content:center; gap:8px; height:50px; width:100%; border:0;
        border-radius:14px; background:linear-gradient(135deg, var(--tier-color,#b45309), color-mix(in srgb, var(--tier-color,#b45309) 80%, #000));
        color:#fff; font-weight:800; font-size:15px; margin-top:16px; box-shadow:0 10px 22px -8px var(--tier-color,#b45309);
    }
    .cta-choose:disabled { background:#e2e8f0; color:#94a3b8; box-shadow:none; }
    .secure-note { font-size:11.5px; color:#64748b; text-align:center; margin-top:10px; }

    /* Sticky pay bar (mobile) */
    .pay-bar { display:none; position:fixed; left:0; right:0; bottom:0; z-index:1030; padding:10px 14px calc(10px + env(safe-area-inset-bottom)); background:rgba(255,255,255,.92); backdrop-filter:blur(14px); border-top:1px solid var(--border); box-shadow:0 -10px 30px rgba(15,23,42,.08); }
    .pay-bar .pb-info { min-width:0; }
    .pay-bar .pb-amt { font-family:'Space Grotesk',sans-serif; font-weight:800; font-size:20px; line-height:1; color:#0f172a; }
    .pay-bar .pb-sub { font-size:11.5px; color:#64748b; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .pay-bar .pb-btn { border:0; border-radius:14px; height:48px; padding:0 20px; color:#fff; font-weight:800; font-size:15px; white-space:nowrap; background:var(--tier-color,#b45309); box-shadow:0 10px 22px -8px var(--tier-color); }

    /* Orders */
    .order-item { display:flex; justify-content:space-between; gap:12px; padding:12px 0; border-bottom:1px solid var(--border); }
    .order-item:last-child { border-bottom:0; }

    /* ── Mobile layout ────────────────────────────────────── */
    @media (max-width: 767.98px) {
        .sub-hero { padding:18px; border-radius:18px; }
        .tier-switch { display:flex; }
        .tier-col { display:none; }
        .tier-col.active { display:block; }
        .tier-card { border-radius:18px; }
        .tier-body { padding:18px 16px 16px; }
        .cta-choose, .secure-note { display:none; }      /* replaced by sticky bar */
        .pay-bar { display:flex; align-items:center; justify-content:space-between; gap:12px; }
        body { padding-bottom: 84px; }                  /* room for sticky bar */
        .popular-ribbon { display:none; }                /* shown in switcher tag instead */
    }
</style>
@endpush

@section('content')
@php
    $expired = $isExpired || ($daysLeft !== null && $daysLeft < 0);
    $hasPlan = (bool) ($current || $legacyCurrent);
    $statusClass = !$hasPlan ? 'bg-secondary' : ($expired ? 'bg-danger' : (($daysLeft !== null && $daysLeft <= 7) ? 'bg-warning text-dark' : 'bg-success'));
    $statusText = !$hasPlan ? 'No Plan' : ($expired ? 'Expired' : 'Active');
    $currentCode = strtolower((string) ($current?->code ?? ''));
    $currentColor = \App\Services\SubscriptionFeatureService::tierColor($currentCode ?: null);
    $currentPlanName = $current?->name ?? $legacyCurrent?->title ?? 'No Active Plan';
    $currentPlanLabel = $current ? ucfirst($currentCode) . ' Plan' : ($legacyCurrent ? 'Legacy Plan' : 'No Plan');
    // Ring: fraction of a 365-day window remaining (visual only)
    $ringPct = ($daysLeft !== null && $daysLeft > 0) ? min(100, (int) round($daysLeft / 365 * 100)) : 0;
    $ringColor = $expired ? '#ef4444' : (($daysLeft !== null && $daysLeft <= 7) ? '#f59e0b' : '#16c784');

    // Default tab on mobile: current tier → silver → first
    $tierCodes = $tiers->map(fn ($t) => strtolower((string) $t->code))->values();
    $defaultTier = $currentCode && $tierCodes->contains($currentCode) ? $currentCode : ($tierCodes->contains('silver') ? 'silver' : ($tierCodes->first() ?? ''));
@endphp

{{-- ─── Hero ──────────────────────────────────────────────── --}}
<div class="sub-hero mb-3">
    <div class="d-flex justify-content-between align-items-center gap-3">
        <div class="min-w-0">
            <div style="opacity:.7;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;">Current Subscription</div>
            <h3 class="mb-1 text-truncate">{{ $currentPlanName }}</h3>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="current-plan-pill"><span class="current-plan-dot" style="background:{{ $currentColor }};"></span>{{ $currentPlanLabel }}</span>
                <span class="badge {{ $statusClass }} px-2 py-1">{{ $statusText }}</span>
            </div>
            <div class="mt-2" style="opacity:.75;font-size:12.5px;">
                @if($expiry)
                    Valid till <strong>{{ \Carbon\Carbon::parse($expiry)->format('d M Y') }}</strong>
                @else
                    Choose a plan below to activate your gym.
                @endif
            </div>
        </div>
        @if($daysLeft !== null)
        <div class="days-ring" style="--pct:{{ $ringPct }};--ring:{{ $ringColor }};">
            <span>{{ abs($daysLeft) }}<small>{{ $expired ? 'DAYS AGO' : 'DAYS LEFT' }}</small></span>
        </div>
        @endif
    </div>
</div>

@if($expired && $hasPlan)
    <div class="alert alert-danger rounded-4 py-2 px-3 small mb-3"><i class="bi bi-exclamation-triangle-fill me-2"></i>Your plan has expired. Renew below to continue using all features.</div>
@elseif($daysLeft !== null && $daysLeft <= 7 && $daysLeft >= 0)
    <div class="alert alert-warning rounded-4 py-2 px-3 small mb-3"><i class="bi bi-clock-fill me-2"></i>Only {{ $daysLeft }} day{{ $daysLeft == 1 ? '' : 's' }} left. Renew now — remaining days are carried forward.</div>
@endif

@if($tiers->isEmpty())
    <div class="alert alert-warning rounded-4"><strong>Plans not configured.</strong> Please contact support.</div>
@else

{{-- ─── Mobile tier switcher ──────────────────────────────── --}}
<div class="tier-switch mb-3" id="tierSwitch">
    @foreach($tiers as $tier)
        @php $code = strtolower((string) $tier->code); $color = \App\Services\SubscriptionFeatureService::tierColor($code); @endphp
        <button type="button" data-tier="{{ $code }}" class="{{ $code === $defaultTier ? 'active' : '' }}" style="--tier-color:{{ $color }};">
            @if($code === 'silver')<span class="tag">POPULAR</span>@endif
            {{ ucfirst($code) }}
        </button>
    @endforeach
</div>

<div class="row g-3 g-md-4" id="tierGrid">
    @foreach($tiers as $tier)
        @php
            $tierCode = strtolower((string) $tier->code);
            $color = \App\Services\SubscriptionFeatureService::tierColor($tierCode);
            $soft = $color . '14';
            $border = $color . '44';
            $isCurrent = $current && $current->id === $tier->id;
            $recommended = $tierCode === 'silver';
            $tierIcon = $tierCode === 'gold' ? 'bi-trophy' : ($tierCode === 'silver' ? 'bi-stars' : 'bi-shield-check');
            $cardFeatures = $tier->relationLoaded('cardFeatures') ? $tier->cardFeatures->where('is_visible', true)->sortBy('sort_order')->values() : collect();
            $prices = $tier->prices->where('is_active', true)->sortBy('duration_months')->values();
            $buyable = !$tier->is_coming_soon && $prices->isNotEmpty();
            // Best value = longest duration; monthly equivalent of the shortest = baseline for "save x%"
            $base = $prices->first();
            $baseMonthly = ($base && $base->duration_months > 0) ? $base->price / $base->duration_months : null;
            $defaultPrice = $prices->sortByDesc('duration_months')->first();
            // default to 12 months if present, else longest
            $twelve = $prices->firstWhere('duration_months', 12);
            if ($twelve) $defaultPrice = $twelve;
        @endphp
        <div class="col-xl-4 col-md-6 tier-col {{ $tierCode === $defaultTier ? 'active' : '' }}" data-tier="{{ $tierCode }}">
            <div class="tier-card {{ $isCurrent ? 'current' : '' }}" style="--tier-color: {{ $color }}; --tier-soft: {{ $soft }}; --tier-border: {{ $border }};">
                @if($recommended)<div class="popular-ribbon"><i class="bi bi-lightning-charge-fill me-1"></i>MOST POPULAR</div>@endif
                <div class="tier-body">
                    <div class="d-flex align-items-start gap-3 mb-2">
                        <div class="tier-icon"><i class="bi {{ $tierIcon }}"></i></div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="tier-name-badge">{{ ucfirst($tierCode) }}</span>
                                @if($tier->badge_text)<span class="badge bg-primary">{{ $tier->badge_text }}</span>@endif
                                @if($tier->is_coming_soon)<span class="badge bg-warning text-dark">Coming Soon</span>@endif
                                @if($isCurrent)<span class="badge bg-success">Current Plan</span>@endif
                            </div>
                            <h4 class="mb-0 mt-1" style="font-family:'Space Grotesk';font-weight:800;font-size:20px;">{{ $tier->name }}</h4>
                        </div>
                    </div>
                    @if($tier->description)<p class="text-muted small mb-1">{{ $tier->description }}</p>@endif

                    {{-- Features (first 5 visible on mobile, rest behind "show all") --}}
                    <div class="feature-list" id="features-{{ $tier->id }}">
                        @forelse($cardFeatures as $i => $cardFeature)
                            <div class="feature-line {{ $cardFeature->is_included ? '' : 'off' }} {{ $i >= 5 ? 'extra' : '' }}">
                                <i class="bi fi {{ $cardFeature->is_included ? 'bi-check-circle-fill on' : 'bi-x-circle-fill off' }}"></i>
                                <span class="feature-label">{{ $cardFeature->feature_label }}</span>
                                @if($cardFeature->tooltip_text)<i class="bi bi-question-circle-fill feature-tooltip" title="{{ $cardFeature->tooltip_text }}" data-bs-toggle="tooltip"></i>@endif
                            </div>
                        @empty
                            <div class="text-muted small">Feature list coming soon.</div>
                        @endforelse
                    </div>
                    @if($cardFeatures->count() > 5)
                        <button type="button" class="feature-more" onclick="toggleFeatures({{ $tier->id }}, this)">Show all {{ $cardFeatures->count() }} features <i class="bi bi-chevron-down"></i></button>
                    @endif

                    {{-- Duration picker + pay form --}}
                    <form action="{{ route('panel.subscription.createPayment') }}" method="POST" class="tier-form mt-auto" id="form-{{ $tier->id }}" data-tier="{{ $tierCode }}" data-tier-name="{{ ucfirst($tierCode) }}">
                        @csrf
                        <input type="hidden" name="subscription_tier_id" value="{{ $tier->id }}">
                        <input type="hidden" name="type" value="{{ $isCurrent ? 'renew' : 'upgrade' }}">
                        <div class="dur-grid">
                            @forelse($tier->prices->sortBy('duration_months') as $price)
                                @php
                                    $active = $price->is_active && !$tier->is_coming_soon;
                                    $monthly = $price->duration_months > 0 ? $price->price / $price->duration_months : null;
                                    $save = ($active && $baseMonthly && $monthly && $price->duration_months > ($base->duration_months ?? 0) && $monthly < $baseMonthly) ? (int) round((1 - $monthly / $baseMonthly) * 100) : 0;
                                @endphp
                                <label class="dur-opt {{ $active ? '' : 'disabled' }}">
                                    <input type="radio" name="subscription_tier_price_id" value="{{ $price->id }}"
                                           data-amount="{{ (int) $price->price }}" data-months="{{ $price->duration_months }}"
                                           {{ $active ? '' : 'disabled' }} {{ ($active && $defaultPrice && $defaultPrice->id === $price->id) ? 'checked' : '' }}>
                                    <div class="dur-box">
                                        <div class="d-flex align-items-center gap-10" style="gap:10px;min-width:0;">
                                            <span class="dur-check"></span>
                                            <div class="min-w-0">
                                                <div class="fw-bold" style="font-size:14px;">{{ $price->duration_months }} Month{{ $price->duration_months == 1 ? '' : 's' }}
                                                    @if($save >= 5)<span class="save">SAVE {{ $save }}%</span>@endif
                                                </div>
                                                <div class="per">{{ $active ? ($monthly ? '₹' . number_format($monthly) . '/month' : ucfirst($price->billing_cycle)) : ($tier->is_coming_soon ? 'Coming soon' : 'Unavailable') }}{{ $price->discount_text ? ' • ' . $price->discount_text : '' }}</div>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <div class="amt">₹{{ number_format($price->price) }}</div>
                                            @if($price->strike_price)<small class="text-muted text-decoration-line-through">₹{{ number_format($price->strike_price) }}</small>@endif
                                        </div>
                                    </div>
                                </label>
                            @empty
                                <div class="text-muted small">No pricing configured.</div>
                            @endforelse
                        </div>
                        <button type="submit" class="cta-choose" {{ $buyable ? '' : 'disabled' }}>
                            <i class="bi bi-lock-fill"></i>
                            <span class="cta-label">{{ $buyable ? ($isCurrent ? 'Renew' : 'Get ' . ucfirst($tierCode)) : 'Not available' }}</span>
                        </button>
                        <div class="secure-note"><i class="bi bi-shield-check me-1"></i>Secure payment • UPI, cards, net banking</div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
</div>

{{-- Sticky pay bar (mobile only) --}}
<div class="pay-bar" id="payBar" style="--tier-color:{{ \App\Services\SubscriptionFeatureService::tierColor($defaultTier ?: null) }};">
    <div class="pb-info">
        <div class="pb-amt" id="pbAmt">—</div>
        <div class="pb-sub" id="pbSub">Select a duration</div>
    </div>
    <button type="button" class="pb-btn" id="pbBtn" onclick="submitActiveTier()"><i class="bi bi-lock-fill me-1"></i><span id="pbLabel">Pay now</span></button>
</div>
@endif

@if($orders && $orders->count() > 0)
<div class="table-card mt-4">
    <h6 class="mb-2"><i class="bi bi-clock-history me-2"></i> Recent Orders</h6>
    <div>
        @foreach($orders as $order)
            @php $paid = strtolower($order->status) === 'paid'; @endphp
            <div class="order-item">
                <div class="min-w-0">
                    <div class="fw-semibold text-truncate" style="font-size:14px;">{{ $order->tier?->name ?? $order->plan?->title ?? 'N/A' }}</div>
                    <div class="text-muted" style="font-size:11.5px;">{{ $order->created_at->format('d M Y, h:i A') }} · <span class="text-truncate">{{ $order->order_id }}</span></div>
                </div>
                <div class="text-end flex-shrink-0">
                    <div class="fw-bold" style="font-family:'Space Grotesk';">₹{{ number_format($order->amount) }}</div>
                    <span class="badge {{ $paid ? 'bg-success' : 'bg-warning text-dark' }}" style="font-size:10px;">{{ ucfirst(strtolower($order->status)) }}</span>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    const switchBtns = document.querySelectorAll('#tierSwitch button');
    const cols = document.querySelectorAll('.tier-col');
    const payBar = document.getElementById('payBar');
    const fmt = (n) => '₹' + Number(n).toLocaleString('en-IN');
    let activeTier = document.querySelector('#tierSwitch button.active')?.dataset.tier || cols[0]?.dataset.tier;

    function tierColor(code) {
        const b = document.querySelector(`#tierSwitch button[data-tier="${code}"]`);
        return b ? getComputedStyle(b).getPropertyValue('--tier-color').trim() : '';
    }

    function refreshBar() {
        if (!payBar) return;
        const form = document.querySelector(`.tier-form[data-tier="${activeTier}"]`);
        const sel = form?.querySelector('input[name="subscription_tier_price_id"]:checked');
        const btn = document.getElementById('pbBtn');
        payBar.style.setProperty('--tier-color', tierColor(activeTier));
        if (!form || !sel) {
            document.getElementById('pbAmt').textContent = '—';
            document.getElementById('pbSub').textContent = form ? 'Not available' : 'Select a plan';
            btn.disabled = true; return;
        }
        const months = parseInt(sel.dataset.months, 10), amount = parseInt(sel.dataset.amount, 10);
        document.getElementById('pbAmt').textContent = fmt(amount);
        document.getElementById('pbSub').textContent = `${form.dataset.tierName} · ${months} month${months === 1 ? '' : 's'} · ${fmt(Math.round(amount / months))}/mo`;
        document.getElementById('pbLabel').textContent = form.querySelector('input[name="type"]').value === 'renew' ? 'Renew now' : 'Pay now';
        btn.disabled = false;
    }

    switchBtns.forEach(b => b.addEventListener('click', () => {
        activeTier = b.dataset.tier;
        switchBtns.forEach(x => x.classList.toggle('active', x === b));
        cols.forEach(c => c.classList.toggle('active', c.dataset.tier === activeTier));
        refreshBar();
        if (navigator.vibrate) navigator.vibrate(8);
    }));

    document.querySelectorAll('.tier-form input[name="subscription_tier_price_id"]').forEach(r => r.addEventListener('change', () => {
        // Update the card CTA label too (desktop)
        const form = r.closest('.tier-form');
        const label = form.querySelector('.cta-label');
        const type = form.querySelector('input[name="type"]').value;
        if (label) label.textContent = `${type === 'renew' ? 'Renew' : 'Pay'} ${fmt(r.dataset.amount)} · ${r.dataset.months} mo`;
        if (form.dataset.tier === activeTier) refreshBar();
    }));
    // Initialise CTA labels for pre-checked options
    document.querySelectorAll('.tier-form input[name="subscription_tier_price_id"]:checked').forEach(r => r.dispatchEvent(new Event('change')));

    window.submitActiveTier = function () {
        const form = document.querySelector(`.tier-form[data-tier="${activeTier}"]`);
        if (!form || !form.querySelector('input[name="subscription_tier_price_id"]:checked')) return;
        const btn = document.getElementById('pbBtn');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Opening payment…';
        form.submit();
    };
    document.querySelectorAll('.tier-form').forEach(f => f.addEventListener('submit', () => {
        const b = f.querySelector('.cta-choose'); if (b) { b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Opening payment…'; }
    }));

    window.toggleFeatures = function (id, btn) {
        const list = document.getElementById('features-' + id);
        const open = list.classList.toggle('expanded');
        btn.innerHTML = open ? 'Show less <i class="bi bi-chevron-up"></i>' : btn.dataset.orig || btn.innerHTML;
        if (!btn.dataset.orig) btn.dataset.orig = 'Show all features <i class="bi bi-chevron-down"></i>';
    };

    if (window.bootstrap && bootstrap.Tooltip) {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el));
    }
    refreshBar();
})();
</script>
@endpush
