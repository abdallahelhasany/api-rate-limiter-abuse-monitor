<?php

namespace App\Console\Commands;

use App\Services\RateLimiting\Contracts\CounterStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ResetRateLimits extends Command
{
    protected $signature = 'rate-limit:reset {identity? : Identity key such as key:3 or ip:203.0.113.9} {--group= : Only reset one endpoint group}';

    protected $description = 'Clear rate limit counters for one identity, or every counter when no identity is given';

    public function handle(CounterStore $store): int
    {
        $identity = $this->argument('identity');
        $group = $this->option('group');

        if ($identity === null) {
            $deleted = DB::table('rate_limit_counters')->delete();
            $this->info("Cleared {$deleted} counter(s).");

            return self::SUCCESS;
        }

        if (! str_contains($identity, ':')) {
            $this->error('Identity must look like key:3, user:1 or ip:203.0.113.9');

            return self::FAILURE;
        }

        $deleted = $store->reset($identity, $group);
        $this->info("Cleared {$deleted} counter(s) for {$identity}".($group ? " in group {$group}" : '').'.');

        return self::SUCCESS;
    }
}
