<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Production `whatsapp_logs` was created from an older schema and is missing
 * columns the current WhatsAppService writes ("Unknown column 'message'" in
 * laravel.log — logging silently failed, messages were still sent).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_logs')) return;

        Schema::table('whatsapp_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('whatsapp_logs', 'to_name')) {
                $table->string('to_name', 120)->nullable()->after('to_number');
            }
            if (!Schema::hasColumn('whatsapp_logs', 'template_name')) {
                $table->string('template_name', 100)->nullable()->after('to_name');
            }
            if (!Schema::hasColumn('whatsapp_logs', 'message')) {
                $table->text('message')->nullable()->after('template_name');
            }
            if (!Schema::hasColumn('whatsapp_logs', 'message_id')) {
                $table->string('message_id', 100)->nullable()->after('message');
            }
            if (!Schema::hasColumn('whatsapp_logs', 'status')) {
                $table->string('status', 30)->default('sent')->after('message_id');
            }
            if (!Schema::hasColumn('whatsapp_logs', 'response')) {
                $table->text('response')->nullable()->after('status');
            }
            if (!Schema::hasColumn('whatsapp_logs', 'sender_phone_number_id')) {
                $table->string('sender_phone_number_id', 50)->nullable()->after('response');
            }
        });
    }

    public function down(): void
    {
        // Columns are additive repairs; nothing to roll back safely.
    }
};
