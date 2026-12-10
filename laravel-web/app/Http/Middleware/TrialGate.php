<?php

namespace App\Http\Middleware;

use App\Services\TrialService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Soft wall for expired gyms (trial AND paid).
 *
 * Once the trial / paid plan ends the gym enters a read-only phase: every GET
 * still works — the owner can see dues, expiring members, reports — but
 * write requests (POST/PUT/PATCH/DELETE) are refused with HTTP 423 and a
 * payload the app turns into the "paused" banner. Later the phase becomes
 * `locked` (same response, firmer wording). Paid gyms first get a short
 * `grace` window with full access (see TrialService::PAID_GRACE_DAYS).
 *
 * Always allowed (so the owner can still upgrade, log out, delete account…):
 *   subscription/*, trial/*, logout, track-app-open, device-tokens,
 *   notification-preferences, update-profile, change-password, account/delete,
 *   profile/photo, banners/{id}/event
 */
class TrialGate
{
    private const ALLOW_PREFIXES = [
        'api/v1/subscription', 'api/v1/trial', 'api/v1/logout', 'api/v1/track-app-open',
        'api/v1/device-tokens', 'api/v1/notification-preferences', 'api/v1/update-profile',
        'api/v1/change-password', 'api/v1/account/delete', 'api/v1/profile/photo', 'api/v1/banners',
        'api/v1/referral', 'api/v1/bug-reports', 'api/v1/support',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $user = $request->user();
        if (!$user || !in_array($user->type, ['admin', 'owner', 'staff'], true)) {
            return $next($request);
        }

        $path = ltrim($request->path(), '/');
        foreach (self::ALLOW_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return $next($request);
            }
        }

        try {
            /** @var TrialService $trial */
            $trial = app(TrialService::class);
            $owner = $user->type === 'staff' && $user->parent_id ? (\App\Models\User::find($user->parent_id) ?: $user) : $user;
            $phase = $trial->phase($owner);
        } catch (\Throwable $e) {
            return $next($request); // never block on an internal error
        }

        if ($phase !== 'readonly' && $phase !== 'locked') {
            return $next($request);
        }

        $ledger = [];
        try { $ledger = $trial->ledger($owner); } catch (\Throwable $e) {}

        $dues = (int) ($ledger['dues_pending'] ?? 0);
        $exp  = (int) ($ledger['expiring_7d'] ?? 0);
        $isTrial = $trial->isTrial($owner);

        $tail = $dues > 0 ? " — ₹" . number_format($dues) . " in dues is waiting." : ($exp > 0 ? " — $exp memberships expire this week." : '.');

        if ($isTrial) {
            $message = $phase === 'readonly'
                ? 'Your free trial has ended. You can view everything, but adding members, renewals and reminders are paused' . $tail . ' Choose a plan to continue.'
                : 'Your trial ended and the account is now locked. Your data is safe — choose a plan to pick up exactly where you left off.';
        } else {
            $message = $phase === 'readonly'
                ? 'Your subscription has expired. You can view everything, but adding members, renewals and reminders are paused' . $tail . ' Renew to continue.'
                : 'Your subscription expired a while ago and the account is now locked. Your data is safe — renew to pick up exactly where you left off.';
        }

        return response()->json([
            'success' => false,
            'error'   => $message,
            'code'    => ($isTrial ? 'trial_' : 'subscription_') . $phase,
            'phase'   => $phase,
            'kind'    => $isTrial ? 'trial' : 'paid',
            'ledger'  => $ledger,
        ], 423);
    }
}
