<?php

namespace App\Console\Commands;

use App\Services\Abuse\AbuseMonitor;
use Illuminate\Console\Command;

class ScanForAbuse extends Command
{
    protected $signature = 'abuse:scan';

    protected $description = 'Compare recent traffic with each identity baseline and flag spikes';

    public function handle(AbuseMonitor $monitor): int
    {
        $raised = $monitor->scan();

        $this->info("Abuse scan complete: {$raised} flag(s) raised.");

        return self::SUCCESS;
    }
}
