<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'branded_app_id')) {
            Schema::table('users', function (Blueprint $table) {
                // Gym owner (type=admin) -> branded app they use. Lets the backend
                // serve branded update config even for app builds that do not
                // send a package name (already delivered white-label apps).
                $table->unsignedBigInteger('branded_app_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'branded_app_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('branded_app_id');
            });
        }
    }
};
