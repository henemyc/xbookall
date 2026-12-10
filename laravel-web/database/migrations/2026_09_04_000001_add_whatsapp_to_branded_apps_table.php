<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-branded-app WhatsApp Cloud API sender.
 *
 * Supports both:
 *  - a second phone number inside the platform's own WABA (leave token blank →
 *    falls back to the global WHATSAPP_API_TOKEN), and
 *  - a completely separate WABA / Meta app (own token, own phone number id,
 *    own template names, own API version).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('branded_apps')) {
            return;
        }
        Schema::table('branded_apps', function (Blueprint $table) {
            if (!Schema::hasColumn('branded_apps', 'whatsapp_enabled')) {
                $table->boolean('whatsapp_enabled')->default(false)->after('notes');
            }
            if (!Schema::hasColumn('branded_apps', 'whatsapp_phone_number_id')) {
                $table->string('whatsapp_phone_number_id', 64)->nullable()->after('whatsapp_enabled');
            }
            if (!Schema::hasColumn('branded_apps', 'whatsapp_display_number')) {
                $table->string('whatsapp_display_number', 32)->nullable()->after('whatsapp_phone_number_id');
            }
            if (!Schema::hasColumn('branded_apps', 'whatsapp_waba_id')) {
                $table->string('whatsapp_waba_id', 64)->nullable()->after('whatsapp_display_number');
            }
            if (!Schema::hasColumn('branded_apps', 'whatsapp_access_token')) {
                // Encrypted with Crypt; null = use global token
                $table->text('whatsapp_access_token')->nullable()->after('whatsapp_waba_id');
            }
            if (!Schema::hasColumn('branded_apps', 'whatsapp_api_version')) {
                $table->string('whatsapp_api_version', 16)->nullable()->after('whatsapp_access_token');
            }
            if (!Schema::hasColumn('branded_apps', 'whatsapp_templates')) {
                // JSON: {"member_welcome":"...","member_renew":"...","member_expired":"...","otp":"..."}
                $table->text('whatsapp_templates')->nullable()->after('whatsapp_api_version');
            }
            if (!Schema::hasColumn('branded_apps', 'whatsapp_otp_from_branded')) {
                // false = login OTP still goes from the platform's own number
                $table->boolean('whatsapp_otp_from_branded')->default(false)->after('whatsapp_templates');
            }
        });

        // Record which sender each message went out from
        if (Schema::hasTable('whatsapp_logs')) {
            Schema::table('whatsapp_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('whatsapp_logs', 'sender_phone_number_id')) {
                    $table->string('sender_phone_number_id', 64)->nullable()->after('parent_id');
                }
                if (!Schema::hasColumn('whatsapp_logs', 'to_name')) {
                    $table->string('to_name', 120)->nullable()->after('to_number');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('branded_apps')) {
            Schema::table('branded_apps', function (Blueprint $table) {
                foreach (['whatsapp_enabled', 'whatsapp_phone_number_id', 'whatsapp_display_number', 'whatsapp_waba_id', 'whatsapp_access_token', 'whatsapp_api_version', 'whatsapp_templates', 'whatsapp_otp_from_branded'] as $col) {
                    if (Schema::hasColumn('branded_apps', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
        if (Schema::hasTable('whatsapp_logs') && Schema::hasColumn('whatsapp_logs', 'sender_phone_number_id')) {
            Schema::table('whatsapp_logs', function (Blueprint $table) {
                $table->dropColumn('sender_phone_number_id');
            });
        }
    }
};
