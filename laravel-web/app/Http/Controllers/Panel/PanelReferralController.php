<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\BaseController;
use App\Models\User;
use App\Services\ReferralService;

/**
 * Gym owner web panel: Refer & Earn (mirror of the app screen).
 */
class PanelReferralController extends BaseController
{
    public function index(ReferralService $svc)
    {
        $pid = $this->getParentId();
        $owner = User::find($pid);
        if (!$owner) abort(404);

        $summary = $svc->summaryFor($owner);

        return view('panel.referral.index', [
            'r'         => $summary,
            'milestones'=> [1, 2, 3, 5, 10],
        ]);
    }
}
