<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Permanently deletes a gym owner account and EVERYTHING that belongs to it.
 *
 * Used by:
 *   - the in-app "Delete Account" (Apple 5.1.1(v) requires real deletion and
 *     the phone/email must be reusable for a fresh signup afterwards)
 *   - Super Admin → Gym → Delete
 *
 * Strategy: delete child rows first by user ids (members/staff/trainers),
 * then every table that scopes by parent_id, then the users. Every table is
 * guarded with hasTable/hasColumn so old installs with missing tables work.
 * Runs inside one transaction; anything referential left behind is logged.
 *
 * Referral rows are kept but detached (the OTHER gym's reward history stays).
 */
class GymPurgeService
{
    /** Tables that carry the gym owner's id in `parent_id`. */
    private const PARENT_TABLES = [
        'invoice_items', // via invoices (handled first), kept for installs that have parent_id here
        'invoice_payments', 'invoices',
        'attendances', 'expenses', 'products', 'categories', 'types',
        'notice_boards', 'app_notifications',
        'assign_lockers', 'lockers',
        'events', 'event_types', 'memberships',
        'class_schedules', 'class_assigns', 'classes',
        'workouts', 'workout_activities', 'healths',
        'freeze_membership_logs', 'member_documents',
        'trainee_details', 'trainer_details',
        'member_diet_meals', 'member_diets', 'diet_template_meals', 'diet_templates',
        'enquiry_followups', 'enquiries',
        'subscription_orders', 'whatsapp_logs', 'activity_logs',
        'staff_role_permissions', 'staff_roles',
        'payment_gateway_settings', 'settings',
        'bug_reports', 'app_banner_stats', 'push_delivery_logs',
    ];

    /** Tables keyed by a user id (owner, members, staff, trainers). */
    private const USER_TABLES = [
        'device_tokens'            => 'user_id',
        'notification_preferences' => 'user_id',
        'web_login_tokens'         => 'user_id',
        'app_notifications'        => 'user_id',
        'trainee_details'          => 'user_id',
        'trainer_details'          => 'user_id',
        'healths'                  => 'user_id',
        'member_documents'         => 'user_id',
        'member_diets'             => 'user_id',
        'freeze_membership_logs'   => 'trainee_id',
        'workouts'                 => 'assign_id',
        'assign_lockers'           => 'user_id',
        'class_assigns'            => 'user_id',
        'attendances'              => 'user_id',
        'enquiries'                => 'assigned_to',
        'bug_reports'              => 'user_id',
        'push_delivery_logs'       => 'user_id',
        'activity_logs'            => 'user_id',
    ];

    /**
     * @return array{users:int, tables:array<string,int>}
     */
    public function purge(int $gymId): array
    {
        $owner = DB::table('users')->where('id', $gymId)->where('type', 'admin')->first();
        if (!$owner) {
            throw new \RuntimeException('Gym owner not found');
        }

        $stats = ['users' => 0, 'tables' => []];

        DB::transaction(function () use ($gymId, &$stats) {
            // Every account under this gym: members (incl. left), staff, trainers.
            $childIds = DB::table('users')->where('parent_id', $gymId)->pluck('id')->map(fn ($i) => (int) $i)->all();
            $allIds = array_values(array_unique(array_merge([$gymId], $childIds)));

            // 1) Invoice children by invoice id (invoice_items usually has no parent_id).
            if (Schema::hasTable('invoices')) {
                $invoiceIds = DB::table('invoices')->where('parent_id', $gymId)->pluck('id')->all();
                if ($invoiceIds) {
                    foreach (['invoice_items', 'invoice_payments'] as $t) {
                        if (Schema::hasTable($t) && Schema::hasColumn($t, 'invoice_id')) {
                            $stats['tables'][$t] = ($stats['tables'][$t] ?? 0) + DB::table($t)->whereIn('invoice_id', $invoiceIds)->delete();
                        }
                    }
                }
            }
            // Locker / class / enquiry children by parent row ids.
            $this->deleteChildrenOf('lockers', 'assign_lockers', 'locker_id', $gymId, $stats);
            $this->deleteChildrenOf('classes', 'class_schedules', 'classes_id', $gymId, $stats);
            $this->deleteChildrenOf('classes', 'class_assigns', 'classes_id', $gymId, $stats);
            $this->deleteChildrenOf('enquiries', 'enquiry_followups', 'enquiry_id', $gymId, $stats);
            $this->deleteChildrenOf('diet_templates', 'diet_template_meals', 'diet_template_id', $gymId, $stats);
            $this->deleteChildrenOf('member_diets', 'member_diet_meals', 'member_diet_id', $gymId, $stats);
            $this->deleteChildrenOf('staff_roles', 'staff_role_permissions', 'staff_role_id', $gymId, $stats);

            // 2) Rows keyed by any of the gym's user ids.
            foreach (self::USER_TABLES as $table => $col) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, $col)) {
                    $stats['tables'][$table] = ($stats['tables'][$table] ?? 0) + DB::table($table)->whereIn($col, $allIds)->delete();
                }
            }
            // Sanctum tokens for every account.
            if (Schema::hasTable('personal_access_tokens')) {
                $stats['tables']['personal_access_tokens'] = DB::table('personal_access_tokens')
                    ->where('tokenable_type', \App\Models\User::class)->whereIn('tokenable_id', $allIds)->delete();
            }

            // 3) Everything scoped by parent_id.
            foreach (self::PARENT_TABLES as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'parent_id')) {
                    $stats['tables'][$table] = ($stats['tables'][$table] ?? 0) + DB::table($table)->where('parent_id', $gymId)->delete();
                }
            }

            // 4) Referrals: detach instead of delete so the other party's history survives.
            if (Schema::hasTable('referrals')) {
                foreach (['referrer_user_id', 'referred_user_id'] as $col) {
                    if (Schema::hasColumn('referrals', $col)) {
                        DB::table('referrals')->where($col, $gymId)->update([$col => null]);
                    }
                }
            }
            // Branded app mapping (if this gym had a white-label build).
            if (Schema::hasTable('branded_apps') && Schema::hasColumn('branded_apps', 'user_id')) {
                DB::table('branded_apps')->where('user_id', $gymId)->update(['user_id' => null]);
            }

            // 5) Finally the accounts themselves (children first, then owner).
            if ($childIds) {
                $stats['users'] += DB::table('users')->whereIn('id', $childIds)->delete();
            }
            $stats['users'] += DB::table('users')->where('id', $gymId)->delete();
        });

        Log::info('Gym purged permanently', ['gym_id' => $gymId, 'stats' => $stats]);
        return $stats;
    }

    private function deleteChildrenOf(string $parentTable, string $childTable, string $fk, int $gymId, array &$stats): void
    {
        if (!Schema::hasTable($parentTable) || !Schema::hasTable($childTable) || !Schema::hasColumn($childTable, $fk) || !Schema::hasColumn($parentTable, 'parent_id')) {
            return;
        }
        $ids = DB::table($parentTable)->where('parent_id', $gymId)->pluck('id')->all();
        if ($ids) {
            $stats['tables'][$childTable] = ($stats['tables'][$childTable] ?? 0) + DB::table($childTable)->whereIn($fk, $ids)->delete();
        }
    }
}
