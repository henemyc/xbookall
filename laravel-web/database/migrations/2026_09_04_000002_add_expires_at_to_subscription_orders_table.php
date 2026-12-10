<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payment links created for subscription purchase are valid for 24 hours.
 * Stores the explicit expiry and closes any old unpaid links.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('subscription_orders')) {
            return;
        }

        if (!Schema::hasColumn('subscription_orders', 'expires_at')) {
            Schema::table('subscription_orders', function (Blueprint $table) {
                $table->timestamp('expires_at')->nullable()->after('link_url');
                $table->index(['status', 'expires_at']);
            });
        }

        // Backfill: links older than 24h that were never paid → EXPIRED
        DB::table('subscription_orders')
            ->whereIn('status', ['CREATED', 'ACTIVE'])
            ->where('created_at', '<', now()->subHours(24))
            ->update(['status' => 'EXPIRED', 'gateway_status' => 'EXPIRED']);

        // Give still-open links an explicit expiry
        DB::table('subscription_orders')
            ->whereIn('status', ['CREATED', 'ACTIVE'])
            ->whereNull('expires_at')
            ->update(['expires_at' => DB::raw('DATE_ADD(created_at, INTERVAL 24 HOUR)')]);
    }

    public function down(): void
    {
        if (Schema::hasTable('subscription_orders') && Schema::hasColumn('subscription_orders', 'expires_at')) {
            Schema::table('subscription_orders', function (Blueprint $table) {
                $table->dropIndex(['status', 'expires_at']);
                $table->dropColumn('expires_at');
            });
        }
    }
};
