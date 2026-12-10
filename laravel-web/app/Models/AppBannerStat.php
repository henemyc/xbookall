<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AppBannerStat extends Model
{
    protected $table = 'app_banner_stats';
    public $timestamps = false;
    protected $fillable = ['banner_id', 'day', 'impressions', 'taps'];

    /** Atomic per-day counter bump (single UPSERT, no per-user rows). */
    public static function bump(int $bannerId, string $column, int $by = 1): void
    {
        if (!in_array($column, ['impressions', 'taps'], true) || $by <= 0) return;
        $day = now('Asia/Kolkata')->toDateString();
        DB::statement(
            "INSERT INTO app_banner_stats (banner_id, day, {$column}) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE {$column} = {$column} + VALUES({$column})",
            [$bannerId, $day, $by]
        );
    }
}
