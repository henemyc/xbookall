<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Counts shown as badges in the Super Admin sidebar.
 * Cheap queries, cached for 60 seconds so every page load isn't hitting the DB.
 */
class AdminSidebarBadges
{
    public const CACHE_KEY = 'admin_sidebar_badges';

    public static function get(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 60, fn () => self::compute());
        } catch (\Throwable $e) {
            return self::compute();
        }
    }

    /** Call after actions that change counts (bug status update, system update run). */
    public static function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
        }
    }

    private static function compute(): array
    {
        return [
            'bugs'          => self::openBugReports(),
            'notifications' => self::unreadNotifications(),
            'system_update' => self::pendingMigrations(),
        ];
    }

    /** Bug reports still waiting for action (open + in progress). */
    private static function openBugReports(): int
    {
        try {
            if (!Schema::hasTable('bug_reports')) {
                return 0;
            }
            return (int) DB::table('bug_reports')->whereIn('status', ['open', 'in_progress'])->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Notifications sent to gyms that gyms haven't opened yet. */
    private static function unreadNotifications(): int
    {
        try {
            if (!Schema::hasTable('app_notifications')) {
                return 0;
            }
            return (int) DB::table('app_notifications')->where('is_read', 0)->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Migration files not yet recorded in the migrations table. */
    private static function pendingMigrations(): int
    {
        try {
            $files = File::glob(database_path('migrations/*.php')) ?: [];
            if (empty($files)) {
                return 0;
            }
            $names = array_map(fn ($f) => basename($f, '.php'), $files);
            if (!Schema::hasTable('migrations')) {
                return count($names);
            }
            $ran = DB::table('migrations')->pluck('migration')->map(fn ($m) => (string) $m)->all();
            return count(array_diff($names, $ran));
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
