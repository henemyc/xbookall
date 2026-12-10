<?php

namespace App\Http\Controllers;

use App\Console\Commands\AutoCheckout;
use App\Console\Commands\EnquiryFollowupReminder;
use App\Console\Commands\ExpirePaymentLinks;
use App\Services\ScheduledNotificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Runs the Laravel scheduler from a plain HTTP request, for shared hosts
 * whose cron panel offers "Request URL" (MilesWeb, Hostinger, …).
 *
 * The URL carries a secret key. It is CRON_KEY from .env when set, otherwise
 * derived from APP_KEY so the feature works without editing .env.
 * Only the scheduler (`schedule:run`) is ever executed — nothing from the
 * request is passed to the console, so the endpoint cannot run arbitrary commands.
 */
class SchedulerController extends BaseController
{
    /** GET /cron/run?key=… — called every minute by the host's cron. */
    public function run(Request $request, ScheduledNotificationService $pushes): Response
    {
        if (!hash_equals($this->secret(), (string) $request->query('key', ''))) {
            abort(403, 'Invalid cron key');
        }

        // NOTE: we do NOT use `schedule:run` here. It spawns a separate PHP
        // process per job, which shared hosts block from web requests (FAIL).
        // Instead the same jobs from routes/console.php run in-process, with
        // cache throttles that mirror their intervals. Works at any cron interval.
        $lines = [];

        // 1) Scheduled Super Admin pushes — every hit.
        $lines[] = 'Scheduled notifications dispatched: ' . $pushes->dispatchDue();

        // 2) Attendance auto-checkout — at most every 15 minutes.
        $lines[] = $this->throttled('attendance:auto-checkout', 15 * 60, fn () => $this->runCommand(AutoCheckout::class));

        // 3) Expire stale payment links — hourly.
        $lines[] = $this->throttled('payments:expire-links', 60 * 60, fn () => $this->runCommand(ExpirePaymentLinks::class));

        // 4) Enquiry follow-up reminders — once per day, first hit at/after 09:00 IST.
        if (now('Asia/Kolkata')->format('H:i') >= '09:00') {
            $lines[] = $this->oncePerDay('enquiries:remind', fn () => $this->runCommand(EnquiryFollowupReminder::class));
        } else {
            $lines[] = 'enquiries:remind: waiting for 09:00 IST';
        }

        // 5) Gym-owner engagement pushes (expiring members, subscription countdown,
        //    inactive owners, weekly/monthly summaries) — once per day at/after 09:30 IST.
        if (now('Asia/Kolkata')->format('H:i') >= '09:30') {
            $lines[] = $this->oncePerDay('engagement:push', fn () => app(\App\Services\EngagementPushService::class)->runDaily());
        } else {
            $lines[] = 'engagement:push: waiting for 09:30 IST';
        }

        // 6) Guided-trial nudges (day-indexed, once each) — daily at/after 10:00 IST.
        if (now('Asia/Kolkata')->format('H:i') >= '10:00') {
            $lines[] = $this->oncePerDay('trial:nudge', fn () => app(\App\Services\TrialNudgeService::class)->runDaily());
        } else {
            $lines[] = 'trial:nudge: waiting for 10:00 IST';
        }

        $lines[] = now()->format('Y-m-d H:i:s T');

        return response(implode("\n", $lines), 200)->header('Content-Type', 'text/plain');
    }

    /** GET /cron/key — Super Admin only: shows the URL to paste into the cron panel. */
    public function key(): Response
    {
        $text = "Your cron URL (paste into cPanel / MilesWeb → Cron Jobs → Request URL, every 1–5 minutes):\n\n"
            . url('/cron/run') . '?key=' . $this->secret() . "\n";

        return response($text, 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Execute a console command class in-process. The HTTP kernel never loads
     * the artisan command list, so calling by name ("does not exist") fails;
     * instantiating the class and running it with an in-memory output works
     * everywhere. Returns the command's printed output.
     */
    private function runCommand(string $class): string
    {
        // Shared hosts often run an optimized/authoritative Composer classmap
        // that does not know about files added after the last dump-autoload.
        // If the class is not autoloadable, include its file directly.
        if (!class_exists($class)) {
            $file = app_path('Console/Commands/' . class_basename($class) . '.php');
            if (is_file($file)) {
                require_once $file;
            }
            if (!class_exists($class)) {
                throw new \RuntimeException("Command file missing on server: app/Console/Commands/" . class_basename($class) . ".php");
            }
        }

        /** @var \Illuminate\Console\Command $command */
        $command = app($class);
        $command->setLaravel(app());
        $output = new BufferedOutput();
        $command->run(new ArrayInput([]), $output);
        return $output->fetch();
    }

    /** Run $job at most once per $seconds; returns a one-line status. */
    private function throttled(string $name, int $seconds, \Closure $job): string
    {
        $key = 'webcron:last:' . $name;
        $last = (int) Cache::get($key, 0);
        if ($last && (time() - $last) < $seconds) {
            return $name . ': skipped (ran ' . (int) ((time() - $last) / 60) . ' min ago)';
        }
        Cache::put($key, time(), now()->addDay());
        return $this->runJob($name, $job);
    }

    /** Run $job once per calendar day (IST); returns a one-line status. */
    private function oncePerDay(string $name, \Closure $job): string
    {
        $key = 'webcron:day:' . $name;
        $today = now('Asia/Kolkata')->toDateString();
        if (Cache::get($key) === $today) {
            return $name . ': already ran today';
        }
        Cache::put($key, $today, now()->addDays(2));
        return $this->runJob($name, $job);
    }

    private function runJob(string $name, \Closure $job): string
    {
        $t = microtime(true);
        try {
            $out = trim(preg_replace('/\s+/', ' ', (string) $job()));
            return sprintf('%s: OK %dms %s', $name, (microtime(true) - $t) * 1000, mb_substr($out, 0, 120));
        } catch (\Throwable $e) {
            Log::warning('Web cron job failed', ['job' => $name, 'error' => $e->getMessage()]);
            return $name . ': FAILED ' . mb_substr($e->getMessage(), 0, 120);
        }
    }

    private function secret(): string
    {
        $configured = (string) config('app.cron_key', '');
        if ($configured !== '') {
            return $configured;
        }
        return substr(hash('sha256', 'cron:' . (string) config('app.key')), 0, 20);
    }
}
