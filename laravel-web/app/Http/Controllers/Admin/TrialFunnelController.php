<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TrialService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Task 59 (G) — Super Admin → Trial Funnel.
 * Shows, per cohort window, how trials move through the guided path:
 * signed up → activated (≥1 milestone) → setup complete (all milestones) →
 * paid, plus which milestone each trial is stuck on and nudge delivery counts.
 */
class TrialFunnelController extends Controller
{
    public function index(Request $request, TrialService $trial)
    {
        $days = max(7, min(180, (int) $request->get('days', 30)));
        $since = now('Asia/Kolkata')->subDays($days)->startOfDay();
        $ready = Schema::hasTable('trial_events');

        // Cohort = gym owners created inside the window (excluding Super Admin).
        $cohort = User::query()->where('type', 'admin')->where('id', '!=', 1)
            ->where('created_at', '>=', $since)
            ->orderByDesc('created_at')
            ->get();
        $ids = $cohort->pluck('id')->all();

        $milestones = $ready && $ids
            ? DB::table('trial_events')->whereIn('user_id', $ids)->where('kind', 'milestone')
                ->select('user_id', 'event', 'days_awarded', 'created_at')->get()->groupBy('user_id')
            : collect();
        $nudges = $ready && $ids
            ? DB::table('trial_events')->whereIn('user_id', $ids)->where('kind', 'nudge')
                ->select('event', DB::raw('count(*) as c'))->groupBy('event')->orderByDesc('c')->get()
            : collect();

        // Derive from TrialService so the funnel always matches the live checklist.
        $stepKeys = array_keys(\App\Services\TrialService::MILESTONES);
        $stepLabels = [
            'plan_created'   => 'Plan',
            'members_15'     => '15 members',
            'member_renewed' => 'Renewal',
            'first_checkin'  => 'Check-in',
            'active_days_7'  => '7 active days',
            // legacy keys (older trial_events rows)
            'reminder_sent'  => 'Reminder',
            'member_app'     => 'Member app',
        ];

        $rows = [];
        $f = ['signed_up' => 0, 'activated' => 0, 'setup_done' => 0, 'paid' => 0, 'readonly' => 0, 'locked' => 0, 'trial' => 0];
        $stuck = array_fill_keys($stepKeys, 0);
        $byDay = [];

        foreach ($cohort as $u) {
            $done = collect($milestones->get($u->id, []))->pluck('event')->all();
            $status = strtolower((string) ($u->subscription_status ?? ''));
            $phase = $status === 'trial' ? $trial->phase($u) : ($status === 'active' ? 'paid' : ($status ?: 'unknown'));

            $f['signed_up']++;
            if (count($done) > 0) $f['activated']++;
            if (count($done) >= count($stepKeys)) $f['setup_done']++;
            if ($phase === 'paid') $f['paid']++;
            elseif (isset($f[$phase])) $f[$phase]++;

            if ($phase !== 'paid') {
                foreach ($stepKeys as $k) { if (!in_array($k, $done, true)) { $stuck[$k]++; break; } }
            }

            $day = Carbon::parse($u->created_at)->toDateString();
            $byDay[$day] = $byDay[$day] ?? ['signups' => 0, 'paid' => 0];
            $byDay[$day]['signups']++;
            if ($phase === 'paid') $byDay[$day]['paid']++;

            $members = DB::table('users')->where('parent_id', $u->id)->where('type', 'trainee')->count();
            $earned = (int) ($u->trial_days_earned ?? 0);
            $rows[] = [
                'id'        => $u->id,
                'name'      => $u->name,
                'phone'     => $u->phone ?? $u->mobile ?? '',
                'created'   => Carbon::parse($u->created_at)->format('d M'),
                'trial_day' => max(1, (int) Carbon::parse($u->trial_started_at ?: $u->created_at)->startOfDay()->diffInDays(now('Asia/Kolkata')->startOfDay()) + 1),
                'phase'     => $phase,
                'members'   => $members,
                'done'      => $done,
                'earned'    => $earned,
                'expires'   => $u->subscription_expire_date ? Carbon::parse($u->subscription_expire_date)->format('d M') : '—',
                'last_login'=> $u->last_login_at ? Carbon::parse($u->last_login_at)->diffForHumans(null, true) : '—',
            ];
        }
        ksort($byDay);

        $pct = fn ($n) => $f['signed_up'] > 0 ? round($n * 100 / $f['signed_up']) : 0;

        return view('admin.trial-funnel.index', [
            'days' => $days, 'ready' => $ready, 'f' => $f, 'pct' => $pct,
            'stuck' => $stuck, 'stepKeys' => $stepKeys, 'stepLabels' => $stepLabels,
            'rows' => $rows, 'nudges' => $nudges, 'byDay' => $byDay,
        ]);
    }
}
