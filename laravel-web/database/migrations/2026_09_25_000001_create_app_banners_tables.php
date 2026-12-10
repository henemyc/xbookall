<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard hero slider banners (managed by Super Admin).
 *
 * app_banners       – one row per banner (image or text slide) with JSON targeting rules
 * app_banner_stats  – impressions / taps aggregated per banner per day (no per-user rows)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_banners')) {
            Schema::create('app_banners', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);                                  // internal label
                $table->enum('type', ['image', 'text'])->default('image');
                $table->string('image_path', 255)->nullable();                // uploads/banners/xxx.jpg
                $table->string('title', 120)->nullable();                     // text slide / overlay
                $table->string('subtitle', 255)->nullable();
                $table->string('button_label', 40)->nullable();
                $table->string('gradient', 40)->default('fire');              // text slide preset: fire|dark|purple|green|blue
                $table->string('icon', 60)->nullable();                       // material icon name for text slide
                $table->enum('action_type', ['none', 'route', 'url'])->default('none');
                $table->string('action_value', 255)->nullable();              // /subscription  or https://...
                $table->boolean('is_active')->default(true);
                $table->boolean('pinned')->default(false);                    // right after greeting
                $table->integer('sort_order')->default(0);
                $table->enum('frequency', ['always', 'daily', 'once'])->default('always');
                $table->boolean('dismissible')->default(false);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->json('targeting')->nullable();                        // see BannerService::matches()
                $table->timestamps();
                $table->index(['is_active', 'starts_at', 'ends_at']);
            });
        }

        if (!Schema::hasTable('app_banner_stats')) {
            Schema::create('app_banner_stats', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('banner_id');
                $table->date('day');
                $table->unsignedInteger('impressions')->default(0);
                $table->unsignedInteger('taps')->default(0);
                $table->unique(['banner_id', 'day']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_banner_stats');
        Schema::dropIfExists('app_banners');
    }
};
