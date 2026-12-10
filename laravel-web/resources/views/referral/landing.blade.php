<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>GymXBook – You're invited</title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Inter,sans-serif;background:#0f1115;color:#fff;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
  .card{max-width:420px;width:100%;background:#181b22;border:1px solid #262a33;border-radius:20px;padding:28px;text-align:center}
  .logo{font-size:22px;font-weight:800;letter-spacing:-.3px;margin-bottom:6px}
  .logo span{color:#FF6B2C}
  .sub{color:#9aa1ad;font-size:14px;margin-bottom:22px}
  .pill{display:inline-block;background:rgba(255,107,44,.12);color:#FF6B2C;border:1px solid rgba(255,107,44,.35);padding:6px 12px;border-radius:999px;font-size:13px;font-weight:600;margin-bottom:16px}
  h1{font-size:20px;line-height:1.3;margin-bottom:10px}
  p{color:#c3c8d1;font-size:14px;line-height:1.55}
  .code{margin:22px 0 8px;background:#0f1115;border:1px dashed #3a404c;border-radius:14px;padding:14px;font-size:26px;font-weight:800;letter-spacing:4px;font-family:ui-monospace,Menlo,monospace}
  .hint{font-size:12px;color:#8a919d;margin-bottom:22px}
  .btn{display:block;width:100%;background:linear-gradient(135deg,#FF6B2C,#FF3D00);color:#fff;text-decoration:none;font-weight:700;padding:14px;border-radius:12px;font-size:15px}
  .copy{margin-top:10px;background:transparent;border:1px solid #3a404c;color:#fff;padding:12px;border-radius:12px;width:100%;font-size:14px;cursor:pointer}
  .steps{text-align:left;margin-top:22px;font-size:13px;color:#aab0bb}
  .steps li{margin:6px 0 6px 18px}
  .bad{color:#ff7b7b}
</style>
</head>
<body>
<div class="card">
  <div class="logo">Gym<span>X</span>Book</div>
  <div class="sub">Gym management made simple</div>

  @if($valid)
    <div class="pill">🎁 {{ $referrerName }} invited you</div>
    <h1>Get {{ $bonusDays }} extra days FREE on your first plan</h1>
    <p>Sign up on the GymXBook app and enter this referral code when creating your gym account.</p>
    <div class="code" id="code">{{ $code }}</div>
    <div class="hint" id="hint">Your code is applied automatically when you install from this page</div>
    @php
        // Play Install Referrer: the app reads "ref=CODE" on first launch and pre-fills the code.
        $sep = str_contains($playUrl, '?') ? '&' : '?';
        $installUrl = $playUrl . $sep . 'referrer=' . urlencode('ref=' . $code . '&utm_source=referral&utm_medium=gym_invite');
    @endphp
    <a class="btn" id="dl" href="{{ $installUrl }}">Download GymXBook</a>
    <button class="copy" id="copyBtn" type="button">Copy code</button>
    <a href="{{ route('panel.register', ['ref' => $code]) }}" style="display:block;text-align:center;margin-top:10px;font-size:13px;font-weight:600;color:#FF6B2C;text-decoration:none;">Or sign up on the web →</a>
    <ol class="steps">
      <li>Install the app &amp; tap <b>Create gym account</b></li>
      <li>Code <b>{{ $code }}</b> is filled in for you (or paste it — it's already copied)</li>
      <li>Buy any plan → you get +{{ $bonusDays }} days, your friend gets rewarded too</li>
    </ol>
    <script>
      (function () {
        var code = @json($code);
        function copy(el) {
          if (!navigator.clipboard) return;
          navigator.clipboard.writeText(code).then(function () {
            if (el) el.textContent = 'Copied ✓';
            document.getElementById('hint').textContent = 'Code copied — it will be filled in automatically in the app';
          }).catch(function () {});
        }
        // Copy on first tap anywhere (browsers block clipboard without a user gesture), and on both buttons.
        document.addEventListener('pointerdown', function h() { copy(null); document.removeEventListener('pointerdown', h); }, { once: true });
        document.getElementById('copyBtn').addEventListener('click', function () { copy(this); });
        document.getElementById('dl').addEventListener('click', function () { copy(null); });
      })();
    </script>
  @else
    <h1 class="bad">Invalid referral link</h1>
    <p>This referral code doesn't exist or is no longer active. You can still download GymXBook and start your free trial.</p>
    <a class="btn" href="{{ $playUrl }}" style="margin-top:22px">Download GymXBook</a>
  @endif
</div>
</body>
</html>
