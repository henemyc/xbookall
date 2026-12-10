<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Auto checkout members who forgot to check out.
 *
 *  - Today: any open record whose check-in is 4+ hours ago (IST) is closed
 *    at check-in + 4h (capped at 23:59:59).
 *  - Previous days: every open record is closed the same way.
 *
 * NOTE: the comparison is done against PHP's Asia/Kolkata "now" (bound as a
 * parameter) instead of MySQL NOW(), because the DB server may run in UTC
 * while checked_in_time is stored in IST.
 *
 * Scheduled every 15 minutes in routes/console.php.
 */
class AutoCheckout extends Command
{
    protected $signature = 'attendance:auto-checkout {--hours=4 : Hours after check-in to auto checkout}';
    protected $description = 'Auto checkout members who did not check out (default 4 hours after check-in)';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $now   = now('Asia/Kolkata');
        $today = $now->toDateString();
        $nowStr = $now->format('Y-m-d H:i:s');
        $addTime = sprintf('%02d:00:00', $hours);

        $this->info("Auto checkout ({$hours}h) — IST now {$nowStr}");

        try {
            // Today: open records with check-in >= N hours ago (IST).
            $todayCount = Attendance::where('date', $today)
                ->whereNull('checked_out_time')
                ->whereRaw("TIMESTAMPDIFF(MINUTE, CONCAT(date, ' ', checked_in_time), ?) >= ?", [$nowStr, $hours * 60])
                ->update([
                    'checked_out_time' => DB::raw("LEAST(ADDTIME(checked_in_time, '{$addTime}'), '23:59:59')"),
                    'notes'            => DB::raw("CONCAT(COALESCE(notes, ''), ' | Auto checkout after {$hours}h')"),
                    'status'           => 2,
                ]);

            // Previous days: close every open record.
            $previousCount = Attendance::where('date', '<', $today)
                ->whereNull('checked_out_time')
                ->update([
                    'checked_out_time' => DB::raw("LEAST(ADDTIME(checked_in_time, '{$addTime}'), '23:59:59')"),
                    'notes'            => DB::raw("CONCAT(COALESCE(notes, ''), ' | Auto checkout (missed)')"),
                    'status'           => 2,
                ]);

            $this->info("Completed! Today: {$todayCount}, Previous days: {$previousCount} auto checked out.");

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Error: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
