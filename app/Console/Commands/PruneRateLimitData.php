<?php

namespace App\Console\Commands;

use App\Models\AbuseFlag;
use App\Models\RequestLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneRateLimitData extends Command
{
    protected $signature = 'rate-limit:prune {--days=30 : Keep request logs for this many days}';

    protected $description = 'Delete expired counters, old request logs and resolved flags';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $counters = DB::table('rate_limit_counters')
            ->where('window_start', '<', now()->subDay())
            ->delete();

        $logs = RequestLog::query()->where('created_at', '<', $cutoff)->delete();

        $flags = AbuseFlag::query()
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '<', $cutoff)
            ->delete();

        $this->info("Pruned {$counters} counter(s), {$logs} request log(s) and {$flags} resolved flag(s).");

        return self::SUCCESS;
    }
}
