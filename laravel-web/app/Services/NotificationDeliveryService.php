<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class NotificationDeliveryService
{
    /**
     * Deliver a private in-app/FCM notification to exactly one user.
     * Used for member-specific events such as an assigned diet plan.
     *
     * parent_id is intentionally 0 so the row is visible ONLY to the target
     * user (their scope matches on user_id) and never to the gym owner
     * (owner scope matches on parent_id IN gym ids OR user_id = owner).
     */
    public function notifyUser(int $userId, string $title, string $message, string $type = 'info', array $data = []): void
    {
        try {
            $notificationId = DB::table('app_notifications')->insertGetId([
                'parent_id' => 0,
                'user_id' => $userId,
                'title' => $title,
                'message' => $message,
                'type' => $type,
            ]);

            app(FcmPushService::class)->sendToUser($userId, $title, $message, array_merge($data, [
                'notification_id' => $notificationId,
                'type' => $type,
                'route' => 'my_diet',
            ]));
        } catch (\Throwable $e) {
            \Log::warning('User notification delivery failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Replace broadcast placeholders per recipient:
     *   {gym}  → business name (settings.company_name) or owner name
     *   {name} → owner name
     * Returns [title, message].
     */
    public static function personalize(string $title, string $message, \App\Models\User $gym): array
    {
        if (!str_contains($title . $message, '{')) {
            return [$title, $message];
        }
        $business = (string) (\App\Models\Setting::getValue('company_name', (int) $gym->id, $gym->name) ?: $gym->name);
        $map = ['{gym}' => $business, '{name}' => (string) $gym->name];
        return [strtr($title, $map), strtr($message, $map)];
    }

    public function notifyGymOwner(int $gymOwnerId, string $title, string $message, string $type = 'info', array $data = []): void
    {
        $notificationId = 0;
        try {
            // User-specific Super Admin notification. parent_id must be 0 so
            // members scoped to this gym do not see Gym Owner-only messages.
            $notificationId = DB::table('app_notifications')->insertGetId([
                'parent_id' => 0,
                'user_id' => $gymOwnerId,
                'title' => $title,
                'message' => $message,
                'type' => $type,
            ]);
        } catch (\Throwable $e) {
            // e.g. emoji on a non-utf8mb4 table — never let the DB row block the push.
            \Log::warning('Notification row insert failed', ['gym_id' => $gymOwnerId, 'error' => $e->getMessage()]);
        }
        try {
            app(FcmPushService::class)->sendToUser($gymOwnerId, $title, $message, array_merge($data, [
                'notification_id' => $notificationId,
                'type' => $type,
                'route' => 'notifications',
            ]));
        } catch (\Throwable $e) {
            \Log::warning('Notification delivery failed', ['gym_id' => $gymOwnerId, 'error' => $e->getMessage()]);
        }
    }
}
