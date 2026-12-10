<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enquiry / lead management for gyms (web panel + app).
 *
 * enquiries          – one row per lead, with pipeline status & next follow-up
 * enquiry_followups  – timeline of calls / visits / notes per lead
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('enquiries')) {
            Schema::create('enquiries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('parent_id')->index();            // gym owner
                $table->string('name', 150);
                $table->string('phone', 20);
                $table->string('email', 150)->nullable();
                $table->enum('gender', ['male', 'female', 'other'])->nullable();
                $table->unsignedSmallInteger('age')->nullable();
                $table->string('address', 255)->nullable();

                // What they want
                $table->string('source', 40)->default('walk_in');            // walk_in, call, whatsapp, instagram, facebook, google, referral, website, other
                $table->string('referred_by', 150)->nullable();
                $table->unsignedBigInteger('interested_plan_id')->nullable(); // memberships.id
                $table->string('goal', 255)->nullable();                     // weight loss, muscle gain…
                $table->decimal('budget', 10, 2)->nullable();
                $table->date('expected_join_date')->nullable();
                $table->string('preferred_time', 40)->nullable();            // morning / evening / any

                // Pipeline
                $table->string('status', 30)->default('new')->index();       // new, contacted, follow_up, trial, negotiation, converted, lost
                $table->string('priority', 10)->default('warm');             // hot, warm, cold
                $table->timestamp('next_follow_up_at')->nullable()->index();
                $table->timestamp('last_contacted_at')->nullable();
                $table->unsignedInteger('followup_count')->default(0);
                $table->date('trial_start')->nullable();
                $table->date('trial_end')->nullable();
                $table->string('lost_reason', 60)->nullable();               // price, distance, joined_other, not_interested, no_response, other
                $table->text('notes')->nullable();

                // People
                $table->unsignedBigInteger('assigned_to')->nullable()->index(); // staff/trainer users.id
                $table->unsignedBigInteger('created_by')->nullable();

                // Conversion
                $table->unsignedBigInteger('converted_member_id')->nullable()->index();
                $table->timestamp('converted_at')->nullable();

                $table->timestamps();
                $table->softDeletes();

                $table->index(['parent_id', 'status']);
                $table->index(['parent_id', 'next_follow_up_at']);
                $table->index(['parent_id', 'phone']);
            });
        }

        if (!Schema::hasTable('enquiry_followups')) {
            Schema::create('enquiry_followups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('enquiry_id')->index();
                $table->unsignedBigInteger('parent_id')->index();
                $table->string('type', 20)->default('call');                 // call, whatsapp, visit, email, note
                $table->string('outcome', 30)->nullable();                   // interested, not_reachable, call_back, visited, trial_booked, not_interested, converted
                $table->text('remark')->nullable();
                $table->timestamp('next_follow_up_at')->nullable();
                $table->string('status_after', 30)->nullable();              // status the enquiry moved to (audit)
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('enquiry_followups');
        Schema::dropIfExists('enquiries');
    }
};
