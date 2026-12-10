<?php

namespace App\Http\Controllers;

use App\Services\TrialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Guided-trial endpoints for the app / web panel.
 *
 *   GET /v1/trial/progress  → phase, days left, milestones (auto-awards), ledger, offer
 */
class TrialController extends BaseController
{
    public function __construct(private TrialService $trial)
    {
    }

    public function progress(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !in_array($user->type, ['admin', 'owner', 'staff'], true)) {
            return $this->success(['phase' => 'paid', 'is_trial' => false, 'show_checklist' => false]);
        }

        try {
            return $this->success($this->trial->progress($user));
        } catch (\Throwable $e) {
            \Log::warning('trial progress failed', ['user' => $user->id, 'error' => $e->getMessage()]);
            // Never break the dashboard because of the trial card.
            return $this->success(['phase' => 'trial', 'is_trial' => true, 'show_checklist' => false, 'error' => 'unavailable']);
        }
    }
}
