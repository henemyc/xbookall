@extends('panel.layouts.app')

@section('title', 'Refer & Earn')

@section('content')
@php
    $code     = $r['code'] ?? '';
    $link     = $r['link'] ?? '';
    $share    = $r['share_text'] ?? '';
    $stats    = $r['stats'] ?? ['invited' => 0, 'pending' => 0, 'rewarded' => 0, 'days_earned' => 0];
    $done     = (int) ($stats['rewarded'] ?? 0);
    $pending  = (int) ($r['pending_credit_days'] ?? 0);
    $bonus    = (int) ($r['referred_bonus_days'] ?? 0);
    $mult     = (float) ($r['yearly_multiplier'] ?? 1);
    $multLbl  = rtrim(rtrim(number_format($mult, 2), '0'), '.');
    $myTier   = ucfirst((string) ($r['my_tier'] ?? ''));
    $rows     = collect($r['how_it_works'] ?? []);
    $list     = collect($r['referrals'] ?? []);
    $enabled  = (bool) ($r['enabled'] ?? false);

    // track progress 0..1 (piecewise between milestones)
    $n = count($milestones);
    if ($done <= 0) { $progress = 0; }
    elseif ($done >= end($milestones)) { $progress = 1; }
    else {
        $i = 0;
        while ($i < $n - 1 && $done >= $milestones[$i + 1]) $i++;
        $a = $milestones[$i]; $b = $milestones[$i + 1];
        $progress = ($i + ($done - $a) / ($b - $a)) / ($n - 1);
    }
    $next = collect($milestones)->first(fn ($m) => $m > $done);
    $trackHeadline = $done <= 0 ? 'Your first paid referral lights up the track'
                   : ($next === null ? "Legend! You've completed the track 🏆" : ($next - $done) . " more to reach {$next} referrals");
    $tierColor = fn ($c) => match (strtolower($c)) { 'gold' => '#f5b301', 'silver' => '#9ca3af', default => '#cd7f32' };
    $waHref   = 'https://wa.me/?text=' . rawurlencode($share ?: "Join GymXBook with my code {$code}: {$link}");
@endphp

<style>
    .re-ticket{background:linear-gradient(135deg,#241a15,#1a1210 55%,#120c0a);border-radius:22px;padding:26px 28px;color:#fff;position:relative;overflow:hidden}
    .re-ticket::before{content:"";position:absolute;right:-70px;top:-70px;width:240px;height:240px;border-radius:50%;background:radial-gradient(circle,rgba(255,107,44,.45),rgba(255,107,44,0) 70%)}
    .re-ticket .bi-gift{position:absolute;right:26px;top:18px;font-size:84px;color:rgba(255,255,255,.08)}
    .re-code{display:flex;align-items:center;gap:14px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:14px;padding:12px 16px;margin:10px 0 16px;cursor:pointer}
    .re-code b{font-family:'Space Grotesk',sans-serif;font-size:30px;letter-spacing:6px;font-weight:900;flex:1}
    .re-code .cp{background:rgba(255,255,255,.12);padding:6px 12px;border-radius:10px;font-size:12.5px;font-weight:700}
    .re-btn{display:inline-flex;align-items:center;gap:8px;background:linear-gradient(135deg,#ff8a3d,#ff6b2c,#f43f1c);color:#fff;font-weight:800;padding:12px 22px;border-radius:14px;text-decoration:none;border:0}
    .re-btn:hover{color:#fff;filter:brightness(1.05)}
    .re-btn.wa{background:#25d366}
    .re-card{background:var(--card-bg);border:1px solid var(--border);border-radius:20px;padding:22px 24px}
    .re-title{font-family:'Space Grotesk',sans-serif;font-weight:800;font-size:16px;margin-bottom:14px;display:flex;align-items:center}
    .re-title small{margin-left:auto;color:var(--text-secondary);font-weight:600;font-size:12px}
    .re-stat{text-align:center}
    .re-stat .v{font-family:'Space Grotesk',sans-serif;font-size:26px;font-weight:800;line-height:1.1}
    .re-stat .l{font-size:12px;color:var(--text-secondary)}
    .re-track{position:relative;height:84px;margin-top:8px}
    .re-track .base,.re-track .fill{position:absolute;top:14px;height:8px;border-radius:4px}
    .re-track .base{left:18px;right:18px;background:var(--bg);border:1px solid var(--border)}
    .re-track .fill{left:18px;background:linear-gradient(90deg,#ff8a3d,#ff6b2c,#f43f1c);box-shadow:0 0 10px rgba(255,107,44,.45);transition:width .9s cubic-bezier(.2,.8,.2,1)}
    .re-node{position:absolute;top:0;width:36px;text-align:center;transform:translateX(-50%)}
    .re-node .dot{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:var(--card-bg);border:1.5px solid var(--border);color:var(--text-secondary);font-size:14px;margin:0 auto}
    .re-node.done .dot{background:linear-gradient(135deg,#ff8a3d,#ff6b2c,#f43f1c);border-color:transparent;color:#fff}
    .re-node.done.last .dot{background:linear-gradient(135deg,#ffc848,#ff8a3d)}
    .re-node.next .dot{border:2px solid var(--primary);color:var(--primary);box-shadow:0 0 12px rgba(255,107,44,.35)}
    .re-node .n{font-weight:800;font-size:13px;margin-top:6px}
    .re-node .s{font-size:10px;color:var(--text-secondary)}
    .re-tier{display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:800}
    .re-earn .v{font-family:'Space Grotesk',sans-serif;font-size:30px;font-weight:900;color:var(--primary);line-height:1}
    .re-step{display:flex;gap:14px}
    .re-step .ic{width:36px;height:36px;border-radius:12px;background:rgba(255,107,44,.12);color:var(--primary);display:flex;align-items:center;justify-content:center;flex:none}
    .re-step .ln{width:2px;background:var(--border);flex:1;margin:4px auto}
</style>

@if(!$enabled)
    <div class="alert alert-warning"><strong>Refer &amp; Earn is paused.</strong> The referral programme is not active right now.</div>
@else

<div class="row g-4">
    {{-- LEFT: ticket + stats + track --}}
    <div class="col-lg-7">
        <div class="re-ticket">
            <i class="bi bi-gift"></i>
            <div style="font-size:11px;letter-spacing:1.6px;font-weight:700;color:rgba(255,255,255,.55)">YOUR REFERRAL CODE</div>
            <div class="re-code" onclick="copyText('{{ $code }}','Code copied')">
                <b>{{ $code ?: '——' }}</b>
                <span class="cp"><i class="bi bi-copy me-1"></i>Copy</span>
            </div>
            <div style="font-family:'Space Grotesk',sans-serif;font-size:22px;font-weight:800;line-height:1.2;margin-bottom:6px">Invite gym owners.<br>Earn free subscription days.</div>
            <div style="color:rgba(255,255,255,.75);font-size:13px;margin-bottom:18px">You earn when they buy their first plan · they get +{{ $bonus }} days</div>
            <div class="d-flex flex-wrap gap-2">
                <a class="re-btn wa" href="{{ $waHref }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> Share on WhatsApp</a>
                <button class="re-btn" style="background:rgba(255,255,255,.12)" onclick="copyText('{{ $link }}','Link copied')"><i class="bi bi-link-45deg"></i> Copy link</button>
            </div>
            @if($pending > 0)
                <div class="mt-3 small" style="color:#ffb020"><i class="bi bi-piggy-bank-fill me-1"></i>{{ $pending }} days saved · added on your next plan purchase</div>
            @endif
        </div>

        <div class="re-card mt-4">
            <div class="row">
                <div class="col-4 re-stat"><div style="color:var(--info)"><i class="bi bi-person-plus-fill"></i></div><div class="v">{{ $stats['invited'] }}</div><div class="l">Invited</div></div>
                <div class="col-4 re-stat" style="border-left:1px solid var(--border);border-right:1px solid var(--border)"><div style="color:var(--warning)"><i class="bi bi-hourglass-split"></i></div><div class="v">{{ $stats['pending'] }}</div><div class="l">Pending</div></div>
                <div class="col-4 re-stat"><div style="color:var(--success)"><i class="bi bi-calendar-check-fill"></i></div><div class="v">{{ $stats['days_earned'] }}</div><div class="l">Days earned</div></div>
            </div>
        </div>

        <div class="re-card mt-4">
            <div class="re-title">Referral track <small>{{ $done }} rewarded</small></div>
            <div class="d-flex align-items-center gap-2 mb-2"><span class="re-step"><span class="ic"><i class="bi bi-flag-fill"></i></span></span><span class="fw-semibold">{{ $trackHeadline }}</span></div>
            <div class="re-track">
                <div class="base"></div>
                <div class="fill" id="reFill" style="width:0"></div>
                @foreach($milestones as $idx => $m)
                    @php $reached = $done >= $m; $isNext = !$reached && $next === $m; $last = $idx === $n - 1; @endphp
                    <div class="re-node {{ $reached ? 'done' : '' }} {{ $isNext ? 'next' : '' }} {{ $last ? 'last' : '' }}" style="left:calc(18px + (100% - 36px) * {{ $n > 1 ? $idx / ($n - 1) : 0 }})">
                        <div class="dot"><i class="bi {{ $reached ? ($last ? 'bi-trophy-fill' : 'bi-check-lg') : ($last ? 'bi-trophy' : 'bi-lock') }}"></i></div>
                        <div class="n">{{ $m }}</div><div class="s">{{ $m === 1 ? 'refer' : 'refers' }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- RIGHT: what you earn + how it works --}}
    <div class="col-lg-5">
        <div class="re-card">
            <div class="re-title">What you earn</div>
            @if($rows->isEmpty())
                <div class="small text-muted">Days are added to your subscription when a referred gym buys a plan.</div>
            @else
                <div class="row text-center re-earn">
                    @foreach($rows as $i => $row)
                        <div class="col-4" @if($i < $rows->count()-1) style="border-right:1px solid var(--border)" @endif>
                            <span class="re-tier" style="background:{{ $tierColor($row['tier_code']) }}22;color:{{ $tierColor($row['tier_code']) }}">{{ $row['tier_name'] }}</span>
                            <div class="v mt-2">+{{ $row['days'] }}</div>
                            <div class="small text-muted">days</div>
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="mt-3 small p-2 rounded-3" style="background:var(--bg);color:var(--text-secondary)">
                <i class="bi bi-info-circle me-1" style="color:var(--primary)"></i>
                Based on the plan your friend buys{{ $myTier ? " while you're on {$myTier}" : '' }}.{{ $mult > 1 ? " Yearly plans pay ×{$multLbl}." : '' }}
            </div>
        </div>

        <div class="re-card mt-4">
            <div class="re-title">How it works</div>
            @foreach([['bi-send-fill','Share your code','Send it to a gym owner you know.'],['bi-pencil-square','They sign up with it','Entered once during registration.'],['bi-award-fill','They buy a plan — you earn','Days land in your subscription instantly.']] as $i => $s)
                <div class="re-step">
                    <div class="d-flex flex-column align-items-center"><div class="ic"><i class="bi {{ $s[0] }}"></i></div>@if($i < 2)<div class="ln"></div>@endif</div>
                    <div style="padding-bottom:{{ $i < 2 ? '18px' : '0' }}">
                        <div class="fw-bold">{{ $s[1] }}</div>
                        <div class="small text-muted">{{ $s[2] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Referral list --}}
    <div class="col-12">
        <div class="re-card">
            <div class="re-title">Your referrals <small>{{ $list->count() }}</small></div>
            @if($list->isEmpty())
                <div class="text-center py-4 text-muted"><i class="bi bi-people fs-2 d-block mb-2"></i><div class="fw-semibold" style="color:var(--text)">No referrals yet</div><div class="small">Share your code — the first one is the hardest.</div></div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Gym</th><th>Joined</th><th>Plan bought</th><th>Status</th><th class="text-end">Reward</th></tr></thead>
                        <tbody>
                        @foreach($list as $ref)
                            <tr>
                                <td class="fw-semibold"><i class="bi bi-buildings-fill me-2 text-muted"></i>{{ $ref['gym_name'] }}</td>
                                <td class="text-muted small">{{ $ref['joined_at'] ? \Carbon\Carbon::parse($ref['joined_at'])->format('d M Y') : '—' }}</td>
                                <td>{{ $ref['purchased_tier'] ? ucfirst($ref['purchased_tier']) : '—' }}</td>
                                <td>
                                    @if($ref['status'] === 'rewarded') <span class="badge bg-success">Rewarded</span>
                                    @elseif($ref['status'] === 'revoked') <span class="badge bg-danger">Revoked</span>
                                    @else <span class="badge bg-warning text-dark">Pending</span> @endif
                                    @if($ref['status'] === 'rewarded' && empty($ref['applied']))<div class="small text-muted">saved for later</div>@endif
                                </td>
                                <td class="text-end fw-bold" style="color:var(--success)">{{ $ref['status'] === 'rewarded' ? '+' . $ref['reward_days'] . ' days' : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>

<script>
    function copyText(t, msg) {
        if (!t) return;
        navigator.clipboard.writeText(t).then(() => {
            if (typeof showToast === 'function') showToast(msg, 'success'); else alert(msg);
        });
    }
    window.addEventListener('load', () => {
        const f = document.getElementById('reFill');
        if (f) f.style.width = 'calc((100% - 36px) * {{ $progress }})';
    });
</script>
@endif
@endsection
