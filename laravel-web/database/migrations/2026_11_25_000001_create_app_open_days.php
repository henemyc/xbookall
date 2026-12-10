<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per gym per calendar day the owner/staff opened the app.
 * Powers the guided-trial milestone "Use the app on 7 different days".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_open_days')) return;

        Schema::create('app_open_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id');   // gym owner (staff roll up to owner)
            $table->unsignedBigInteger('user_id');    // who actually opened
            $table->date('day');
            $table->timestamp('created_at')->nullable();
            $table->unique(['owner_id', 'day']);
            $table->index(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_open_days');
    }
};
