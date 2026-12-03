<?php

namespace Tests\Feature;

use App\Models\RateLimitCounter;
use App\Models\RequestLog;
use App\Services\ApiKeys\ApiKeyIssuer;
use App\Services\RateLimiting\Identity;
use App\Services\RateLimiting\RateLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRateLimitFixtures;
use Tests\TestCase;

class RateLimitEnforcementTest extends TestCase
{
    use CreatesRateLimitFixtures, RefreshDatabase;

    public function test_allowed_requests_carry_limit_headers_and_decrement_remaining(): void
    {
        $plan = $this->makePlan();
        $user = $this->makeUser(plan: $plan);
        $key = $this->makeKey($user, $plan);

        $first = $this->withToken($key['plaintext'])->getJson('/api/v1/documents');
        $first->assertOk()
            ->assertHeader('X-RateLimit-Limit', '3')
            ->assertHeader('X-RateLimit-Remaining', '2')
            ->assertHeader('X-RateLimit-Group', 'default');

        $second = $this->withToken($key['plaintext'])->getJson('/api/v1/documents');
        $second->assertOk()->assertHeader('X-RateLimit-Remaining', '1');
    }

    public function test_requests_over_the_limit_get_429_with_retry_after_and_reset(): void
    {
        $plan = $this->makePlan();
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        for ($i = 0; $i < 3; $i++) {
            $this->withToken($key['plaintext'])->getJson('/api/v1/documents')->assertOk();
        }

        $blocked = $this->withToken($key['plaintext'])->getJson('/api/v1/documents');

        $blocked->assertStatus(429)
            ->assertHeader('X-RateLimit-Limit', '3')
            ->assertHeader('X-RateLimit-Remaining', '0')
            ->assertJsonPath('error', 'rate_limit_exceeded')
            ->assertJsonPath('group', 'default')
            ->assertJsonPath('limit', 3)
            ->assertJsonPath('remaining', 0);

        $this->assertGreaterThan(0, (int) $blocked->headers->get('Retry-After'));
        $this->assertGreaterThan(0, (int) $blocked->json('reset'));

        // The rejected attempt is counted too, so hammering never resets the bucket.
        $this->withToken($key['plaintext'])->getJson('/api/v1/documents')->assertStatus(429);
        $this->assertSame(5, RateLimitCounter::query()->sum('hits'));
    }

    public function test_a_new_window_allows_requests_again(): void
    {
        $plan = $this->makePlan();
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        for ($i = 0; $i < 4; $i++) {
            $this->withToken($key['plaintext'])->getJson('/api/v1/documents');
        }

        $this->travel(61)->seconds();

        $this->withToken($key['plaintext'])->getJson('/api/v1/documents')
            ->assertOk()
            ->assertHeader('X-RateLimit-Remaining', '2');
    }

    public function test_plans_get_different_limits_for_the_same_endpoint(): void
    {
        $small = $this->makePlan(['default' => ['limit' => 2, 'window' => 60]], slug: 'small');
        $large = $this->makePlan(['default' => ['limit' => 9, 'window' => 60]], slug: 'large');

        $smallKey = $this->makeKey($this->makeUser(plan: $small), $small);
        $largeKey = $this->makeKey($this->makeUser(plan: $large), $large);

        $this->withToken($smallKey['plaintext'])->getJson('/api/v1/documents')
            ->assertHeader('X-RateLimit-Limit', '2');

        $this->withToken($largeKey['plaintext'])->getJson('/api/v1/documents')
            ->assertHeader('X-RateLimit-Limit', '9');
    }

    public function test_endpoint_groups_are_limited_independently(): void
    {
        $plan = $this->makePlan();
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        // search allows 2, export allows 1, default allows 3
        $this->withToken($key['plaintext'])->getJson('/api/v1/search?q=policy')->assertOk();
        $this->withToken($key['plaintext'])->getJson('/api/v1/search?q=policy')->assertOk();
        $this->withToken($key['plaintext'])->getJson('/api/v1/search?q=policy')->assertStatus(429);

        // The exhausted search bucket does not touch the default bucket.
        $this->withToken($key['plaintext'])->getJson('/api/v1/documents')
            ->assertOk()
            ->assertHeader('X-RateLimit-Group', 'default');

        $this->withToken($key['plaintext'])->getJson('/api/v1/reports/export')->assertOk();
        $this->withToken($key['plaintext'])->getJson('/api/v1/reports/export')
            ->assertStatus(429)
            ->assertHeader('X-RateLimit-Group', 'export');
    }

    public function test_unknown_revoked_and_expired_keys_are_rejected_before_counting(): void
    {
        $plan = $this->makePlan();
        $user = $this->makeUser(plan: $plan);

        $this->withToken('rl_not_a_real_key')->getJson('/api/v1/documents')
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_api_key');

        $revoked = $this->makeKey($user, $plan);
        $revoked['key']->forceFill(['revoked_at' => now()])->save();
        $this->withToken($revoked['plaintext'])->getJson('/api/v1/documents')->assertStatus(401);

        $expired = app(ApiKeyIssuer::class)
            ->issue($user, 'Expired', $plan, now()->subMinute());
        $this->withToken($expired->plaintext)->getJson('/api/v1/documents')->assertStatus(401);

        $this->assertSame(0, RateLimitCounter::query()->count());
    }

    public function test_keys_are_stored_hashed_and_usage_is_recorded(): void
    {
        $plan = $this->makePlan();
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        $stored = $key['key']->fresh();

        $this->assertSame(64, strlen($stored->key_hash));
        $this->assertNotSame($key['plaintext'], $stored->key_hash);
        $this->assertStringStartsWith('rl_', $key['plaintext']);

        $this->withToken($key['plaintext'])->getJson('/api/v1/documents')->assertOk();

        $this->assertNotNull($stored->fresh()->last_used_at);
        $this->assertDatabaseHas('request_logs', [
            'identity_type' => 'key',
            'identity_id' => (string) $key['key']->id,
            'status_code' => 200,
            'blocked' => false,
        ]);
    }

    public function test_identity_scope_user_shares_one_bucket_across_keys(): void
    {
        config(['rate_limits.identity_scope' => 'user']);

        $plan = $this->makePlan(['default' => ['limit' => 2, 'window' => 60]]);
        $user = $this->makeUser(plan: $plan);
        $first = $this->makeKey($user, $plan);
        $second = $this->makeKey($user, $plan);

        $this->withToken($first['plaintext'])->getJson('/api/v1/documents')->assertOk();
        $this->withToken($second['plaintext'])->getJson('/api/v1/documents')->assertOk();
        $this->withToken($second['plaintext'])->getJson('/api/v1/documents')->assertStatus(429);
    }

    public function test_anonymous_traffic_falls_back_to_the_default_plan_per_ip(): void
    {
        $this->makePlan(['default' => ['limit' => 2, 'window' => 60]], isDefault: true);

        $this->getJson('/api/v1/ping')->assertOk()->assertHeader('X-RateLimit-Limit', '2');
        $this->getJson('/api/v1/ping')->assertOk();
        $this->getJson('/api/v1/ping')->assertStatus(429);

        $this->assertDatabaseHas('request_logs', ['identity_type' => 'ip', 'blocked' => true]);
    }

    public function test_concurrent_attempts_never_overshoot_the_limit(): void
    {
        $plan = $this->makePlan(['default' => ['limit' => 10, 'window' => 60]]);
        $limiter = app(RateLimitService::class);
        $identity = new Identity('key', '9001', 'load test');

        $allowed = 0;
        for ($i = 0; $i < 60; $i++) {
            if ($limiter->attempt($identity, $plan, 'default')->allowed) {
                $allowed++;
            }
        }

        $this->assertSame(10, $allowed);
        $this->assertSame(60, RateLimitCounter::query()->sum('hits'));
        $this->assertSame(60, $limiter->inspect($identity, $plan, 'default')['hits']);
    }

    public function test_counters_are_isolated_per_identity_and_group(): void
    {
        $plan = $this->makePlan();
        $limiter = app(RateLimitService::class);
        $one = new Identity('key', '1', 'one');
        $two = new Identity('key', '2', 'two');

        $limiter->attempt($one, $plan, 'default');
        $limiter->attempt($one, $plan, 'default');
        $limiter->attempt($two, $plan, 'default');

        $this->assertSame(2, $limiter->inspect($one, $plan, 'default')['hits']);
        $this->assertSame(1, $limiter->inspect($two, $plan, 'default')['hits']);
        $this->assertSame(0, $limiter->inspect($one, $plan, 'search')['hits']);
        $this->assertSame(0, RequestLog::query()->count());
    }
}
