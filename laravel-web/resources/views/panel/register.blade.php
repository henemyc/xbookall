<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f172a">
    <title>Register your Gym - GymXBook</title>
    @include('partials.favicon')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Space+Grotesk:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --brand:#ff6b2c; --brand2:#ff8a3d; --dark:#0f172a; --muted:#64748b; --border:rgba(148,163,184,.22); }
        * { box-sizing:border-box; }
        body {
            margin:0; min-height:100vh; font-family:'Poppins',system-ui,-apple-system,sans-serif; color:#111827; overflow-x:hidden;
            background: radial-gradient(circle at 18% 12%, rgba(255,107,44,.28), transparent 28%),
                        radial-gradient(circle at 82% 18%, rgba(139,92,246,.24), transparent 30%),
                        linear-gradient(135deg,#070b16 0%,#111827 45%,#1e1b4b 100%);
        }
        .page-shell { min-height:100vh; display:grid; place-items:center; padding:28px; position:relative; }
        .glow { position:fixed; border-radius:999px; filter:blur(14px); opacity:.7; pointer-events:none; }
        .glow.one { width:260px; height:260px; left:-80px; bottom:8%; background:rgba(255,107,44,.20); }
        .glow.two { width:320px; height:320px; right:-100px; top:6%; background:rgba(124,58,237,.22); }
        .reg-wrap { width:100%; max-width:1040px; display:grid; grid-template-columns:1.05fr .95fr; gap:22px; align-items:stretch; }

        .hero-panel { color:#fff; padding:34px; border-radius:34px; background:linear-gradient(145deg,rgba(255,255,255,.12),rgba(255,255,255,.04)); border:1px solid rgba(255,255,255,.14); backdrop-filter:blur(16px); display:flex; flex-direction:column; }
        .brand-mark { display:flex; align-items:center; gap:12px; margin-bottom:26px; }
        .brand-icon { width:48px; height:48px; border-radius:16px; display:grid; place-items:center; font-size:22px; background:linear-gradient(135deg,var(--brand),var(--brand2)); box-shadow:0 14px 30px rgba(255,107,44,.35); }
        .brand-name { font-family:'Space Grotesk'; font-weight:800; font-size:24px; letter-spacing:-.3px; }
        .hero-title { font-family:'Space Grotesk'; font-weight:800; font-size:38px; line-height:1.1; margin:0 0 12px; }
        .hero-subtitle { color:rgba(255,255,255,.72); font-size:14.5px; line-height:1.6; margin-bottom:24px; }
        .feature-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:auto; }
        .feature-card { background:rgba(255,255,255,.07); border:1px solid rgba(255,255,255,.1); border-radius:18px; padding:14px; display:flex; flex-direction:column; gap:3px; }
        .feature-card i { font-size:20px; color:#ffb178; }
        .feature-card strong { font-size:13px; }
        .feature-card span { font-size:11.5px; color:rgba(255,255,255,.6); }

        .reg-card { background:#fff; border-radius:34px; padding:30px; box-shadow:0 30px 80px rgba(2,6,23,.45); display:flex; flex-direction:column; }
        .topbar { display:flex; align-items:center; gap:12px; margin-bottom:18px; }
        .back-btn { width:40px; height:40px; border-radius:13px; border:1px solid var(--border); background:#f8fafc; color:#0f172a; display:grid; place-items:center; font-size:18px; flex-shrink:0; }
        .progress-dots { flex:1; display:flex; gap:6px; }
        .progress-dots span { flex:1; height:5px; border-radius:99px; background:#e2e8f0; transition:.25s; }
        .progress-dots span.done { background:linear-gradient(135deg,var(--brand),var(--brand2)); }
        .step-count { font-size:12px; font-weight:700; color:#94a3b8; white-space:nowrap; }

        .pane { display:none; }
        .pane.active { display:block; animation:fadeUp .25s ease; }
        @keyframes fadeUp { from { opacity:0; transform:translateY(8px);} to { opacity:1; transform:none; } }
        .pane-title { font-family:'Space Grotesk'; font-weight:800; font-size:22px; }
        .pane-subtitle { color:var(--muted); font-size:13.5px; margin-bottom:18px; }
        .form-label { font-size:12.5px; font-weight:700; color:#334155; margin-bottom:6px; }
        .input-group-text { background:#f8fafc; border-color:var(--border); border-radius:14px 0 0 14px; color:#64748b; }
        .form-control { border-color:var(--border); border-radius:0 14px 14px 0; padding:13px 14px; font-size:15px; }
        .form-control.solo { border-radius:14px; }
        .form-control:focus { border-color:var(--brand); box-shadow:0 0 0 4px rgba(255,107,44,.14); }
        .btn-primary { background:linear-gradient(135deg,var(--brand),var(--brand2)); border:0; border-radius:14px; padding:14px; font-weight:800; font-size:15px; box-shadow:0 14px 30px -10px rgba(255,107,44,.6); }
        .btn-primary:disabled { opacity:.6; box-shadow:none; }
        .btn-whatsapp { background:linear-gradient(135deg,#25D366,#128C7E); border:0; border-radius:14px; padding:14px; font-weight:800; font-size:15px; color:#fff; box-shadow:0 14px 30px -10px rgba(37,211,102,.55); }
        .btn-whatsapp:disabled { opacity:.6; box-shadow:none; }
        .link-btn { background:none; border:0; color:var(--brand); font-weight:700; font-size:13px; padding:0; }
        .hint { font-size:12px; color:#94a3b8; margin-top:6px; }

        .otp-row { display:flex; gap:8px; justify-content:space-between; }
        .otp-box { width:100%; aspect-ratio:1/1.15; max-width:52px; border:1.5px solid var(--border); border-radius:14px; text-align:center; font-family:'Space Grotesk'; font-weight:800; font-size:22px; background:#f8fafc; outline:0; transition:.15s; }
        .otp-box:focus { border-color:var(--brand); background:#fff; box-shadow:0 0 0 4px rgba(255,107,44,.14); }
        .otp-box.filled { border-color:#0f172a; background:#fff; }
        .otp-box.error { border-color:#ef4444; animation:shake .3s; }
        @keyframes shake { 25% { transform:translateX(-4px);} 75% { transform:translateX(4px);} }

        .phone-chip { display:flex; align-items:center; justify-content:space-between; background:#f8fafc; border:1px solid var(--border); border-radius:14px; padding:12px 14px; margin-bottom:16px; }
        .phone-chip strong { font-family:'Space Grotesk'; font-size:16px; letter-spacing:.5px; }
        .verified-chip { display:inline-flex; align-items:center; gap:6px; background:#ecfdf5; color:#047857; border-radius:99px; padding:4px 10px; font-size:12px; font-weight:700; }

        /* Source chips (step 5) */
        .src-grid { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:6px; }
        .src-chip { border:1px solid var(--border); background:#f8fafc; border-radius:14px; padding:10px 12px; font-size:12.5px; font-weight:600; color:#0f172a; display:inline-flex; align-items:center; gap:7px; transition:.15s; cursor:pointer; }
        .src-chip i { color:#64748b; font-size:16px; }
        .src-chip.active { background:rgba(255,107,44,.10); border-color:var(--brand); border-width:1.4px; color:var(--brand); }
        .src-chip.active i { color:var(--brand); }
        .ref-msg { font-size:12px; font-weight:600; margin-top:6px; min-height:18px; }
        .ref-msg.ok { color:#047857; } .ref-msg.bad { color:#dc2626; } .ref-msg.wait { color:#94a3b8; }

        .toast-container { position:fixed; top:16px; right:16px; z-index:9999; display:flex; flex-direction:column; gap:10px; }

        /* Success overlay */
        .done-wrap { text-align:center; padding:10px 0; }
        .done-ic { width:84px; height:84px; border-radius:50%; margin:0 auto 18px; display:grid; place-items:center; color:#fff; font-size:38px; background:linear-gradient(135deg,var(--brand),var(--brand2)); box-shadow:0 18px 40px -10px rgba(255,107,44,.6); }

        @media (max-width:940px) { .reg-wrap { grid-template-columns:1fr; max-width:520px; } .hero-panel { display:none; } }

        /* Mobile: app-like full-screen */
        @media (max-width:767.98px) {
            body { background:#0f172a; }
            .page-shell { padding:0; display:block; }
            .glow { display:none; }
            .reg-wrap { max-width:none; gap:0; }
            .m-brand { display:flex !important; }
            .reg-card { border-radius:30px 30px 0 0; padding:22px 20px calc(28px + env(safe-area-inset-bottom)); min-height:calc(100vh - 150px); box-shadow:none; }
            .pane-title { font-size:24px; }
            .form-control { padding:15px 14px; font-size:16px; }
            .btn-primary, .btn-whatsapp { padding:15px; font-size:15.5px; }
            .toast-container { left:16px; right:16px; top:auto; bottom:calc(20px + env(safe-area-inset-bottom)); }
        }
        .m-brand { display:none; color:#fff; padding:calc(22px + env(safe-area-inset-top)) 22px 22px; align-items:flex-end; gap:14px; min-height:150px;
            background: radial-gradient(circle at 85% 20%, rgba(255,107,44,.35), transparent 40%), radial-gradient(circle at 10% 90%, rgba(139,92,246,.35), transparent 40%); }
        .m-brand .brand-icon { width:50px; height:50px; border-radius:16px; font-size:24px; }
        .m-brand h1 { font-family:'Space Grotesk'; font-weight:800; font-size:24px; margin:4px 0 0; line-height:1.1; }
        .m-brand p { margin:4px 0 0; font-size:12.5px; color:rgba(255,255,255,.62); }
    </style>
</head>
<body>
    <div class="glow one"></div>
    <div class="glow two"></div>
    <div id="toastContainer" class="toast-container"></div>

    <main class="page-shell">
        <div class="reg-wrap">
            {{-- Mobile header --}}
            <div class="m-brand">
                <div class="brand-icon"><i class="bi bi-fire"></i></div>
                <div>
                    <div style="font-size:11px;font-weight:700;letter-spacing:1.2px;color:rgba(255,255,255,.55);">CREATE GYM ACCOUNT</div>
                    <h1><span style="color:#ffb178;">Gym</span>XBook</h1>
                    <p>7-day free trial · No card needed</p>
                </div>
            </div>

            {{-- Desktop hero --}}
            <section class="hero-panel">
                <div class="brand-mark">
                    <div class="brand-icon"><i class="bi bi-fire"></i></div>
                    <div>
                        <div class="brand-name"><span style="color:#ffb178;">Gym</span>XBook</div>
                        <div style="font-size:11px;color:rgba(255,255,255,.56);font-weight:700;letter-spacing:1px;">GYM OWNER WEB PANEL</div>
                    </div>
                </div>
                <h1 class="hero-title">Set up your gym in 2 minutes.</h1>
                <p class="hero-subtitle">Create your gym owner account, verify your WhatsApp number and start managing members, fees and attendance — on web and in the GymXBook app with the same login.</p>
                <div class="feature-grid">
                    <div class="feature-card"><i class="bi bi-gift"></i><strong>7-day free trial</strong><span>Full access, no card needed.</span></div>
                    <div class="feature-card"><i class="bi bi-whatsapp"></i><strong>WhatsApp verified</strong><span>OTP on your number.</span></div>
                    <div class="feature-card"><i class="bi bi-phone"></i><strong>Web + App</strong><span>Same account everywhere.</span></div>
                    <div class="feature-card"><i class="bi bi-people"></i><strong>Refer &amp; Earn</strong><span>Have a code? Add it at the end.</span></div>
                </div>
            </section>

            <section class="reg-card">
                <div class="topbar" id="topbar">
                    <button type="button" class="back-btn" id="backBtn" aria-label="Back"><i class="bi bi-arrow-left"></i></button>
                    <div class="progress-dots" id="dots"><span></span><span></span><span></span><span></span><span></span></div>
                    <div class="step-count" id="stepCount">1 / 5</div>
                </div>

                {{-- Step 1: Gym name --}}
                <div class="pane active" id="pane-gym">
                    <div class="pane-title">What's your gym called?</div>
                    <div class="pane-subtitle">This name appears on invoices, WhatsApp messages and your member app.</div>
                    <form id="gymForm" novalidate>
                        <label class="form-label">Gym / Business name</label>
                        <div class="input-group mb-3">
                            <span class="input-group-text"><i class="bi bi-shop"></i></span>
                            <input type="text" id="gymName" class="form-control" placeholder="e.g. Nexa Fitness" autocomplete="organization" maxlength="100" required autofocus>
                        </div>
                        <button type="submit" class="btn btn-primary w-100" id="gymBtn" disabled>Continue <i class="bi bi-arrow-right ms-1"></i></button>
                    </form>
                    <div class="text-center mt-4" style="font-size:13px;color:#64748b;">Already have an account? <a href="{{ route('panel.login') }}" style="color:var(--brand);font-weight:700;text-decoration:none;">Login</a></div>
                </div>

                {{-- Step 2: Phone --}}
                <div class="pane" id="pane-phone">
                    <div class="pane-title">Your WhatsApp number</div>
                    <div class="pane-subtitle">We'll send a 6-digit OTP on WhatsApp to verify it. This becomes your login number.</div>
                    <form id="phoneForm" novalidate>
                        <label class="form-label">Mobile number</label>
                        <div class="input-group mb-2">
                            <span class="input-group-text">🇮🇳 +91</span>
                            <input type="tel" id="phoneInput" class="form-control" placeholder="10-digit number" maxlength="10" inputmode="numeric" autocomplete="tel-national" required>
                        </div>
                        <div class="mb-3" id="verifiedTag" style="display:none;"><span class="verified-chip"><i class="bi bi-patch-check-fill"></i> Verified</span></div>
                        <button type="submit" class="btn btn-whatsapp w-100" id="phoneBtn"><i class="bi bi-whatsapp me-2"></i><span>Send OTP on WhatsApp</span></button>
                    </form>
                </div>

                {{-- Step 3: OTP --}}
                <div class="pane" id="pane-otp">
                    <div class="pane-title">Enter the OTP</div>
                    <div class="pane-subtitle">Sent on WhatsApp to your number.</div>
                    <div class="phone-chip">
                        <div><div style="font-size:11px;color:#94a3b8;font-weight:700;">WHATSAPP NUMBER</div><strong id="otpPhone">+91 ••••• •••••</strong></div>
                        <button type="button" class="link-btn" onclick="goStep('phone')">Change</button>
                    </div>
                    <label class="form-label">One-time password</label>
                    <div class="otp-row mb-3" id="otpRow">
                        @for ($i = 0; $i < 6; $i++)
                            <input type="tel" class="otp-box" maxlength="1" inputmode="numeric" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" data-i="{{ $i }}">
                        @endfor
                    </div>
                    <button type="button" class="btn btn-primary w-100" id="verifyBtn" disabled><i class="bi bi-patch-check me-2"></i>Verify</button>
                    <div class="text-center mt-3" style="font-size:13px;color:#64748b;">
                        Didn't get it? <button type="button" class="link-btn" id="resendBtn" disabled>Resend in <span id="resendTimer">30</span>s</button>
                    </div>
                </div>

                {{-- Step 4: Owner --}}
                <div class="pane" id="pane-owner">
                    <div class="pane-title">About you</div>
                    <div class="pane-subtitle">Owner details and a password for login.</div>
                    <form id="ownerForm" novalidate>
                        <label class="form-label">Your full name</label>
                        <div class="input-group mb-3">
                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                            <input type="text" id="ownerName" class="form-control" placeholder="Owner name" autocomplete="name" maxlength="100" required>
                        </div>
                        <label class="form-label">Address</label>
                        <div class="input-group mb-3">
                            <span class="input-group-text"><i class="bi bi-geo-alt"></i></span>
                            <input type="text" id="address" class="form-control" placeholder="Gym address (optional)" autocomplete="street-address" maxlength="200">
                        </div>
                        <label class="form-label">City</label>
                        <div class="input-group mb-3">
                            <span class="input-group-text"><i class="bi bi-buildings"></i></span>
                            <input type="text" id="city" class="form-control" placeholder="City (optional)" autocomplete="address-level2" maxlength="80">
                        </div>
                        <label class="form-label">Create password</label>
                        <div class="input-group mb-1">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" id="password" class="form-control" placeholder="Minimum 6 characters" autocomplete="new-password" required>
                            <button type="button" class="btn btn-light border" style="border-radius:0 14px 14px 0;border-color:var(--border);" onclick="const p=document.getElementById('password');p.type=p.type==='password'?'text':'password';this.firstElementChild.className=p.type==='password'?'bi bi-eye':'bi bi-eye-slash'"><i class="bi bi-eye"></i></button>
                        </div>
                        <div class="hint mb-3">You'll use your phone number + this password to login (or WhatsApp OTP).</div>
                        <button type="submit" class="btn btn-primary w-100">Continue <i class="bi bi-arrow-right ms-1"></i></button>
                    </form>
                </div>

                {{-- Step 5: Source + referral --}}
                <div class="pane" id="pane-source">
                    <div class="pane-title">One last thing</div>
                    <div class="pane-subtitle">How did you find GymXBook? This helps us reach more gym owners.</div>
                    <div class="src-grid" id="srcGrid">
                        <button type="button" class="src-chip" data-src="google_search"><i class="bi bi-google"></i>Google Search</button>
                        <button type="button" class="src-chip" data-src="play_store"><i class="bi bi-google-play"></i>Google Play Store</button>
                        <button type="button" class="src-chip" data-src="social_media"><i class="bi bi-instagram"></i>Instagram / Facebook</button>
                        <button type="button" class="src-chip" data-src="youtube"><i class="bi bi-youtube"></i>YouTube</button>
                        <button type="button" class="src-chip" data-src="chatgpt_ai"><i class="bi bi-stars"></i>ChatGPT / AI</button>
                        <button type="button" class="src-chip" data-src="referral"><i class="bi bi-people"></i>Friend / Gym Owner Referral</button>
                        <button type="button" class="src-chip" data-src="sales_team"><i class="bi bi-headset"></i>GymXBook Team / Sales Person</button>
                        <button type="button" class="src-chip" data-src="other"><i class="bi bi-three-dots"></i>Other</button>
                    </div>

                    <div id="detailWrap" class="mt-3" style="display:none;">
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-pencil"></i></span>
                            <input type="text" id="sourceDetail" class="form-control" placeholder="Tell us more (optional)" maxlength="150">
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label" id="refLabel">Referral code (optional)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-gift"></i></span>
                            <input type="text" id="refCode" class="form-control text-uppercase" placeholder="e.g. GXB7K2QX" maxlength="12" autocapitalize="characters" autocomplete="off" style="letter-spacing:1.5px;font-family:'Space Grotesk';font-weight:700;" value="{{ $refCode ?? '' }}">
                        </div>
                        <div class="ref-msg" id="refMsg"></div>
                    </div>

                    <button type="button" class="btn btn-primary w-100 mt-3" id="registerBtn"><i class="bi bi-rocket-takeoff me-2"></i>Create my gym account</button>
                </div>

                {{-- Done --}}
                <div class="pane" id="pane-done">
                    <div class="done-wrap">
                        <div class="done-ic"><i class="bi bi-check-lg" id="doneIcon"></i></div>
                        <div class="pane-title" id="doneTitle">Your gym is ready! 🎉</div>
                        <div class="pane-subtitle" id="doneText">Taking you to your dashboard…</div>
                        <a href="{{ url('/panel') }}" class="btn btn-primary w-100" id="doneBtn">Open dashboard <i class="bi bi-arrow-right ms-1"></i></a>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <script>
        const CSRF = document.querySelector('meta[name="csrf-token"]').content;
        const $ = (id) => document.getElementById(id);
        const fmtPhone = (p) => `+91 ${p.slice(0, 5)} ${p.slice(5)}`;
        const buzz = () => { try { navigator.vibrate && navigator.vibrate(30); } catch (_) {} };

        function showToast(msg, type = 'danger') {
            const el = document.createElement('div');
            el.className = `alert alert-${type} shadow mb-0 py-2 px-3`;
            el.style.cssText = 'border-radius:14px;font-size:13.5px;font-weight:600;animation:fadeUp .2s ease';
            el.innerHTML = `<i class="bi ${type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill'} me-2"></i>${msg}`;
            $('toastContainer').appendChild(el);
            setTimeout(() => el.remove(), 3500);
        }
        async function postJson(url, obj) {
            const fd = new FormData();
            Object.entries(obj).forEach(([k, v]) => { if (v !== undefined && v !== null) fd.append(k, v); });
            const res = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: fd });
            let data = {}; try { data = await res.json(); } catch (_) {}
            if (data.message && !data.error && !res.ok) data.error = data.message; // Laravel validation shape
            return { ok: res.ok && data.success, data };
        }
        function busy(btn, on, html) { btn.disabled = on; if (on) { btn.dataset.html = btn.innerHTML; btn.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span>${html || 'Please wait…'}`; } else if (btn.dataset.html) btn.innerHTML = btn.dataset.html; }

        // ── State (same as app) ─────────────────────────────────
        const state = { phone: '', verified: false, verifiedPhone: '', source: null, refValid: null, refMsg: '' };
        const steps = ['gym', 'phone', 'otp', 'owner', 'source'];
        let current = 'gym';

        window.goStep = function (name) {
            current = name;
            ['gym', 'phone', 'otp', 'owner', 'source', 'done'].forEach(p => $('pane-' + p).classList.toggle('active', p === name));
            const idx = steps.indexOf(name);
            $('topbar').style.display = name === 'done' ? 'none' : '';
            if (idx >= 0) {
                $('dots').querySelectorAll('span').forEach((d, i) => d.classList.toggle('done', i <= idx));
                $('stepCount').textContent = `${idx + 1} / 5`;
            }
            const focus = { gym: 'gymName', phone: 'phoneInput', owner: 'ownerName' }[name];
            if (focus) setTimeout(() => $(focus).focus(), 60);
            if (name === 'otp') setTimeout(() => document.querySelector('.otp-box').focus(), 60);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        };
        $('backBtn').addEventListener('click', () => {
            const back = { gym: null, phone: 'gym', otp: 'phone', owner: 'phone', source: 'owner' }[current];
            if (back === null) { window.location.href = '{{ route('panel.login') }}'; return; }
            goStep(back);
        });

        // Step 1 ─ gym name
        $('gymName').addEventListener('input', () => { $('gymBtn').disabled = !$('gymName').value.trim(); });
        $('gymForm').addEventListener('submit', (e) => { e.preventDefault(); if (!$('gymName').value.trim()) return; goStep('phone'); });

        // Step 2 ─ phone → OTP
        const phoneOk = (v) => /^[6-9]\d{9}$/.test(v);
        $('phoneInput').addEventListener('input', (e) => {
            e.target.value = e.target.value.replace(/\D/g, '').slice(0, 10);
            const isVerified = state.verified && state.verifiedPhone === e.target.value;
            $('verifiedTag').style.display = isVerified ? '' : 'none';
            $('phoneBtn').querySelector('span').textContent = isVerified ? 'Continue' : 'Send OTP on WhatsApp';
        });
        $('phoneForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const v = $('phoneInput').value;
            if (!phoneOk(v)) { showToast('Enter a valid 10-digit mobile number'); $('phoneInput').focus(); return; }
            state.phone = v;
            if (state.verified && state.verifiedPhone === v) { goStep('owner'); return; }
            await sendOtp($('phoneBtn'));
        });

        let resendIv = null;
        function startResend() {
            let s = 30; $('resendBtn').disabled = true; $('resendBtn').innerHTML = `Resend in <span id="resendTimer">${s}</span>s`;
            clearInterval(resendIv);
            resendIv = setInterval(() => { s--; const t = $('resendTimer'); if (t) t.textContent = s; if (s <= 0) { clearInterval(resendIv); $('resendBtn').disabled = false; $('resendBtn').textContent = 'Resend OTP'; } }, 1000);
        }
        async function sendOtp(btn) {
            busy(btn, true, 'Sending…');
            try {
                const { ok, data } = await postJson('{{ route('panel.register.otp.send') }}', { phone: state.phone });
                if (!ok) { showToast(data.error || 'Could not send OTP'); return; }
                $('otpPhone').textContent = fmtPhone(state.phone);
                clearOtp(); goStep('otp'); startResend();
                showToast('OTP sent on WhatsApp', 'success');
            } catch (_) { showToast('Network error. Try again.'); }
            finally { busy(btn, false); }
        }
        $('resendBtn').addEventListener('click', () => sendOtp($('resendBtn')));

        // Step 3 ─ OTP boxes
        const boxes = [...document.querySelectorAll('.otp-box')];
        const otpVal = () => boxes.map(b => b.value).join('');
        function clearOtp() { boxes.forEach(b => { b.value = ''; b.classList.remove('filled', 'error'); }); $('verifyBtn').disabled = true; }
        function syncOtp() { boxes.forEach(b => b.classList.toggle('filled', !!b.value)); const full = otpVal().length === 6; $('verifyBtn').disabled = !full; if (full) verifyOtp(); }
        boxes.forEach((b, i) => {
            b.addEventListener('input', (e) => {
                const digits = e.target.value.replace(/\D/g, '');
                if (digits.length > 1) { digits.split('').slice(0, 6 - i).forEach((d, k) => boxes[i + k].value = d); boxes[Math.min(i + digits.length, 5)].focus(); }
                else { e.target.value = digits; if (digits && i < 5) boxes[i + 1].focus(); }
                boxes.forEach(x => x.classList.remove('error')); syncOtp();
            });
            b.addEventListener('keydown', (e) => { if (e.key === 'Backspace' && !b.value && i > 0) { boxes[i - 1].value = ''; boxes[i - 1].focus(); syncOtp(); } });
            b.addEventListener('focus', () => b.select());
        });
        $('otpRow').addEventListener('paste', (e) => { const t = (e.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6); if (t) { e.preventDefault(); boxes.forEach((x, k) => x.value = t[k] || ''); boxes[Math.min(t.length, 5)].focus(); syncOtp(); } });

        let verifying = false;
        async function verifyOtp() {
            if (verifying) return;
            const code = otpVal(); if (code.length !== 6) return;
            verifying = true; busy($('verifyBtn'), true, 'Verifying…');
            try {
                const { ok, data } = await postJson('{{ route('panel.register.otp.verify') }}', { phone: state.phone, otp: code });
                if (!ok) { buzz(); boxes.forEach(x => x.classList.add('error')); showToast(data.error || 'Invalid OTP'); setTimeout(() => { clearOtp(); boxes[0].focus(); }, 500); return; }
                state.verified = true; state.verifiedPhone = state.phone;
                $('verifiedTag').style.display = ''; $('phoneBtn').querySelector('span').textContent = 'Continue';
                showToast('Phone verified', 'success');
                goStep('owner');
            } catch (_) { showToast('Network error. Try again.'); }
            finally { verifying = false; busy($('verifyBtn'), false); $('verifyBtn').disabled = otpVal().length !== 6; }
        }
        $('verifyBtn').addEventListener('click', verifyOtp);

        // Step 4 ─ owner
        $('ownerForm').addEventListener('submit', (e) => {
            e.preventDefault();
            if (!$('ownerName').value.trim()) { showToast('Enter your name'); $('ownerName').focus(); return; }
            if ($('password').value.trim().length < 6) { showToast('Password must be at least 6 characters'); $('password').focus(); return; }
            goStep('source');
        });

        // Step 5 ─ source + referral
        function setSource(src) {
            state.source = src;
            document.querySelectorAll('.src-chip').forEach(c => c.classList.toggle('active', c.dataset.src === src));
            const needDetail = src === 'sales_team' || src === 'other';
            $('detailWrap').style.display = needDetail ? '' : 'none';
            $('sourceDetail').placeholder = src === 'sales_team' ? 'Sales person name or code (optional)' : 'Tell us more (optional)';
            $('refLabel').textContent = src === 'referral' ? 'Referral code from the gym owner' : 'Referral code (optional)';
        }
        document.querySelectorAll('.src-chip').forEach(c => c.addEventListener('click', () => setSource(c.dataset.src)));

        let refTimer = null;
        function setRefMsg(cls, msg) { const m = $('refMsg'); m.className = 'ref-msg ' + cls; m.textContent = msg; }
        $('refCode').addEventListener('input', (e) => {
            e.target.value = e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 12);
            clearTimeout(refTimer);
            const code = e.target.value;
            state.refValid = null;
            if (!code) { setRefMsg('', ''); return; }
            if (code.length < 6) { setRefMsg('wait', 'Keep typing…'); return; }
            setRefMsg('wait', 'Checking code…');
            refTimer = setTimeout(() => checkRef(code), 450);
        });
        async function checkRef(code) {
            try {
                const { ok, data } = await postJson('{{ route('panel.register.referral.validate') }}', { code, phone: state.phone || undefined });
                if ($('refCode').value !== code) return;
                if (ok) {
                    state.refValid = true;
                    const who = data.referrer_name || ''; const bonus = data.bonus_days;
                    setRefMsg('ok', who ? `Referred by ${who}${bonus && String(bonus) !== '0' ? ` · you get +${bonus} bonus days` : ''}` : 'Valid code');
                    if (!state.source) setSource('referral');
                } else { state.refValid = false; setRefMsg('bad', data.error || 'Invalid referral code'); }
            } catch (_) { state.refValid = null; setRefMsg('', ''); }
        }

        $('registerBtn').addEventListener('click', async () => {
            if (!(state.verified && state.verifiedPhone === state.phone)) { showToast('Please verify your phone number first'); goStep('phone'); return; }
            if (!state.source) { showToast('Select how you discovered GymXBook'); return; }
            const ref = $('refCode').value.trim();
            if (state.source === 'referral' && !ref) { showToast('Enter the referral code you received from the gym owner'); $('refCode').focus(); return; }
            if (ref && state.refValid === false) { showToast('Invalid referral code'); return; }

            const btn = $('registerBtn'); busy(btn, true, 'Creating your gym…');
            try {
                const { ok, data } = await postJson('{{ route('panel.register.submit') }}', {
                    business_name: $('gymName').value.trim(),
                    name: $('ownerName').value.trim(),
                    phone_number: state.phone,
                    password: $('password').value.trim(),
                    address: $('address').value.trim(),
                    city: $('city').value.trim(),
                    acquisition_source: state.source,
                    acquisition_detail: $('sourceDetail').value.trim(),
                    referral_code: ref || undefined,
                });
                if (!ok) { buzz(); showToast(data.error || 'Could not create account'); return; }
                const redirect = data.redirect || '{{ url('/panel') }}';
                $('doneBtn').href = redirect;
                if (data.referral && data.referral.referrer_name) {
                    const bonus = String(data.referral.bonus_days || 0);
                    $('doneIcon').className = 'bi bi-gift-fill';
                    $('doneTitle').textContent = 'Welcome gift unlocked 🎉';
                    $('doneText').textContent = bonus !== '0'
                        ? `Thanks to ${data.referral.referrer_name}, you get +${bonus} extra days FREE on your first plan. It's added automatically when you activate.`
                        : `Your account is linked to ${data.referral.referrer_name}'s referral.`;
                    $('doneBtn').innerHTML = 'Let\'s go <i class="bi bi-arrow-right ms-1"></i>';
                    goStep('done');
                } else {
                    goStep('done');
                    setTimeout(() => { window.location.href = redirect; }, 1200);
                }
            } catch (_) { showToast('Network error. Try again.'); }
            finally { busy(btn, false); }
        });

        // Pre-filled referral code from /panel/register?ref=CODE
        (function () {
            const pre = $('refCode').value.trim();
            if (pre) { setSource('referral'); checkRef(pre); }
        })();
    </script>
</body>
</html>
