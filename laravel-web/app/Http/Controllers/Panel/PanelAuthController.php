<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\BaseController;
use App\Models\User;
use App\Models\Attendance;
use App\Services\PhoneIdentityService;
use App\Models\TraineeDetail;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;


class PanelAuthController extends BaseController
{
    public function showLogin()
    {
        return view('panel.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|string',
            'password' => 'required|string',
        ]);

        $login = trim((string) $request->email);
        $loginDigits = preg_replace('/[^0-9]/', '', $login);
        if (strlen($loginDigits) === 12 && str_starts_with($loginDigits, '91')) {
            $loginDigits = substr($loginDigits, 2);
        }

        if (strlen($loginDigits) !== 10 || !preg_match('/^[6-9][0-9]{9}$/', $loginDigits)) {
            return back()->withErrors(['email' => 'Enter a valid 10-digit phone number.'])->withInput();
        }

        $matches = app(PhoneIdentityService::class)
            ->matchingUsers($loginDigits)
            ->where('is_active', true)
            ->get();
        // Never select the first migrated duplicate. A panel login is valid
        // only when one exact global phone identity exists.
        $user = $matches->count() === 1 ? $matches->first() : null;

        // IMPORTANT: Always return generic error.
        // Even if credentials are correct but user is super_admin (or any other type),
        // we must NOT reveal that. Just say "Invalid email or password."
        $isValidOwner = $user 
            && Hash::check($request->password, $user->password) 
            && in_array($user->type, ['admin', 'owner', 'staff']);

        if (!$isValidOwner) {
            if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return response()->json([
                    'success' => false,
                    'error' => 'Invalid phone or password.'
                ], 401);
            }

            return back()->withErrors(['email' => 'Invalid phone or password.'])->withInput();
        }

        // Login successful
        try {
            $updates = [];
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'last_login_at')) $updates['last_login_at'] = now('Asia/Kolkata');
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'last_login_ip')) $updates['last_login_ip'] = $request->ip();
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'last_login_user_agent')) $updates['last_login_user_agent'] = substr((string) $request->userAgent(), 0, 1000);
            if (!empty($updates)) $user->forceFill($updates)->save();
        } catch (\Throwable $e) {}

        Auth::login($user);
        $request->session()->regenerate();

        $isAjax = $request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest';

        if ($isAjax) {
            $intended = session()->pull('url.intended', '/panel');
            return response()->json([
                'success' => true,
                'message' => 'Login successful',
                'redirect' => $intended
            ]);
        }

        $intended = session()->pull('url.intended', '/panel');
        return redirect($intended);
    }

    // ───────────────────────── OTP login (WhatsApp) ─────────────────────────

    /** Resolve exactly one active panel user (owner/staff) for a 10-digit phone, or null. */
    private function panelUserByPhone(string $raw): array
    {
        $digits = preg_replace('/[^0-9]/', '', $raw);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) $digits = substr($digits, 2);
        if (strlen($digits) !== 10 || !preg_match('/^[6-9][0-9]{9}$/', $digits)) {
            return [null, null, 'Enter a valid 10-digit phone number.'];
        }
        $matches = app(PhoneIdentityService::class)->matchingUsers($digits)
            ->where('is_active', true)
            ->whereIn('type', ['admin', 'owner', 'staff'])
            ->get();
        if ($matches->count() !== 1) {
            return [$digits, null, 'No gym account found for this number. Use password login or contact support.'];
        }
        return [$digits, $matches->first(), null];
    }

    /** POST /panel/login/otp/send {phone} → JSON */
    public function sendLoginOtp(Request $request)
    {
        [$digits, $user, $err] = $this->panelUserByPhone((string) $request->input('phone', ''));
        if ($err) return response()->json(['success' => false, 'error' => $err], 400);

        $recent = \App\Models\OtpVerification::where('identifier', $digits)->where('channel', 'login')
            ->where('created_at', '>', now()->subMinutes(15))->count();
        if ($recent >= 3) {
            return response()->json(['success' => false, 'error' => 'Too many OTP requests. Please wait 15 minutes or use password.'], 429);
        }

        $otp = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        \App\Models\OtpVerification::where('identifier', $digits)->where('channel', 'login')->where('verified', false)->delete();
        \App\Models\OtpVerification::create([
            'identifier' => $digits,
            'otp_hash'   => Hash::make($otp),
            'otp_plain'  => $otp,
            'channel'    => 'login',
            'expires_at' => now()->addMinutes(10),
            'verified'   => false,
            'attempts'   => 0,
        ]);

        try {
            $result = (new \App\Services\WhatsAppService())->sendOtp($digits, $otp, $user->gymId());
            if (empty($result['success'])) {
                throw new \RuntimeException($result['error'] ?? 'send failed');
            }
        } catch (\Throwable $e) {
            \App\Models\OtpVerification::where('identifier', $digits)->where('channel', 'login')->where('otp_plain', $otp)->delete();
            \Log::warning('Panel login OTP send failed', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Could not send WhatsApp OTP right now. Please use password login.'], 400);
        }

        return response()->json(['success' => true, 'message' => 'OTP sent on WhatsApp', 'expires_in' => 600, 'masked' => '•••••• ' . substr($digits, -4)]);
    }

    /** POST /panel/login/otp/verify {phone, otp} → JSON {redirect} */
    public function verifyLoginOtp(Request $request)
    {
        [$digits, $user, $err] = $this->panelUserByPhone((string) $request->input('phone', ''));
        if ($err) return response()->json(['success' => false, 'error' => $err], 400);

        $otp = trim((string) $request->input('otp', ''));
        if (!preg_match('/^[0-9]{6}$/', $otp)) {
            return response()->json(['success' => false, 'error' => 'Enter the 6-digit OTP.'], 400);
        }

        $record = \App\Models\OtpVerification::where('identifier', $digits)->where('channel', 'login')
            ->where('expires_at', '>', now())->latest('id')->first();
        if (!$record || $record->verified) {
            return response()->json(['success' => false, 'error' => 'OTP expired. Please request a new one.'], 400);
        }
        if ($record->attempts >= 5) {
            $record->delete();
            return response()->json(['success' => false, 'error' => 'Too many wrong attempts. Request a new OTP.'], 400);
        }
        $valid = Hash::check($otp, $record->otp_hash) || $record->otp_plain === $otp;
        if (!$valid) {
            $record->increment('attempts');
            return response()->json(['success' => false, 'error' => 'Incorrect OTP. Please try again.'], 400);
        }
        $record->update(['verified' => true]);

        try {
            $updates = [];
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'last_login_at')) $updates['last_login_at'] = now('Asia/Kolkata');
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'last_login_ip')) $updates['last_login_ip'] = $request->ip();
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'last_login_user_agent')) $updates['last_login_user_agent'] = substr((string) $request->userAgent(), 0, 1000);
            if (!empty($updates)) $user->forceFill($updates)->save();
        } catch (\Throwable $e) {}

        Auth::login($user, true);
        $request->session()->regenerate();

        return response()->json(['success' => true, 'message' => 'Login successful', 'redirect' => session()->pull('url.intended', '/panel')]);
    }

    public function dashboard()
    {
        $user = auth()->user();
        $pid = $this->getParentId();
        $parentIds = $this->getGymParentIds();

        // Stats
        $stats = [
            'members' => User::where('type', 'trainee')->whereIn('parent_id', $parentIds)->count(),
            'trainers' => User::where('type', 'trainer')->whereIn('parent_id', $parentIds)->count(),
            'attendance_today' => Attendance::whereIn('parent_id', $parentIds)->where('date', date('Y-m-d'))->count(),
            'active_members' => TraineeDetail::whereIn('parent_id', $parentIds)->where('membership_expiry_date', '>=', date('Y-m-d'))->count(),
        ];

        // Recent members
        $recentMembers = User::where('type', 'trainee')
            ->whereIn('parent_id', $parentIds)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        // Today's check-ins
        $todayCheckins = Attendance::whereIn('parent_id', $parentIds)
            ->where('date', date('Y-m-d'))
            ->with('user')
            ->orderBy('checked_in_time', 'desc')
            ->limit(10)
            ->get();

        // Enquiry follow-ups (module is optional until its table exists)
        $enquiryStats = null;
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('enquiries')) {
                $enquiryStats = app(\App\Services\EnquiryService::class)->stats($pid);
            }
        } catch (\Throwable $e) {
            $enquiryStats = null;
        }

        return view('panel.dashboard', compact('stats', 'recentMembers', 'todayCheckins', 'enquiryStats'));
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Support AJAX logout as well
        if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return response()->json([
                'success' => true,
                'message' => 'Logged out successfully',
                'redirect' => route('panel.login')
            ]);
        }

        return redirect()->route('panel.login');
    }
}
