<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use App\Models\AppNotification;
use App\Models\ScheduledNotification;
use App\Models\User;
use App\Services\NotificationDeliveryService;
use App\Services\ScheduledNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class NotificationController extends BaseController
{
    /**
     * List all notifications across all gyms
     */
    public function index(Request $request)
    {
        $search = $request->get('search', '');
        $type = $request->get('type', '');

        $query = AppNotification::with('parent')
            ->orderBy('created_at', 'desc');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('message', 'like', "%{$search}%");
            });
        }

        if ($type) {
            $query->where('type', $type);
        }

        $notifications = $query->paginate(30);

        // Scheduled broadcasts: send anything that is due (works without cron),
        // then list upcoming + recent ones.
        $scheduled = collect();
        $scheduleReady = Schema::hasTable('scheduled_notifications');
        if ($scheduleReady) {
            app(ScheduledNotificationService::class)->dispatchDueIfAny();
            $scheduled = ScheduledNotification::orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderBy('scheduled_at', 'desc')
                ->limit(30)
                ->get();
        }

        $gyms = User::where('type', 'admin')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']);
        $recipients = $this->recipientDirectory();
        $tiers = collect($recipients)->pluck('tier')->filter()->unique()->values()->all();
        $cities = collect($recipients)->pluck('city')->filter()->unique()->sort()->values()->all();

        return view('admin.notifications.index', compact(
            'notifications', 'search', 'type', 'gyms', 'scheduled', 'scheduleReady', 'recipients', 'tiers', 'cities'
        ));
    }

    /**
     * Compact directory of every active gym for the Broadcast composer:
     * id, name, business name, city, tier, subscription status, member count,
     * installed platforms (push reachability), last login. Few grouped queries.
     */
    private function recipientDirectory(): array
    {
        $gyms = User::where('type', 'admin')->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone_number', 'subscription_tier_id', 'subscription_ends_at', 'subscription_expire_date', 'last_login_at', 'created_at']);
        if ($gyms->isEmpty()) {
            return [];
        }
        $ids = $gyms->pluck('id')->all();

        // Business name + city from settings (two keys, one query).
        $settings = [];
        if (Schema::hasTable('settings')) {
            \DB::table('settings')->whereIn('parent_id', $ids)->whereIn('name', ['company_name', 'company_city'])
                ->get(['parent_id', 'name', 'value'])
                ->each(function ($row) use (&$settings) { $settings[$row->parent_id][$row->name] = $row->value; });
        }

        // Tier names.
        $tierNames = [];
        if (Schema::hasTable('subscription_tiers')) {
            $tierNames = \DB::table('subscription_tiers')->pluck('name', 'id')->all();
        }

        // Member counts (current members only).
        $memberCounts = User::where('type', 'trainee')->whereIn('parent_id', $ids)
            ->selectRaw('parent_id, COUNT(*) as c')->groupBy('parent_id')->pluck('c', 'parent_id')->all();

        // Installed platforms per gym owner (push reachability).
        $platforms = [];
        if (Schema::hasTable('device_tokens')) {
            \DB::table('device_tokens')->whereIn('user_id', $ids)
                ->selectRaw('user_id, platform, COUNT(*) as c')->groupBy('user_id', 'platform')->get()
                ->each(function ($row) use (&$platforms) { $platforms[$row->user_id][] = strtolower((string) $row->platform); });
        }

        $today = now('Asia/Kolkata')->startOfDay();
        return $gyms->map(function ($g) use ($settings, $tierNames, $memberCounts, $platforms, $today) {
            $expiryRaw = $g->subscription_ends_at ?: $g->subscription_expire_date;
            $expiry = $expiryRaw ? \Carbon\Carbon::parse($expiryRaw)->endOfDay() : null;
            $daysLeft = $expiry ? (int) $today->diffInDays($expiry, false) : null;
            $status = 'active';
            if ($expiry && $expiry->lt($today)) {
                $status = 'expired';
            } elseif ($daysLeft !== null && $daysLeft <= 7) {
                $status = 'expiring';
            }
            $plats = array_values(array_unique($platforms[$g->id] ?? []));
            return [
                'id'        => $g->id,
                'name'      => $g->name,
                'business'  => $settings[$g->id]['company_name'] ?? $g->name,
                'city'      => trim((string) ($settings[$g->id]['company_city'] ?? '')),
                'email'     => $g->email,
                'phone'     => $g->phone_number,
                'tier'      => $g->subscription_tier_id ? ($tierNames[$g->subscription_tier_id] ?? null) : null,
                'status'    => $status,
                'days_left' => $daysLeft,
                'expiry'    => $expiry?->format('d M Y'),
                'members'   => (int) ($memberCounts[$g->id] ?? 0),
                'platforms' => $plats,                   // [] = app not installed → no push (in-app only)
                'last_login'=> $g->last_login_at ? \Carbon\Carbon::parse($g->last_login_at)->diffForHumans(null, true) : null,
                'joined'    => $g->created_at?->format('M Y'),
            ];
        })->values()->all();
    }

    /**
     * Send broadcast notification to all gyms
     */
    public function broadcast(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'type' => 'required|in:info,warning,error,success',
            'gym_ids' => 'nullable|array',
            'gym_ids.*' => 'integer|exists:users,id',
            'send_mode' => 'nullable|in:now,schedule',
            'scheduled_at' => 'nullable|date|required_if:send_mode,schedule',
        ]);

        // Send to all active gyms, or an explicitly selected set of active gyms.
        $selectedGymIds = collect($request->input('gym_ids', []))->filter()->map(fn ($id) => (int) $id)->unique()->values();

        // ---- Schedule for later ----
        if ($request->input('send_mode') === 'schedule') {
            if (!Schema::hasTable('scheduled_notifications')) {
                return back()->with('error', 'Scheduling is not ready: run System Update (migration) first.')->withInput();
            }
            // datetime-local has no zone → interpret in app timezone (Asia/Kolkata).
            $when = \Carbon\Carbon::parse($request->input('scheduled_at'), config('app.timezone'));
            if ($when->lte(now()->addMinute())) {
                return back()->with('error', 'Scheduled time must be at least a few minutes in the future.')->withInput();
            }
            ScheduledNotification::create([
                'title'        => $request->title,
                'message'      => $request->message,
                'type'         => $request->type,
                'gym_ids'      => $selectedGymIds->isNotEmpty() ? $selectedGymIds->all() : null,
                'scheduled_at' => $when,
                'status'       => ScheduledNotification::STATUS_PENDING,
                'created_by'   => auth()->id(),
            ]);
            app(ScheduledNotificationService::class)->refreshNextDue();

            return redirect()->route('admin.notifications.index')
                ->with('success', 'Notification scheduled for ' . $when->format('d M Y, h:i A') . ' (' . ($selectedGymIds->isNotEmpty() ? $selectedGymIds->count() . ' gyms' : 'all active gyms') . ').');
        }

        $gyms = User::where('type', 'admin')
            ->where('is_active', true)
            ->when($selectedGymIds->isNotEmpty(), fn ($q) => $q->whereIn('id', $selectedGymIds))
            ->get();

        $count = 0;
        $delivery = app(NotificationDeliveryService::class);
        foreach ($gyms as $gym) {
            [$title, $message] = NotificationDeliveryService::personalize($request->title, $request->message, $gym);
            $delivery->notifyGymOwner($gym->id, $title, $message, $request->type, [
                'source' => 'super_admin',
                'category' => 'super_admin',
            ]);
            $count++;
        }

        \App\Support\AdminSidebarBadges::forget();
        return redirect()->route('admin.notifications.index')
            ->with('success', "Notification sent to {$count} gyms");
    }

    /**
     * Delete notification
     */
    public function destroy(int $id)
    {
        $notification = AppNotification::findOrFail($id);
        $notification->delete();
        \App\Support\AdminSidebarBadges::forget();

        return redirect()->route('admin.notifications.index')
            ->with('success', 'Notification deleted');
    }

    /** Cancel a pending scheduled broadcast (kept in the list as cancelled). */
    public function cancelScheduled(int $id)
    {
        $item = ScheduledNotification::findOrFail($id);
        if ($item->status !== ScheduledNotification::STATUS_PENDING) {
            return back()->with('error', 'Only pending scheduled notifications can be cancelled.');
        }
        $item->update(['status' => ScheduledNotification::STATUS_CANCELLED]);
        app(ScheduledNotificationService::class)->refreshNextDue();
        return back()->with('success', 'Scheduled notification cancelled.');
    }

    /** Send a pending scheduled broadcast right now. */
    public function sendScheduledNow(int $id)
    {
        $item = ScheduledNotification::findOrFail($id);
        if ($item->status !== ScheduledNotification::STATUS_PENDING) {
            return back()->with('error', 'This notification is not pending.');
        }
        $item->update(['scheduled_at' => now()->subSecond()]);
        $svc = app(ScheduledNotificationService::class);
        $svc->refreshNextDue();
        $svc->dispatchDue();
        $item->refresh();
        return back()->with(
            $item->status === ScheduledNotification::STATUS_SENT ? 'success' : 'error',
            $item->status === ScheduledNotification::STATUS_SENT ? "Sent now to {$item->sent_count} gyms." : 'Send failed: ' . ($item->error ?: 'unknown error')
        );
    }

    /** Remove a scheduled entry from the list (sent/cancelled/failed, or pending). */
    public function destroyScheduled(int $id)
    {
        $item = ScheduledNotification::findOrFail($id);
        $item->delete();
        app(ScheduledNotificationService::class)->refreshNextDue();
        return back()->with('success', 'Scheduled notification removed.');
    }

    /**
     * Delete all notifications
     */
    public function destroyAll()
    {
        AppNotification::truncate();
        \App\Support\AdminSidebarBadges::forget();

        return redirect()->route('admin.notifications.index')
            ->with('success', 'All notifications deleted');
    }
}
