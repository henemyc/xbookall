<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BaseController;
use App\Http\Controllers\ReferralController;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Gym owner self-registration on the web panel.
 *
 * Mirrors the Flutter onboarding flow exactly (Gym name → Phone → WhatsApp OTP →
 * Owner details → How did you find us) and REUSES the API AuthController logic so
 * the web and the app can never drift apart (same validation, same 7-day trial,
 * same default categories/lockers, same referral handling).
 */
class PanelRegisterController extends BaseController
{
    /** GET /panel/register[?ref=CODE] */
    public function show(Request $request)
    {
        if (Auth::check()) {
            return redirect('/panel');
        }

        $ref = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) $request->query('ref', '')));

        return view('panel.register', [
            'refCode' => $ref !== '' ? $ref : null,
        ]);
    }

    /** POST /panel/register/otp/send {phone} */
    public function sendOtp(Request $request): JsonResponse
    {
        return app(AuthController::class)->sendOtp($request);
    }

    /** POST /panel/register/otp/verify {phone, otp} */
    public function verifyOtp(Request $request): JsonResponse
    {
        return app(AuthController::class)->verifyOtp($request);
    }

    /** POST /panel/register/referral/validate {code, phone?} */
    public function validateReferral(Request $request): JsonResponse
    {
        return app(ReferralController::class)->validateCode($request);
    }

    /**
     * POST /panel/register
     * Same payload as POST /api/v1/register. On success the new owner is logged
     * into the web session and sent to the dashboard.
     */
    public function register(Request $request): JsonResponse
    {
        $response = app(AuthController::class)->register($request);
        $payload  = $response->getData(true);

        if (!($payload['success'] ?? false) || empty($payload['user']['id'])) {
            return $response; // already a well-formed {success:false, error}
        }

        $user = User::find($payload['user']['id']);
        if (!$user) {
            return $this->error('Account created but login failed. Please login with your phone and password.', 500);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        try {
            $updates = [];
            if (Schema::hasColumn('users', 'last_login_at')) $updates['last_login_at'] = now('Asia/Kolkata');
            if (Schema::hasColumn('users', 'last_login_ip')) $updates['last_login_ip'] = $request->ip();
            if (Schema::hasColumn('users', 'last_login_user_agent')) $updates['last_login_user_agent'] = substr((string) $request->userAgent(), 0, 1000);
            if ($updates) $user->forceFill($updates)->saveQuietly();
        } catch (\Throwable $e) {
            // optional columns — ignore
        }

        return response()->json([
            'success'  => true,
            'message'  => 'Registration successful',
            'referral' => $payload['referral'] ?? null,
            'redirect' => url('/panel'),
        ], 201);
    }
}
