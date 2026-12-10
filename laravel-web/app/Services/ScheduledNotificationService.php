<?php

namespace App\Services;

use App\Models\ScheduledNotification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Sends Super Admin broadcasts whose scheduled time has arrived.
 *
 * Called from:
 *   - `php artisan push:dispatch-scheduled` (scheduler, every minute)
 *   - lazily via dispatchDueIfAny() on Super Admin page loads and the
 *     gym dashboard API, so it still works on hosts without cron.
 *
 * The lazy path is cheap: a cache key remembers the next due time, so no
 * DB query runs until a scheduled item is actually due.
 */
class ScheduledNotificationService
{
    private const NEXT_DUE_CACHE = 'scheduled_notifications_next_due_ts';

    /** Send everything that is due. Returns number of broadcasts sent. */
    public function dispatchDue(): int
    {
        if (!Schema::hasTable('scheduled_notifications')) {
            return 0;
        }

        // Prevent two overlapping runs (cron + lazy) from double-sending.
        $lock = Cache::lock('scheduled_notifications_dispatch', 120);
        if (!$lock->get()) {
            return 0;
        }

        $done = 0;
        try {
            $due = ScheduledNotification::due()->orderBy('scheduled_at')->limit(20)->get();
            foreach ($due as $item) {
                // Claim the row atomically so a parallel run skips it.
                $claimed = ScheduledNotification::where('id', $item->id)
                    ->where('status', ScheduledNotification::STATUS_PENDING)
                    ->update(['status' => 'sending']);
                if (!$claimed) {
                    continue;
                }
                try {
                    $count = $this->send($item);
                    $item->update([
                        'status'     => ScheduledNotification::STATUS_SENT,
                        'sent_count' => $count,
                        'sent_at'    => now(),
                        'error'      => null,
                    ]);
                    $done++;
                } catch (\Throwable $e) {
                    Log::warning('Scheduled notification failed', ['id' => $item->id, 'error' => $e->getMessage()]);
                    $item->update([
                        'status' => ScheduledNotification::STATUS_FAILED,
                        'error'  => mb_substr($e->getMessage(), 0, 255),
                    ]);
                }
            }
        } finally {
            $lock->release();
            $this->refreshNextDue();
        }

        return $done;
    }

    /** Cheap gate for request-time (lazy) dispatch. */
    public function dispatchDueIfAny(): void
    {
        try {
            $next = Cache::get(self::NEXT_DUE_CACHE);
            if ($next === null) {
                $next = $this->refreshNextDue();
            }
            if ($next === 0 || $next > time()) {
                return; // nothing scheduled, or not yet due
            }
            $this->dispatchDue();
        } catch (\Throwable $e) {
            Log::warning('Lazy scheduled dispatch error', ['error' => $e->getMessage()]);
        }
    }

    /** Recompute + cache the next pending time (0 = none). */
    public function refreshNextDue(): int
    {
        $ts = 0;
        if (Schema::hasTable('scheduled_notifications')) {
            $next = ScheduledNotification::pending()->min('scheduled_at');
            $ts = $next ? \Carbon\Carbon::parse($next)->timestamp : 0;
        }
        Cache::put(self::NEXT_DUE_CACHE, $ts, now()->addDay());
        return $ts;
    }

    /** Deliver one broadcast to its recipients. Returns gyms notified. */
    private function send(ScheduledNotification $item): int
    {
        $ids = collect($item->gym_ids ?: [])->map(fn ($id) => (int) $id)->filter()->unique();
        $gyms = User::where('type', 'admin')
            ->where('is_active', true)
            ->when($ids->isNotEmpty(), fn ($q) => $q->whereIn('id', $ids))
            ->get(['id', 'name']);

        $delivery = app(NotificationDeliveryService::class);
        $count = 0;
        foreach ($gyms as $gym) {
            [$title, $message] = NotificationDeliveryService::personalize($item->title, $item->message, $gym);
            $delivery->notifyGymOwner($gym->id, $title, $message, $item->type ?: 'info', [
                'source'   => 'super_admin',
                'category' => 'super_admin',
            ]);
            $count++;
        }

        if (class_exists(\App\Support\AdminSidebarBadges::class)) {
            \App\Support\AdminSidebarBadges::forget();
        }
        return $count;
    }
}
