<?php

namespace App\Services\RateLimiting;

use App\Services\RateLimiting\Contracts\CounterStore;
use Illuminate\Support\Facades\DB;

/**
 * Counter storage backed by a unique row per (identity, group, window).
 *
 * The whole check-and-increment is one statement, so concurrent requests
 * serialise inside the database instead of racing in PHP. SQLite and
 * PostgreSQL use ON CONFLICT ... RETURNING; MySQL and MariaDB use
 * LAST_INSERT_ID(hits + 1), which is connection-local and therefore safe.
 */
class DatabaseCounterStore implements CounterStore
{
    private const TABLE = 'rate_limit_counters';

    public function hit(string $identityKey, string $group, Window $window): int
    {
        [$type, $id] = Identity::split($identityKey);

        $insert = 'insert into '.self::TABLE
            .' (identity_type, identity_id, group_key, window_start, hits) values (?, ?, ?, ?, 1)';

        $bindings = [$type, $id, $group, $window->start->toDateTimeString()];

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $affected = DB::affectingStatement(
                $insert.' on duplicate key update hits = last_insert_id(hits + 1)',
                $bindings
            );

            // 1 = the row was inserted (first hit in this bucket). On update,
            // LAST_INSERT_ID(expr) carries the new hit count back to us.
            if ($affected === 1) {
                return 1;
            }

            return (int) DB::selectOne('select last_insert_id() as hits')->hits;
        }

        $row = DB::selectOne(
            $insert.' on conflict (identity_type, identity_id, group_key, window_start)'
            .' do update set hits = '.self::TABLE.'.hits + 1 returning hits',
            $bindings
        );

        return (int) $row->hits;
    }

    public function read(string $identityKey, string $group, Window $window): int
    {
        [$type, $id] = Identity::split($identityKey);

        return (int) DB::table(self::TABLE)
            ->where('identity_type', $type)
            ->where('identity_id', $id)
            ->where('group_key', $group)
            ->where('window_start', $window->start->toDateTimeString())
            ->value('hits');
    }

    public function reset(string $identityKey, ?string $group = null): int
    {
        [$type, $id] = Identity::split($identityKey);

        $query = DB::table(self::TABLE)
            ->where('identity_type', $type)
            ->where('identity_id', $id);

        if ($group !== null) {
            $query->where('group_key', $group);
        }

        return $query->delete();
    }
}
