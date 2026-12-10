<?php

namespace App\Console\Commands;

use App\Models\Enquiry;
use App\Services\FcmPushService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every morning: push a "You have N follow-ups today (M overdue)" notification
 * to each gym's owner/staff app, and to the assigned staff member personally.
 */
class EnquiryFollowupReminder extends Command
{
    protected $signature = 'enquiries:remind {--dry : Print only, do not send}';
    protected $description = 'Push daily enquiry follow-up reminders to gym owners and assigned staff';

    public function handle(FcmPushService $push): int
    {
        if (!Schema::hasTable('enquiries')) {
            $this->warn('enquiries table missing');
            return self::SUCCESS;
        }

        $today = now('Asia/Kolkata');
        $rows = Enquiry::open()
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', $today->copy()->endOfDay())
            ->get(['id', 'parent_id', 'assigned_to', 'name', 'next_follow_up_at']);

        if ($rows->isEmpty()) {
            $this->info('Nothing due.');
            return self::SUCCESS;
        }

        $sent = 0;

        // Per gym
        foreach ($rows->groupBy('parent_id') as $gymId => $list) {
            $overdue = $list->filter(fn ($e) => $e->next_follow_up_at->lt($today->copy()->startOfDay()))->count();
            $dueToday = $list->count() - $overdue;
            $title = 'Enquiry follow-ups';
            $body  = ($dueToday ? "{$dueToday} due today" : '') . ($dueToday && $overdue ? ', ' : '') . ($overdue ? "{$overdue} overdue" : '') . '. Tap to open.';
            $this->line("Gym {$gymId}: {$body}");
            if (!$this->option('dry')) {
                $push->sendToGymUsers((int) $gymId, $title, $body, ['type' => 'enquiry_followups', 'route' => '/enquiries', 'due' => 'today']);
                $sent++;
            }
        }

        // Per assigned staff (only if not the owner — owner already got the gym summary)
        foreach ($rows->whereNotNull('assigned_to')->groupBy('assigned_to') as $userId => $list) {
            if ((int) $userId === (int) $list->first()->parent_id) continue;
            $names = $list->take(3)->pluck('name')->implode(', ');
            $more  = $list->count() > 3 ? ' +' . ($list->count() - 3) . ' more' : '';
            $this->line("Staff {$userId}: {$list->count()} follow-ups ({$names}{$more})");
            if (!$this->option('dry')) {
                $push->sendToUser((int) $userId, 'Your follow-ups today', "{$names}{$more}", ['type' => 'enquiry_followups', 'route' => '/enquiries', 'assigned_to' => (string) $userId]);
                $sent++;
            }
        }

        $this->info("Reminders sent: {$sent}");
        return self::SUCCESS;
    }
}
