<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1) Emoji support for push notifications.
 *    app_notifications / notices were created with 3-byte utf8, so inserting
 *    a title like "🔥 Offer" threw "Incorrect string value" (or saved "?").
 *    The insert happens BEFORE the FCM call, so the push was silently lost.
 *    Convert those tables to utf8mb4.
 *
 * 2) Scheduled Super Admin broadcasts (push + in-app) — table only; dispatch
 *    is done by `push:dispatch-scheduled` (scheduler) and lazily on admin visits.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['app_notifications', 'notices', 'device_tokens'] as $table) {
            if (Schema::hasTable($table)) {
                try {
                    DB::statement("ALTER TABLE `{$table}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                } catch (\Throwable $e) {
                    // Non-MySQL or already converted — ignore.
                }
            }
        }

        if (!Schema::hasTable('scheduled_notifications')) {
            Schema::create('scheduled_notifications', function (Blueprint $table) {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->id();
                $table->string('title', 255);
                $table->text('message');
                $table->string('type', 20)->default('info');
                $table->json('gym_ids')->nullable();          // null = all active gyms
                $table->timestamp('scheduled_at');            // stored in UTC
                $table->string('status', 20)->default('pending'); // pending|sent|cancelled|failed
                $table->unsignedInteger('sent_count')->default(0);
                $table->timestamp('sent_at')->nullable();
                $table->string('error', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['status', 'scheduled_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_notifications');
    }
};
