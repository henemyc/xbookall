<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f172a">
    <title>Gym Owner Login - GymXBook</title>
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
        .login-wrap { width:100%; max-width:1040px; display:grid; grid-template-columns:1.05fr .95fr; gap:22px; align-items:stretch; }

        /* Hero (desktop) */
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

        /* Card */
        .login-card { background:#fff; border-radius:34px; padding:30px; box-shadow:0 30px 80px rgba(2,6,23,.45); display:flex; flex-direction:column; }
        .login-tabs { display:flex; gap:6px; background:#f1f5f9; border-radius:16px; padding:5px; margin-bottom:22px; }
        .login-tab { flex:1; border:0; background:transparent; border-radius:12px; padding:10px 6px; font-weight:700; font-size:13px; color:#64748b; transition:.15s; }
        .login-tab.active { background:#fff; color:#0f172a; box-shadow:0 4px 14px rgba(15,23,42,.08); }
        .login-pane { display:none; }
        .login-pane.active { display:block; animation:fadeUp .25s ease; }
        @keyframes fadeUp { from { opacity:0; transform:translateY(8px);} to { opacity:1; transform:none; } }
        .pane-title { font-family:'Space Grotesk'; font-weight:800; font-size:22px; }
        .pane-subtitle { color:var(--muted); font-size:13.5px; margin-bottom:18px; }
        .form-label { font-size:12.5px; font-weight:700; color:#334155; margin-bottom:6px; }
        .input-group-text { background:#f8fafc; border-color:var(--border); border-radius:14px 0 0 14px; color:#64748b; }
        .form-control { border-color:var(--border); border-radius:0 14px 14px 0; padding:13px 14px; font-size:15px; }
        .form-control:focus { border-color:var(--brand); box-shadow:0 0 0 4px rgba(255,107,44,.14); }
        .btn-primary { background:linear-gradient(135deg,var(--brand),var(--brand2)); border:0; border-radius:14px; padding:14px; font-weight:800; font-size:15px; box-shadow:0 14px 30px -10px rgba(255,107,44,.6); }
        .btn-primary:disabled { opacity:.7; }
        .btn-soft { background:#f1f5f9; color:#0f172a; border:0; border-radius:14px; padding:13px; font-weight:700; font-size:14px; }
        .btn-whatsapp { background:linear-gradient(135deg,#25D366,#128C7E); border:0; border-radius:14px; padding:14px; font-weight:800; font-size:15px; color:#fff; box-shadow:0 14px 30px -10px rgba(37,211,102,.55); }
        .link-btn { background:none; border:0; color:var(--brand); font-weight:700; font-size:13px; padding:0; }
        .divider { display:flex; align-items:center; gap:10px; color:#94a3b8; font-size:12px; font-weight:600; margin:16px 0; }
        .divider::before, .divider::after { content:''; flex:1; height:1px; background:#e2e8f0; }

        /* OTP boxes */
        .otp-row { display:flex; gap:8px; justify-content:space-between; }
        .otp-box { width:100%; aspect-ratio:1/1.15; max-width:52px; border:1.5px solid var(--border); border-radius:14px; text-align:center; font-family:'Space Grotesk'; font-weight:800; font-size:22px; background:#f8fafc; outline:0; transition:.15s; }
        .otp-box:focus { border-color:var(--brand); background:#fff; box-shadow:0 0 0 4px rgba(255,107,44,.14); }
        .otp-box.filled { border-color:#0f172a; background:#fff; }
        .otp-box.error { border-color:#ef4444; animation:shake .3s; }
        @keyframes shake { 25% { transform:translateX(-4px);} 75% { transform:translateX(4px);} }

        /* QR (desktop only) */
        .qr-frame { width:250px; min-height:250px; margin:8px auto 10px; border-radius:24px; background:#fff; border:1px solid var(--border); display:grid; place-items:center; position:relative; padding:12px; box-shadow:0 18px 40px rgba(15,23,42,.08); }
        .qr-status { text-align:center; font-size:12.5px; color:var(--muted); font-weight:600; min-height:20px; }
        .steps { display:grid; gap:8px; margin-top:16px; }
        .step { display:flex; gap:10px; align-items:center; font-size:13px; color:#334155; }
        .step-num { width:24px; height:24px; border-radius:8px; background:#fff3ec; color:var(--brand); font-weight:800; font-size:12px; display:grid; place-items:center; flex-shrink:0; }

        /* Phone step (mobile) */
        .phone-chip { display:flex; align-items:center; justify-content:space-between; background:#f8fafc; border:1px solid var(--border); border-radius:14px; padding:12px 14px; margin-bottom:16px; }
        .phone-chip strong { font-family:'Space Grotesk'; font-size:16px; letter-spacing:.5px; }
        .toast-container { position:fixed; top:16px; right:16px; z-index:9999; display:flex; flex-direction:column; gap:10px; }
        .user-greet { display:flex; align-items:center; gap:10px; margin-bottom:14px; }
        .user-greet .av { width:38px; height:38px; border-radius:12px; background:linear-gradient(135deg,var(--brand),var(--brand2)); color:#fff; display:grid; place-items:center; font-weight:800; }

        @media (max-width:940px) { .login-wrap { grid-template-columns:1fr; max-width:520px; } .hero-panel { display:none; } }

        /* ── Mobile: app-like full-screen ───────────────────────── */
        @media (max-width:767.98px) {
            body { background:#0f172a; }
            .page-shell { padding:0; display:block; }
            .glow { display:none; }
            .login-wrap { max-width:none; gap:0; }
            .m-brand { display:flex !important; }
            .login-card { border-radius:30px 30px 0 0; padding:26px 20px calc(28px + env(safe-area-inset-bottom)); min-height:calc(100vh - 190px); box-shadow:none; }
            .login-tabs { display:none; }                 /* no QR / tabs on phone */
            .pane-title { font-size:24px; }
            .form-control { padding:15px 14px; font-size:16px; }  /* 16px prevents iOS zoom */
            .btn-primary, .btn-whatsapp, .btn-soft { padding:15px; font-size:15.5px; }
            .toast-container { left:16px; right:16px; top:auto; bottom:calc(20px + env(safe-area-inset-bottom)); }
        }
        .m-brand { display:none; color:#fff; padding:calc(26px + env(safe-area-inset-top)) 22px 26px; align-items:flex-end; gap:14px; min-height:190px;
            background: radial-gradient(circle at 85% 20%, rgba(255,107,44,.35), transparent 40%), radial-gradient(circle at 10% 90%, rgba(139,92,246,.35), transparent 40%); }
        .m-brand .brand-icon { width:54px; height:54px; border-radius:18px; font-size:26px; }
        .m-brand h1 { font-family:'Space Grotesk'; font-weight:800; font-size:26px; margin:6px 0 0; line-height:1.1; }
        .m-brand p { margin:4px 0 0; font-size:12.5px; color:rgba(255,255,255,.62); }
    </style>
</head>
<body>
    <div class="glow one"></div>
    <div class="glow two"></div>
    <div id="toastContainer" class="toast-container"></div>

    <main class="page-shell">
        <div class="login-wrap">
            {{-- Mobile header --}}
            <div class="m-brand">
                <div class="brand-icon"><i class="bi bi-fire"></i></div>
                <div>
                    <div style="font-size:11px;font-weight:700;letter-spacing:1.2px;color:rgba(255,255,255,.55);">GYM OWNER PANEL</div>
                    <h1><span style="color:#ffb178;">Gym</span>XBook</h1>
                    <p>Manage your gym from anywhere.</p>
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
                <h1 class="hero-title">Login to your gym panel securely.</h1>
                <p class="hero-subtitle">Scan the QR with your logged-in GymXBook app (like WhatsApp Web), or sign in with WhatsApp OTP or password.</p>
                <div class="feature-grid">
                    <div class="feature-card"><i class="bi bi-qr-code-scan"></i><strong>QR Web Login</strong><span>One scan from app to PC.</span></div>
                    <div class="feature-card"><i class="bi bi-whatsapp"></i><strong>WhatsApp OTP</strong><span>No password needed.</span></div>
                    <div class="feature-card"><i class="bi bi-shield-check"></i><strong>Secure Session</strong><span>Short-lived tokens.</span></div>
                    <div class="feature-card"><i class="bi bi-speedometer2"></i><strong>Instant Access</strong><span>Auto login after approval.</span></div>
                </div>
            </section>

            <section class="login-card">
                <div class="login-tabs">
                    <button type="button" class="login-tab" data-login-tab="qr"><i class="bi bi-qr-code-scan me-1"></i> App QR</button>
                    <button type="button" class="login-tab active" data-login-tab="phone"><i class="bi bi-phone me-1"></i> Phone</button>
                </div>

                {{-- QR pane (desktop) --}}
                <div class="login-pane" id="qrPane">
                    <div class="pane-title">Scan to login</div>
                    <div class="pane-subtitle">Open GymXBook app and approve this web login.</div>
                    <div id="qrBox" class="qr-frame"><div class="text-muted small">Loading QR...</div></div>
                    <div id="qrStatus" class="qr-status">Generating secure QR...</div>
                    <div class="steps">
                        <div class="step"><div class="step-num">1</div><div>Open GymXBook app</div></div>
                        <div class="step"><div class="step-num">2</div><div>Go to Settings → Web Login</div></div>
                        <div class="step"><div class="step-num">3</div><div>Scan this QR code</div></div>
                    </div>
                </div>

                {{-- Step 1: phone --}}
                <div class="login-pane active" id="phonePane">
                    <div class="pane-title">Welcome back 👋</div>
                    <div class="pane-subtitle">Enter your registered mobile number to continue.</div>
                    <form id="phoneForm" novalidate>
                        <label class="form-label">Mobile number</label>
                        <div class="input-group mb-3">
                            <span class="input-group-text">🇮🇳 +91</span>
                            <input type="tel" id="phoneInput" class="form-control" placeholder="10-digit number" value="{{ old('email') }}" maxlength="10" inputmode="numeric" autocomplete="tel-national" pattern="[0-9]{10}" required autofocus>
                        </div>
                        <button type="submit" class="btn btn-primary w-100" id="phoneContinue">Continue <i class="bi bi-arrow-right ms-1"></i></button>
                    </form>
                    <div class="text-center mt-4" style="font-size:12px;color:#94a3b8;"><i class="bi bi-shield-lock me-1"></i>Secure login · OTP via WhatsApp or password</div>
                </div>

                {{-- Step 2: choose method --}}
                <div class="login-pane" id="methodPane">
                    <button type="button" class="link-btn mb-3" onclick="goStep('phone')"><i class="bi bi-arrow-left me-1"></i>Change number</button>
                    <div class="pane-title">How do you want to sign in?</div>
                    <div class="pane-subtitle">Logging in as <strong id="methodPhone">+91 ••••• •••••</strong></div>

                    <button type="button" class="btn btn-whatsapp w-100 mb-2" id="sendOtpBtn"><i class="bi bi-whatsapp me-2"></i>Get OTP on WhatsApp</button>
                    <div class="divider">or use password</div>

                    <form id="loginForm" method="POST" action="{{ route('panel.login') }}" novalidate>
                        @csrf
                        <input type="hidden" name="email" id="email">
                        <div class="input-group mb-3">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" name="password" id="password" class="form-control" placeholder="Password" autocomplete="current-password" required>
                            <button type="button" class="btn btn-light border" style="border-radius:0 14px 14px 0;border-color:var(--border);" onclick="const p=document.getElementById('password');p.type=p.type==='password'?'text':'password';this.firstElementChild.className=p.type==='password'?'bi bi-eye':'bi bi-eye-slash'"><i class="bi bi-eye"></i></button>
                        </div>
                        <button type="submit" class="btn btn-soft w-100" id="loginBtn"><i class="bi bi-box-arrow-in-right me-2"></i><span>Sign in with password</span></button>
                    </form>
                </div>

                {{-- Step 3: OTP --}}
                <div class="login-pane" id="otpPane">
                    <button type="button" class="link-btn mb-3" onclick="goStep('method')"><i class="bi bi-arrow-left me-1"></i>Back</button>
                    <div class="pane-title">Enter OTP</div>
                    <div class="pane-subtitle">Sent on WhatsApp to <strong id="otpPhone">+91 ••••••</strong>. Valid for 10 minutes.</div>
                    <div class="otp-row mb-3" id="otpRow">
                        @for($i = 0; $i < 6; $i++)
                            <input type="tel" class="otp-box" maxlength="1" inputmode="numeric" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" data-i="{{ $i }}">
                        @endfor
                    </div>
                    <button type="button" class="btn btn-primary w-100" id="verifyOtpBtn" disabled><i class="bi bi-shield-check me-2"></i>Verify &amp; Login</button>
                    <div class="text-center mt-3" style="font-size:13px;color:#64748b;">
                        <span id="resendWrap">Resend OTP in <strong id="resendTimer">30</strong>s</span>
                        <button type="button" class="link-btn" id="resendBtn" style="display:none;"><i class="bi bi-arrow-repeat me-1"></i>Resend OTP</button>
                    </div>
                </div>

                <div class="text-center mt-4" style="font-size:13.5px;color:#64748b;">
                    New gym? <a href="{{ route('panel.register') }}" style="color:var(--brand);font-weight:800;text-decoration:none;">Register your business</a>
                </div>
            </section>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <script>
        const CSRF = document.querySelector('meta[name="csrf-token"]').content;
        const isMobile = () => window.matchMedia('(max-width: 767.98px)').matches;
        const $ = (id) => document.getElementById(id);
        let phone = '';

        function showToast(message, type = 'error') {
            const bg = type === 'error' ? 'linear-gradient(135deg,#ff4d4f,#d4380d)' : 'linear-gradient(135deg,#16c784,#0d9c5f)';
            const t = document.createElement('div');
            t.style.cssText = `background:${bg};color:#fff;border-radius:14px;padding:14px 18px;box-shadow:0 18px 42px rgba(0,0,0,.25);display:flex;align-items:center;gap:10px;font-size:14px;font-weight:600;`;
            t.innerHTML = `<span style="font-size:18px;">${type === 'error' ? '✕' : '✓'}</span><span style="flex:1;">${message}</span>`;
            $('toastContainer').appendChild(t); setTimeout(() => t.remove(), 4500);
            if (navigator.vibrate && type === 'error') navigator.vibrate(30);
        }
        async function postJson(url, body) {
            const res = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body });
            let data = {}; try { data = await res.json(); } catch (_) {}
            return { ok: res.ok && data.success, data };
        }
        function busy(btn, on, html) { btn.disabled = on; if (on) { btn.dataset.html = btn.innerHTML; btn.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span>${html || 'Please wait…'}`; } else if (btn.dataset.html) btn.innerHTML = btn.dataset.html; }
        const fmtPhone = (p) => `+91 ${p.slice(0, 5)} ${p.slice(5)}`;

        // ── Steps ───────────────────────────────────────────────
        const panes = ['qr', 'phone', 'method', 'otp'];
        window.goStep = function (name) {
            panes.forEach(p => $(p + 'Pane').classList.toggle('active', p === name));
            document.querySelectorAll('[data-login-tab]').forEach(b => b.classList.toggle('active', (name === 'qr') === (b.dataset.loginTab === 'qr')));
            if (name === 'qr') loadQrLogin(); else stopQrTimers();
            if (name === 'phone') setTimeout(() => $('phoneInput').focus(), 50);
            if (name === 'method') setTimeout(() => $('password').focus(), 350);
            if (name === 'otp') setTimeout(() => document.querySelector('.otp-box').focus(), 50);
        };
        document.querySelectorAll('[data-login-tab]').forEach(btn => btn.addEventListener('click', () => goStep(btn.dataset.loginTab === 'qr' ? 'qr' : 'phone')));

        // Step 1 → 2
        $('phoneInput').addEventListener('input', (e) => { e.target.value = e.target.value.replace(/\D/g, '').slice(0, 10); });
        $('phoneForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const v = $('phoneInput').value;
            if (!/^[6-9]\d{9}$/.test(v)) { showToast('Enter a valid 10-digit mobile number'); $('phoneInput').focus(); return; }
            phone = v; $('email').value = v; $('methodPhone').textContent = fmtPhone(v); $('otpPhone').textContent = fmtPhone(v);
            goStep('method');
        });

        // Password login (AJAX, same as before)
        $('loginForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            if (!$('password').value) { showToast('Enter your password'); return; }
            busy($('loginBtn'), true, 'Signing in…');
            try {
                const { ok, data } = await postJson('{{ route('panel.login') }}', new FormData(this));
                if (ok) { window.location.href = data.redirect || '/panel'; return; }
                busy($('loginBtn'), false); showToast(data.error || 'Invalid phone or password.');
            } catch (_) { busy($('loginBtn'), false); showToast('Network error. Please check your connection.'); }
        });

        // OTP send / resend
        let resendTimer = null;
        function startResend(sec = 30) {
            $('resendWrap').style.display = ''; $('resendBtn').style.display = 'none'; $('resendTimer').textContent = sec;
            clearInterval(resendTimer);
            resendTimer = setInterval(() => { sec--; $('resendTimer').textContent = sec; if (sec <= 0) { clearInterval(resendTimer); $('resendWrap').style.display = 'none'; $('resendBtn').style.display = ''; } }, 1000);
        }
        async function sendOtp(btn) {
            busy(btn, true, 'Sending OTP…');
            const fd = new FormData(); fd.append('phone', phone);
            try {
                const { ok, data } = await postJson('{{ route('panel.login.otp.send') }}', fd);
                busy(btn, false);
                if (!ok) { showToast(data.error || 'Could not send OTP'); return; }
                showToast('OTP sent on WhatsApp', 'success');
                document.querySelectorAll('.otp-box').forEach(b => { b.value = ''; b.classList.remove('filled', 'error'); });
                $('verifyOtpBtn').disabled = true;
                goStep('otp'); startResend(30);
            } catch (_) { busy(btn, false); showToast('Network error. Please try again.'); }
        }
        $('sendOtpBtn').addEventListener('click', () => sendOtp($('sendOtpBtn')));
        $('resendBtn').addEventListener('click', () => sendOtp($('resendBtn')));

        // OTP boxes: auto-advance, backspace, paste, auto-submit
        const boxes = Array.from(document.querySelectorAll('.otp-box'));
        const otpValue = () => boxes.map(b => b.value).join('');
        function syncOtp() { boxes.forEach(b => b.classList.toggle('filled', !!b.value)); const full = otpValue().length === 6; $('verifyOtpBtn').disabled = !full; if (full) verifyOtp(); }
        boxes.forEach((b, i) => {
            b.addEventListener('input', (e) => {
                const v = e.target.value.replace(/\D/g, '');
                if (v.length > 1) { // paste or OS autofill into first box
                    v.split('').slice(0, 6).forEach((ch, k) => { if (boxes[i + k]) boxes[i + k].value = ch; });
                    (boxes[Math.min(i + v.length, 5)]).focus();
                } else { e.target.value = v; if (v && boxes[i + 1]) boxes[i + 1].focus(); }
                syncOtp();
            });
            b.addEventListener('keydown', (e) => { if (e.key === 'Backspace' && !b.value && boxes[i - 1]) { boxes[i - 1].value = ''; boxes[i - 1].focus(); syncOtp(); } });
            b.addEventListener('focus', () => b.select());
        });
        let verifying = false;
        async function verifyOtp() {
            if (verifying) return; verifying = true;
            const btn = $('verifyOtpBtn'); busy(btn, true, 'Verifying…');
            const fd = new FormData(); fd.append('phone', phone); fd.append('otp', otpValue());
            try {
                const { ok, data } = await postJson('{{ route('panel.login.otp.verify') }}', fd);
                if (ok) { btn.innerHTML = '<i class="bi bi-check2-circle me-2"></i>Logged in'; window.location.href = data.redirect || '/panel'; return; }
                busy(btn, false); verifying = false;
                boxes.forEach(x => x.classList.add('error')); setTimeout(() => boxes.forEach(x => x.classList.remove('error')), 400);
                showToast(data.error || 'Incorrect OTP');
                boxes.forEach(x => x.value = ''); boxes[0].focus(); $('verifyOtpBtn').disabled = true;
            } catch (_) { busy(btn, false); verifying = false; showToast('Network error. Please try again.'); }
        }
        $('verifyOtpBtn').addEventListener('click', verifyOtp);

        // ── QR (desktop only) ───────────────────────────────────
        let qrToken = null, qrPollTimer = null, qrExpiresIn = 0, qrCountdownTimer = null;
        async function loadQrLogin() {
            if (isMobile()) return;
            stopQrTimers();
            const qrBox = $('qrBox'), status = $('qrStatus');
            qrBox.innerHTML = '<div class="spinner-border text-warning"></div>'; status.textContent = 'Generating secure QR...';
            try {
                const res = await fetch('{{ route('panel.login.qr.token') }}', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Could not generate QR');
                qrToken = data.token; qrExpiresIn = data.expires_in || 120; qrBox.innerHTML = '';
                new QRCode(qrBox, { text: data.qr_payload || qrToken, width: 216, height: 216, colorDark: '#111827', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.H });
                status.textContent = 'Waiting for app scan... Expires in ' + qrExpiresIn + 's';
                startQrPolling(); startQrCountdown();
            } catch (e) { qrBox.innerHTML = '<i class="bi bi-exclamation-triangle text-danger" style="font-size:42px"></i>'; status.textContent = e.message || 'Could not generate QR'; }
        }
        function startQrPolling() {
            qrPollTimer = setInterval(async () => {
                if (!qrToken) return;
                try {
                    const res = await fetch('{{ route('panel.login.qr.status') }}?token=' + encodeURIComponent(qrToken), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const data = await res.json(); const status = $('qrStatus');
                    if (data.status === 'pending') status.textContent = 'Waiting for app scan... Expires in ' + qrExpiresIn + 's';
                    else if (data.status === 'approved') status.textContent = 'Approved. Logging you in...';
                    else if (data.status === 'logged_in') { stopQrTimers(); status.textContent = 'Login successful. Redirecting...'; window.location.href = data.redirect || '/panel'; }
                    else if (data.status === 'expired' || data.status === 'invalid') { stopQrTimers(); status.textContent = data.message || 'QR expired. Refresh and scan again.'; }
                } catch (_) {}
            }, 2000);
        }
        function startQrCountdown() {
            qrCountdownTimer = setInterval(() => {
                qrExpiresIn--; const status = $('qrStatus');
                if (qrExpiresIn > 0) { status.textContent = 'Waiting for app scan... Expires in ' + qrExpiresIn + 's'; return; }
                stopQrTimers(); status.textContent = 'QR expired. Generating a new QR...'; setTimeout(loadQrLogin, 600);
            }, 1000);
        }
        function stopQrTimers() { clearInterval(qrPollTimer); clearInterval(qrCountdownTimer); qrPollTimer = qrCountdownTimer = null; }

        // Initial: desktop → QR tab; phone → phone step
        document.addEventListener('DOMContentLoaded', () => {
            @if($errors->any()) showToast(@json($errors->first())); @endif
            goStep(isMobile() ? 'phone' : 'qr');
        });
    </script>
</body>
</html>
