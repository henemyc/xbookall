<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Member left" flow.
 *
 * A member who has left the gym keeps all history (payments, attendance,
 * invoices) but:
 *   - trainee_details.status = 4 (LEFT) with left_at / left_reason / left_note / left_by
 *   - users.type changes 'trainee' -> 'left_member' so every existing member
 *     query (counts, lists, reminders, reports, login) excludes them automatically
 *   - the phone number becomes available again for a new member
 * Rejoin reverses this (type back to 'trainee').
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainee_details', function (Blueprint $table) {
            if (!Schema::hasColumn('trainee_details', 'left_at')) {
                $table->timestamp('left_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('trainee_details', 'left_reason')) {
                $table->string('left_reason', 40)->nullable()->after('left_at');
            }
            if (!Schema::hasColumn('trainee_details', 'left_note')) {
                $table->string('left_note', 255)->nullable()->after('left_reason');
            }
            if (!Schema::hasColumn('trainee_details', 'left_by')) {
                $table->unsignedBigInteger('left_by')->nullable()->after('left_note');
            }
        });
    }

    public function down(): void
    {
        Schema::table('trainee_details', function (Blueprint $table) {
            foreach (['left_by', 'left_note', 'left_reason', 'left_at'] as $col) {
                if (Schema::hasColumn('trainee_details', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
