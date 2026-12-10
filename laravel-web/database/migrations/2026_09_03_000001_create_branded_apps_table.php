<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('branded_apps')) {
            return;
        }
        Schema::create('branded_apps', function (Blueprint $table) {
            $table->id();
            // Friendly label e.g. "Spartan Gym"
            $table->string('name', 120);
            // Android applicationId / iOS bundle id, e.g. com.spartangymcc.app
            $table->string('package_name', 191)->unique();
            $table->string('app_version', 30)->default('1.0.0');
            $table->string('download_url', 500)->nullable();
            $table->boolean('force_update')->default(false);
            $table->text('update_message')->nullable();
            // When inactive, the app falls back to the default (GymXBook) update config.
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branded_apps');
    }
};
