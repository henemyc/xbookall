<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guided trial ("earn your trial") foundation.
 *
 *  trial_events            – every milestone / extension / nudge per gym owner
 *  users.trial_days_earned – total bonus days granted through milestones
 *  users.trial_started_at  – when the trial began (register) so day-N nudges work
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('trial_events')) {
            Schema::create('trial_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();          // gym owner
                $table->string('event', 40)->index();                     // milestone key / nudge key
                $table->string('kind', 20)->default('milestone');        // milestone | nudge | phase
                $table->unsignedSmallInteger('days_awarded')->default(0);
                $table->json('meta')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['user_id', 'event']);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'trial_days_earned')) {
                $table->unsignedSmallInteger('trial_days_earned')->default(0)->after('trial_discount_used');
            }
            if (!Schema::hasColumn('users', 'trial_started_at')) {
                $table->timestamp('trial_started_at')->nullable()->after('trial_days_earned');
            }
        });

        // Back-fill trial_started_at for existing trial accounts from created_at.
        try {
            \Illuminate\Support\Facades\DB::table('users')
                ->where('type', 'admin')
                ->whereNull('trial_started_at')
                ->update(['trial_started_at' => \Illuminate\Support\Facades\DB::raw('created_at')]);
        } catch (\Throwable $e) {
            // non-fatal
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trial_events');
        Schema::table('users', function (Blueprint $table) {
            foreach (['trial_days_earned', 'trial_started_at'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
