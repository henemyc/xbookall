<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gym -> Gym "Refer & Earn".
 *
 * users.referral_code / referred_by_user_id / pending_credit_days
 * referrals         – one row per referred gym (pending → rewarded / revoked)
 * referral_rewards  – matrix: days earned for (referrer tier, purchased tier)
 * settings          – programme defaults (parent_id = 1)
 *
 * Fully idempotent so it is safe whether or not sql_create_referrals.sql was
 * already imported via phpMyAdmin.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) users columns
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'referral_code')) {
                $col = $table->string('referral_code', 16)->nullable()->unique();
                if (Schema::hasColumn('users', 'acquisition_detail')) $col->after('acquisition_detail');
            }
            if (!Schema::hasColumn('users', 'referred_by_user_id')) {
                $table->unsignedBigInteger('referred_by_user_id')->nullable()->index()->after('referral_code');
            }
            if (!Schema::hasColumn('users', 'pending_credit_days')) {
                $table->integer('pending_credit_days')->default(0)->after('referred_by_user_id');
            }
        });

        // 2) referrals
        if (!Schema::hasTable('referrals')) {
            Schema::create('referrals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('referrer_user_id')->index();
                $table->unsignedBigInteger('referred_user_id')->unique();   // one referral per referred gym
                $table->string('code_used', 16)->nullable();
                $table->enum('status', ['pending', 'rewarded', 'revoked'])->default('pending')->index();

                // snapshot of how the reward was computed
                $table->string('referrer_tier_code', 32)->nullable();
                $table->string('purchased_tier_code', 32)->nullable();
                $table->string('billing_cycle', 32)->nullable();
                $table->integer('duration_months')->nullable();
                $table->integer('base_days')->default(0);
                $table->decimal('multiplier', 4, 2)->default(1.00);
                $table->integer('reward_days')->default(0);
                $table->boolean('applied_immediately')->default(true);      // false = banked in pending_credit_days
                $table->integer('referred_bonus_days')->default(0);
                $table->unsignedBigInteger('subscription_order_id')->nullable();

                $table->timestamp('rewarded_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        // 3) reward matrix
        if (!Schema::hasTable('referral_rewards')) {
            Schema::create('referral_rewards', function (Blueprint $table) {
                $table->increments('id');
                $table->string('referrer_tier_code', 32);
                $table->string('referred_tier_code', 32);
                $table->integer('days')->default(30);
                $table->timestamps();
                $table->unique(['referrer_tier_code', 'referred_tier_code'], 'referral_rewards_pair_unique');
            });
        }

        $now = now();
        $defaults = [
            ['bronze', 'bronze', 30], ['bronze', 'silver', 30], ['bronze', 'gold', 30],
            ['silver', 'bronze', 20], ['silver', 'silver', 30], ['silver', 'gold', 30],
            ['gold',   'bronze', 15], ['gold',   'silver', 20], ['gold',   'gold', 30],
        ];
        foreach ($defaults as [$a, $b, $days]) {
            $exists = DB::table('referral_rewards')->where('referrer_tier_code', $a)->where('referred_tier_code', $b)->exists();
            if (!$exists) {
                DB::table('referral_rewards')->insert([
                    'referrer_tier_code' => $a, 'referred_tier_code' => $b, 'days' => $days,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        // 4) programme settings (super admin, parent_id = 1) — never overwrite existing values
        if (Schema::hasTable('settings')) {
            $settings = [
                'referral_enabled'             => '1',
                'referral_yearly_multiplier'   => '2',
                'referral_referred_bonus_days' => '7',
                'referral_max_days_per_year'   => '365',
                'referral_share_text'          => 'Hey! I manage my gym with GymXBook – members, payments, WhatsApp reminders, everything in one app. Sign up with my code {code} and we both get free days: {link}',
            ];
            foreach ($settings as $name => $value) {
                $exists = DB::table('settings')->where('name', $name)->where('parent_id', 1)->exists();
                if (!$exists) {
                    DB::table('settings')->insert([
                        'name' => $name, 'value' => $value, 'parent_id' => 1,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('referral_rewards');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'pending_credit_days')) $table->dropColumn('pending_credit_days');
            if (Schema::hasColumn('users', 'referred_by_user_id')) $table->dropColumn('referred_by_user_id');
            if (Schema::hasColumn('users', 'referral_code')) {
                $table->dropUnique(['referral_code']);
                $table->dropColumn('referral_code');
            }
        });

        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('parent_id', 1)->whereIn('name', [
                'referral_enabled', 'referral_yearly_multiplier', 'referral_referred_bonus_days',
                'referral_max_days_per_year', 'referral_share_text', 'referral_play_store_url',
            ])->delete();
        }
    }
};
