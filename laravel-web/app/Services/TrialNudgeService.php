<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Day-indexed trial nudges (push + optional WhatsApp), run once a day by the
 * web cron. Every nudge is keyed and written to trial_events so it is sent
 * exactly once per owner, and every message carries the owner's real numbers.
 *
 *  Trial phase (D = trial day, L = days left):
 *   D2  members<10  → import your members (biggest conversion lever)
 *   D3  members<10  → "send us your register" (assisted import)
 *   D3  members>=10 → first value: expiring this week / dues
 *   D5              → value ledger so far
 *   D7              → trial offer unlocked (real deadline)
 *   L=3             → ends in 3 days: what stops
 *   L=1             → last day tomorrow
 *   L=0             → ends today
 *  Read-only phase (P = days past end): P1, P3, P6 (last day before lock)
 *  Locked: P14 win-back, P30 final
 *
 * WhatsApp uses template `gxb_trial_nudge` (named vars: name, line1, line2).
 * It is only used when Setting trial_nudge_whatsapp = 1 (after Meta approval).
 */
class TrialNudgeService
{
    public function __construct(
        private TrialService $trial,
        private NotificationDeliveryService $delivery,
    ) {}

    public function runDaily(): string
    {
        $owners = User::query()->where('type', 'admin')->where('is_active', true)->where('id', '>', 1)->get();
        $sent = 0; $considered = 0;

        foreach ($owners as $owner) {
            try {
                if (!$this->trial->isTrial($owner)) continue;
                $considered++;
                if ($this->handle($owner)) $sent++;
            } catch (\Throwable $e) {
                Log::warning('Trial nudge failed', ['owner' => $owner->id, 'error' => $e->getMessage()]);
            }
        }
        return "trials=$considered nudges_sent=$sent";
    }

    private function handle(User $owner): bool
    {
        $p      = $this->trial->progress($owner);
        $phase  = $p['phase'];
        $day    = (int) $p['trial_day'];
        $left   = $p['days_left'];
        $ledger = $p['ledger'];
        $gym    = $this->gymName($owner);
        $first  = $this->first($owner->name);
        $members = (int) $ledger['active_members'];
        $exp     = (int) $ledger['expiring_7d'];
        $dues    = (int) $ledger['dues_pending'];
        $rem     = (int) $ledger['reminders_sent'];
        $bonus   = (int) $p['bonus_available'];

        if ($phase === 'trial') {
            if ($day === 2 && $members < 10) {
                return $this->send($owner, 'd2_import', "📥 Bring your members in, $first",
                    "Add your members and $gym's dues dashboard comes alive. Import from Excel or contacts — and earn +3 trial days.", 'members_add');
            }
            if ($day === 3 && $members < 10) {
                return $this->send($owner, 'd3_assist', "🙋 Want us to add your members for you?",
                    "Send a photo of your register or your Excel on WhatsApp and we'll import it the same day. Free during trial.", 'support_whatsapp');
            }
            if ($day === 3 && $members >= 10) {
                $body = $exp > 0
                    ? "$exp memberships at $gym expire this week. Send a WhatsApp reminder in one tap — members renew faster when reminded."
                    : "Nice — $members members are in. Create your plans and send your first reminder to unlock +4 trial days.";
                return $this->send($owner, 'd3_value', $exp > 0 ? "⏰ $exp renewals due this week" : "✅ $members members in — next step", $body, $exp > 0 ? 'members_expiring' : 'plans');
            }
            if ($day === 5) {
                $body = $rem > 0 || $dues > 0
                    ? "So far: $rem reminders sent, ₹" . number_format($dues) . " dues tracked, {$ledger['checkins']} check-ins. That's $gym running on autopilot."
                    : "You still have $bonus bonus days to unlock. Add members and send one reminder — see what GymXBook does for you.";
                return $this->send($owner, 'd5_ledger', "📊 Your GymXBook week so far", $body, 'dashboard');
            }
            if ($day === 7 && !empty($p['offer'])) {
                $pct = $p['offer']['percent'];
                return $this->send($owner, 'd7_offer', "🎁 {$pct}% off your first year — unlocked",
                    "Trial users get {$pct}% off any yearly plan. Valid only while your trial is active — it disappears after that.", 'subscription');
            }
            if ($left === 3) {
                $stop = $exp > 0 ? "$exp renewal reminders" : "automatic reminders and attendance";
                return $this->send($owner, 'l3_ending', "⏳ Trial ends in 3 days",
                    "On " . $p['ends_at'] . " $stop stop for $gym. Pick a plan now and nothing pauses." . (!empty($p['offer']) ? " Your {$p['offer']['percent']}% offer ends the same day." : ''), 'subscription');
            }
            if ($left === 1) {
                return $this->send($owner, 'l1_tomorrow', "⚠️ Last full day of your trial",
                    "Tomorrow $gym goes read-only: you'll see " . ($dues > 0 ? "₹" . number_format($dues) . " in dues" : "your dues") . " but can't act on them. Choose a plan today.", 'subscription');
            }
            if ($left === 0) {
                return $this->send($owner, 'l0_today', "🚨 Trial ends tonight",
                    "After midnight, adding members, renewals and reminders pause. $members members, $rem reminders, " . ($dues > 0 ? "₹" . number_format($dues) . " dues" : "all your data") . " — keep it running.", 'subscription');
            }
            return false;
        }

        $ends = $p['ends_at'] ? \Carbon\Carbon::parse($p['ends_at'], 'Asia/Kolkata')->startOfDay() : null;
        $past = $ends ? $ends->diffInDays(now('Asia/Kolkata')->startOfDay()) : 0;

        if ($phase === 'readonly') {
            if ($past === 1) {
                return $this->send($owner, 'p1_readonly', "⏸️ $gym is paused",
                    ($dues > 0 ? "₹" . number_format($dues) . " in dues is waiting and reminders are off." : "Reminders and renewals are off.") . " Your data is safe for 7 days. Choose a plan to resume.", 'subscription');
            }
            if ($past === 3) {
                return $this->send($owner, 'p3_readonly', "📉 $exp renewals slipping",
                    "$exp memberships expired or expire this week with no reminder sent. Every day paused is money left on the table.", 'subscription');
            }
            if ($past === 6) {
                return $this->send($owner, 'p6_lastday', "🔒 Locks tomorrow",
                    "Tomorrow $gym locks. Nothing is deleted — but you'll lose access to $members members' records until you choose a plan.", 'subscription');
            }
            return false;
        }

        if ($phase === 'locked') {
            if ($past === 14) {
                return $this->send($owner, 'p14_winback', "👋 $gym is waiting",
                    "$members members, $rem reminders and your plans are exactly as you left them. Come back any time — pick a plan and continue.", 'subscription');
            }
            if ($past === 30) {
                return $this->send($owner, 'p30_final', "Still managing $gym on paper?",
                    "Your GymXBook setup is intact. One plan, and dues, reminders and attendance are back the same minute.", 'subscription');
            }
        }
        return false;
    }

    private function send(User $owner, string $key, string $title, string $body, string $route): bool
    {
        $event = 'nudge:' . $key;
        if ($this->trial->hasEvent($owner, $event)) return false;
        if (!$this->trial->logEvent($owner, $event, 'nudge')) return false;

        $this->delivery->notifyGymOwner((int) $owner->id, $title, $body, 'engagement', ['route' => $route, 'trial_nudge' => $key]);

        if (Setting::getValue('trial_nudge_whatsapp', 1, '0') == '1' && $owner->phone_number) {
            try {
                $wa = new WhatsAppService();
                $template = (string) (env('WHATSAPP_TRIAL_NUDGE_TEMPLATE') ?: 'gxb_trial_nudge');
                $wa->sendTemplate($owner->phone_number, $template, 'en', [
                    'name'  => $this->first($owner->name),
                    'line1' => $this->stripEmoji($title),
                    'line2' => $body,
                ], 0, $owner->name);
            } catch (\Throwable $e) {
                Log::warning('Trial nudge WhatsApp failed', ['owner' => $owner->id, 'error' => $e->getMessage()]);
            }
        }
        return true;
    }

    private function gymName(User $owner): string
    {
        $n = (string) Setting::getValue('company_name', (int) $owner->id, '');
        return $n !== '' ? $n : 'your gym';
    }

    private function first(?string $name): string
    {
        $name = trim((string) $name);
        return $name === '' ? 'there' : explode(' ', $name)[0];
    }

    private function stripEmoji(string $s): string
    {
        return trim(preg_replace('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $s));
    }
}
