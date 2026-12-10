<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-app "Delete account" (App Store 5.1.1(v) / Play Store account-deletion policy).
 *
 * Soft delete: login is disabled immediately (is_active = false) and the
 * request time is recorded. Data is kept so support can restore the account
 * during the grace period; a later purge job can use this column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'deletion_requested_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('deletion_requested_at')->nullable()->after('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'deletion_requested_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('deletion_requested_at');
            });
        }
    }
};
