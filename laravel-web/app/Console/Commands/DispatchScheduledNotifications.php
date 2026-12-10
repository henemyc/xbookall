<?php

namespace App\Console\Commands;

use App\Services\ScheduledNotificationService;
use Illuminate\Console\Command;

/**
 * Sends Super Admin broadcasts whose scheduled time has arrived.
 * Also triggered lazily from admin page loads / dashboard API, so this
 * command only improves punctuality on hosts where the scheduler runs.
 */
class DispatchScheduledNotifications extends Command
{
    protected $signature = 'push:dispatch-scheduled';
    protected $description = 'Send scheduled Super Admin push notifications that are due';

    public function handle(ScheduledNotificationService $svc): int
    {
        $n = $svc->dispatchDue();
        $this->info("Dispatched {$n} scheduled notification(s).");
        return self::SUCCESS;
    }
}
