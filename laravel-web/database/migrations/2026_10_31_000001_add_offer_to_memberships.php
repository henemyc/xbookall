<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plan-level offers: "1 month plan → +15 days free", "3 months → +1 month free".
 *
 * memberships.offer_bonus_days  – extra days added to expiry on purchase/renew (0 = no offer)
 * memberships.offer_label       – optional name shown to staff/member ("Diwali Offer")
 * memberships.offer_from/to     – optional validity window (dates, inclusive); null = always
 *
 * trainee_details.bonus_days_applied / offer_label – snapshot of what the member actually got,
 * so later edits to the plan never change existing expiries or reports.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('memberships')) {
            Schema::table('memberships', function (Blueprint $table) {
                if (!Schema::hasColumn('memberships', 'offer_bonus_days')) {
                    $table->unsignedInteger('offer_bonus_days')->default(0)->after('amount');
                }
                if (!Schema::hasColumn('memberships', 'offer_label')) {
                    $table->string('offer_label', 60)->nullable()->after('offer_bonus_days');
                }
                if (!Schema::hasColumn('memberships', 'offer_from')) {
                    $table->date('offer_from')->nullable()->after('offer_label');
                }
                if (!Schema::hasColumn('memberships', 'offer_to')) {
                    $table->date('offer_to')->nullable()->after('offer_from');
                }
            });
        }

        if (Schema::hasTable('trainee_details')) {
            Schema::table('trainee_details', function (Blueprint $table) {
                if (!Schema::hasColumn('trainee_details', 'bonus_days_applied')) {
                    $table->unsignedInteger('bonus_days_applied')->default(0)->after('membership_expiry_date');
                }
                if (!Schema::hasColumn('trainee_details', 'offer_label')) {
                    $table->string('offer_label', 60)->nullable()->after('bonus_days_applied');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('memberships')) {
            Schema::table('memberships', function (Blueprint $table) {
                foreach (['offer_bonus_days', 'offer_label', 'offer_from', 'offer_to'] as $c) {
                    if (Schema::hasColumn('memberships', $c)) $table->dropColumn($c);
                }
            });
        }
        if (Schema::hasTable('trainee_details')) {
            Schema::table('trainee_details', function (Blueprint $table) {
                foreach (['bonus_days_applied', 'offer_label'] as $c) {
                    if (Schema::hasColumn('trainee_details', $c)) $table->dropColumn($c);
                }
            });
        }
    }
};
