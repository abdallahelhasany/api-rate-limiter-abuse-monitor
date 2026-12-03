<?php

namespace Tests\Feature;

use App\Models\AbuseFlag;
use App\Models\RequestLog;
use App\Services\Abuse\AbuseMonitor;
use App\Services\RateLimiting\Identity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbuseMonitorTest extends TestCase
{
    use RefreshDatabase;

    private function log(string $type, string $id, CarbonImmutable $at, bool $blocked = false): void
    {
        RequestLog::create([
            'identity_type' => $type,
            'identity_id' => $id,
            'group_key' => 'default',
            'method' => 'GET',
            'path' => '/api/v1/documents',
            'status_code' => $blocked ? 429 : 200,
            'rate_limit' => 30,
            'rate_remaining' => $blocked ? 0 : 10,
            'blocked' => $blocked,
            'ip' => '10.0.0.1',
            'created_at' => $at,
        ]);
    }

    public function test_a_sudden_spike_is_flagged_against_the_identity_baseline(): void
    {
        $now = CarbonImmutable::now();

        // Baseline: two requests per five minute window for the last hour.
        for ($i = 1; $i <= 12; $i++) {
            $this->log('key', '7', $now->subMinutes($i * 5)->subSeconds(30));
            $this->log('key', '7', $now->subMinutes($i * 5)->subSeconds(60));
        }

        // Recent window: 40 requests.
        for ($i = 0; $i < 40; $i++) {
            $this->log('key', '7', $now->subSeconds($i * 5));
        }

        $flags = app(AbuseMonitor::class)->evaluate(new Identity('key', '7', 'burst'), $now);

        $this->assertCount(1, $flags);
        $this->assertSame('spike', $flags[0]->type);
        $this->assertSame(40, $flags[0]->observed);
        $this->assertSame(2.0, $flags[0]->baseline);
    }

    public function test_normal_traffic_is_not_flagged(): void
    {
        $now = CarbonImmutable::now();

        for ($i = 1; $i <= 12; $i++) {
            $this->log('key', '8', $now->subMinutes($i * 5)->subSeconds(30));
        }

        for ($i = 0; $i < 2; $i++) {
            $this->log('key', '8', $now->subSeconds($i * 10));
        }

        $this->assertSame([], app(AbuseMonitor::class)->evaluate(new Identity('key', '8', 'calm'), $now));
    }

    public function test_a_burst_of_blocked_requests_is_flagged(): void
    {
        $now = CarbonImmutable::now();

        for ($i = 0; $i < 10; $i++) {
            $this->log('ip', '203.0.113.9', $now->subSeconds($i * 4), blocked: $i < 8);
        }

        $flags = app(AbuseMonitor::class)->evaluate(new Identity('ip', '203.0.113.9', 'abuser'), $now);

        $types = array_map(fn (AbuseFlag $flag) => $flag->type, $flags);

        $this->assertContains('blocked_burst', $types);
        $this->assertSame(8, $flags[0]->observed);
    }

    public function test_the_cooldown_stops_duplicate_flags(): void
    {
        $now = CarbonImmutable::now();

        for ($i = 0; $i < 30; $i++) {
            $this->log('key', '9', $now->subSeconds($i * 5));
        }

        $monitor = app(AbuseMonitor::class);
        $first = $monitor->evaluate(new Identity('key', '9', 'burst'), $now);
        $second = $monitor->evaluate(new Identity('key', '9', 'burst'), $now->addMinute());

        $this->assertCount(1, $first);
        $this->assertSame([], $second);
        $this->assertSame(1, AbuseFlag::query()->count());
    }

    public function test_the_scan_checks_every_active_identity(): void
    {
        $now = CarbonImmutable::now();

        for ($i = 0; $i < 40; $i++) {
            $this->log('key', '10', $now->subSeconds($i * 5));
        }

        $this->log('key', '11', $now->subSeconds(30));

        $raised = app(AbuseMonitor::class)->scan($now);

        $this->assertSame(1, $raised);
        $this->assertDatabaseHas('abuse_flags', ['identity_id' => '10', 'type' => 'spike']);
        $this->assertDatabaseMissing('abuse_flags', ['identity_id' => '11']);
    }

    public function test_the_abuse_scan_command_reports_what_it_raised(): void
    {
        $now = CarbonImmutable::now();

        for ($i = 0; $i < 40; $i++) {
            $this->log('key', '12', $now->subSeconds($i * 5));
        }

        $this->artisan('abuse:scan')
            ->expectsOutputToContain('1 flag(s) raised')
            ->assertSuccessful();
    }
}
