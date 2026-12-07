<?php

namespace Tests\Feature;

use App\Models\AbuseFlag;
use App\Models\RequestLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The two maintenance commands delete data. Both are documented in the README
 * and rate-limit:prune is scheduled daily, so the boundaries matter.
 */
class MaintenanceCommandsTest extends TestCase
{
    use RefreshDatabase;

    private function counter(string $id, string $group, int $hoursAgo, int $hits = 3): void
    {
        DB::table('rate_limit_counters')->insert([
            'identity_type' => 'key',
            'identity_id' => $id,
            'group_key' => $group,
            'window_start' => now()->subHours($hoursAgo)->startOfMinute(),
            'hits' => $hits,
        ]);
    }

    private function log(int $daysAgo): void
    {
        RequestLog::create([
            'identity_type' => 'key',
            'identity_id' => '1',
            'group_key' => 'default',
            'method' => 'GET',
            'path' => '/api/v1/documents',
            'status_code' => 200,
            'rate_limit' => 30,
            'rate_remaining' => 10,
            'blocked' => false,
            'ip' => '10.0.0.1',
            'created_at' => now()->subDays($daysAgo),
        ]);
    }

    private function flag(string $id, int $detectedDaysAgo, ?int $resolvedDaysAgo): AbuseFlag
    {
        return AbuseFlag::create([
            'identity_type' => 'key',
            'identity_id' => $id,
            'type' => 'spike',
            'severity' => 'medium',
            'message' => 'Spike.',
            'observed' => 40,
            'baseline' => 2.0,
            'detected_at' => now()->subDays($detectedDaysAgo),
            'resolved_at' => $resolvedDaysAgo === null ? null : now()->subDays($resolvedDaysAgo),
        ]);
    }

    public function test_prune_keeps_counters_from_the_current_window(): void
    {
        // A plan window can be up to 24 hours, so a counter opened yesterday
        // evening is still in use and must survive the daily prune.
        $this->counter('1', 'default', 2);
        $this->counter('1', 'search', 20);
        $this->counter('1', 'export', 25);

        $this->artisan('rate-limit:prune')->assertSuccessful();

        $this->assertDatabaseCount('rate_limit_counters', 2);
        $this->assertDatabaseHas('rate_limit_counters', ['identity_id' => '1', 'group_key' => 'default']);
        $this->assertDatabaseHas('rate_limit_counters', ['identity_id' => '1', 'group_key' => 'search']);
        $this->assertDatabaseMissing('rate_limit_counters', ['identity_id' => '1', 'group_key' => 'export']);
    }

    public function test_prune_honours_the_retention_option_for_request_logs(): void
    {
        $this->log(40);
        $this->log(31);
        $this->log(2);

        $this->artisan('rate-limit:prune', ['--days' => 30])->assertSuccessful();
        $this->assertDatabaseCount('request_logs', 1);

        // A shorter retention removes the 20 day old log and keeps the 2 day old one.
        $this->log(20);
        $this->artisan('rate-limit:prune', ['--days' => 10])->assertSuccessful();
        $this->assertDatabaseCount('request_logs', 1);
        $this->assertDatabaseMissing('request_logs', ['created_at' => now()->subDays(20)->toDateTimeString()]);
    }

    public function test_prune_only_deletes_flags_that_were_resolved(): void
    {
        $oldResolved = $this->flag('1', 40, 40);
        $recentResolved = $this->flag('2', 10, 2);
        $stillOpen = $this->flag('3', 40, null);

        $this->artisan('rate-limit:prune')->assertSuccessful();

        $this->assertDatabaseMissing('abuse_flags', ['id' => $oldResolved->id]);
        $this->assertDatabaseHas('abuse_flags', ['id' => $recentResolved->id]);
        $this->assertDatabaseHas('abuse_flags', ['id' => $stillOpen->id]);
    }

    public function test_prune_reports_what_it_removed(): void
    {
        $this->counter('1', 'default', 25);
        $this->log(40);
        $this->flag('1', 40, 40);

        $this->artisan('rate-limit:prune')
            ->expectsOutput('Pruned 1 counter(s), 1 request log(s) and 1 resolved flag(s).')
            ->assertSuccessful();
    }

    public function test_reset_clears_one_identity_and_can_be_narrowed_to_a_group(): void
    {
        $this->counter('1', 'default', 0);
        $this->counter('1', 'export', 0);
        $this->counter('2', 'default', 0);

        $this->artisan('rate-limit:reset', ['identity' => 'key:1', '--group' => 'export'])
            ->expectsOutput('Cleared 1 counter(s) for key:1 in group export.')
            ->assertSuccessful();

        $this->assertDatabaseCount('rate_limit_counters', 2);
        $this->assertDatabaseMissing('rate_limit_counters', ['identity_id' => '1', 'group_key' => 'export']);

        $this->artisan('rate-limit:reset', ['identity' => 'key:1'])
            ->expectsOutput('Cleared 1 counter(s) for key:1.')
            ->assertSuccessful();

        $this->assertDatabaseCount('rate_limit_counters', 1);
        $this->assertDatabaseHas('rate_limit_counters', ['identity_id' => '2']);
    }

    public function test_reset_without_an_identity_clears_every_counter(): void
    {
        $this->counter('1', 'default', 0);
        $this->counter('2', 'search', 0);

        $this->artisan('rate-limit:reset')
            ->expectsOutput('Cleared 2 counter(s).')
            ->assertSuccessful();

        $this->assertDatabaseCount('rate_limit_counters', 0);
    }

    public function test_reset_refuses_an_identity_without_a_type(): void
    {
        $this->counter('1', 'default', 0);

        $this->artisan('rate-limit:reset', ['identity' => 'key1'])
            ->expectsOutput('Identity must look like key:3, user:1 or ip:203.0.113.9')
            ->assertFailed();

        $this->assertDatabaseCount('rate_limit_counters', 1);
    }
}
