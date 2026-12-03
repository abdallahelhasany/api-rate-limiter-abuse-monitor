<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Small SQL helpers that keep reporting queries portable across the demo
 * SQLite database and the MySQL deployment the migrations target.
 */
class Sql
{
    public static function hourBucket(string $column): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m-%d %H:00:00', {$column})",
            'mysql', 'mariadb' => "date_format({$column}, '%Y-%m-%d %H:00:00')",
            'pgsql' => "to_char({$column}, 'YYYY-MM-DD HH24:00:00')",
            default => $column,
        };
    }

    public static function hourBucketFormat(): string
    {
        return 'Y-m-d H:00:00';
    }
}
