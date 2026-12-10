<?php

namespace App\Http\Controllers;

use App\Services\ReferralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gym -> Gym Refer & Earn (mobile app).
 *
 * GET  /v1/referral/me         owner's code, share text, stats, how-it-works, referral list
 * POST /v1/referral/validate   {code, phone?, email?}  — public (used on the register screen)
 */
class ReferralController extends BaseController
{
    public function __construct(private ReferralService $svc)
    {
    }

    public function me(): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user) return $this->error('Unauthorized', 401);

        // Only gym owners have a referral programme (not staff/trainer/member).
        $owner = $user->type === 'admin' ? $user : null;
        if (!$owner) return $this->error('Refer & Earn is available for gym owners only', 403);

        return $this->success(['referral' => $this->svc->summaryFor($owner)]);
    }

    public function validateCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code'  => 'required|string|max:16',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|string|max:150',
        ]);
        [$ok, $msg, $referrer] = $this->svc->validateCode($data['code'], $data['phone'] ?? null, $data['email'] ?? null);
        if (!$ok) return $this->error($msg, 422);

        $s = $this->svc->settings();
        return $this->success([
            'valid'        => true,
            'message'      => $msg,
            'referrer_name'=> $referrer->name,
            'bonus_days'   => $s['referred_bonus_days'],
        ]);
    }
}
