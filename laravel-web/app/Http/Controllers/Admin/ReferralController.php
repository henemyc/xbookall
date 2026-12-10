<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\Setting;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin: Gym -> Gym Refer & Earn programme.
 *  - list of referrals with filters, manual reward / revoke
 *  - reward matrix (referrer tier x purchased tier) + programme settings
 */
class ReferralController extends BaseController
{
    public function __construct(private ReferralService $svc)
    {
    }

    public function index(Request $request)
    {
        $tableReady = Schema::hasTable('referrals') && Schema::hasColumn('users', 'referral_code');

        $referrals = collect();
        $stats = ['total' => 0, 'pending' => 0, 'rewarded' => 0, 'revoked' => 0, 'days' => 0, 'top' => collect()];

        if ($tableReady) {
            // users table uses phone_number (not phone); selecting a missing column = 500.
            $userCols = 'id,name,phone_number,email,created_at';
            if (Schema::hasColumn('users', 'subscription_tier_id')) {
                $userCols .= ',subscription_tier_id';
            }
            $q = Referral::with(['referrer:' . $userCols, 'referred:' . $userCols])
                ->orderByDesc('id');

            if ($status = $request->get('status')) $q->where('status', $status);
            if ($search = trim((string) $request->get('q'))) {
                $q->where(function ($w) use ($search) {
                    $w->where('code_used', 'like', "%{$search}%")
                      ->orWhereHas('referrer', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone_number', 'like', "%{$search}%"))
                      ->orWhereHas('referred', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone_number', 'like', "%{$search}%"));
                });
            }
            $referrals = $q->paginate(25)->withQueryString();

            $stats['total']    = Referral::count();
            $stats['pending']  = Referral::pending()->count();
            $stats['rewarded'] = Referral::rewarded()->count();
            $stats['revoked']  = Referral::where('status', 'revoked')->count();
            $stats['days']     = (int) Referral::rewarded()->sum('reward_days');
            $stats['top']      = Referral::rewarded()
                ->selectRaw('referrer_user_id, COUNT(*) as cnt, SUM(reward_days) as days')
                ->groupBy('referrer_user_id')->orderByDesc('cnt')->limit(5)->get()
                ->map(function ($r) {
                    $u = User::find($r->referrer_user_id);
                    return ['name' => $u->name ?? '#' . $r->referrer_user_id, 'cnt' => (int) $r->cnt, 'days' => (int) $r->days, 'code' => $u->referral_code ?? ''];
                });
        }

        return view('admin.referrals.index', [
            'tableReady' => $tableReady,
            'referrals'  => $referrals,
            'stats'      => $stats,
            'settings'   => $this->svc->settings(),
            'filters'    => ['status' => $request->get('status', ''), 'q' => $request->get('q', '')],
        ]);
    }

    public function reward(Request $request, Referral $referral)
    {
        $data = $request->validate([
            'days' => 'nullable|integer|min:1|max:730',
            'note' => 'nullable|string|max:200',
        ]);
        if ($referral->status === 'rewarded') {
            return back()->with('error', 'This referral is already rewarded.');
        }
        $this->svc->manualReward($referral, isset($data['days']) ? (int) $data['days'] : null, $data['note'] ?? 'Manually rewarded by super admin');
        return back()->with('success', 'Referral rewarded — ' . $referral->fresh()->reward_days . ' days credited to the referrer.');
    }

    public function revoke(Request $request, Referral $referral)
    {
        $data = $request->validate(['note' => 'nullable|string|max:200']);
        if ($referral->status === 'revoked') {
            return back()->with('error', 'Already revoked.');
        }
        $this->svc->revoke($referral, $data['note'] ?? 'Revoked by super admin');
        return back()->with('success', 'Referral revoked' . ($referral->status === 'rewarded' ? ' and reward days removed from the referrer.' : '.'));
    }

    public function settings()
    {
        return view('admin.referrals.settings', [
            'tableReady' => Schema::hasTable('referral_rewards'),
            'tiers'      => $this->svc->tiers(),
            'matrix'     => $this->svc->matrix(),
            'settings'   => $this->svc->settings(),
            'playUrl'    => Setting::getValue('referral_play_store_url', ReferralService::SETTINGS_PARENT, 'https://play.google.com/store/apps/details?id=com.gymxbook.app'),
            'shareBase'  => $this->svc->shareLink('GXBXXXXX'),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'referral_enabled'             => 'nullable|boolean',
            'referral_yearly_multiplier'   => 'required|numeric|min:1|max:10',
            'referral_referred_bonus_days' => 'required|integer|min:0|max:365',
            'referral_max_days_per_year'   => 'required|integer|min:1|max:3650',
            'referral_share_text'          => 'required|string|max:1000',
            'referral_play_store_url'      => 'nullable|url|max:255',
            'matrix'                       => 'nullable|array',
            'matrix.*.*'                   => 'nullable|integer|min:0|max:730',
        ]);

        $p = ReferralService::SETTINGS_PARENT;
        Setting::setValue('referral_enabled', $request->boolean('referral_enabled') ? '1' : '0', $p);
        Setting::setValue('referral_yearly_multiplier', (string) $data['referral_yearly_multiplier'], $p);
        Setting::setValue('referral_referred_bonus_days', (string) $data['referral_referred_bonus_days'], $p);
        Setting::setValue('referral_max_days_per_year', (string) $data['referral_max_days_per_year'], $p);
        Setting::setValue('referral_share_text', $data['referral_share_text'], $p);
        if (!empty($data['referral_play_store_url'])) {
            Setting::setValue('referral_play_store_url', $data['referral_play_store_url'], $p);
        }

        if (Schema::hasTable('referral_rewards')) {
            foreach ($data['matrix'] ?? [] as $referrerTier => $row) {
                foreach ((array) $row as $purchasedTier => $days) {
                    if ($days === null || $days === '') continue;
                    ReferralReward::updateOrCreate(
                        ['referrer_tier_code' => strtolower($referrerTier), 'referred_tier_code' => strtolower($purchasedTier)],
                        ['days' => (int) $days]
                    );
                }
            }
        }

        return redirect()->route('admin.referrals.settings')->with('success', 'Refer & Earn settings saved.');
    }
}
