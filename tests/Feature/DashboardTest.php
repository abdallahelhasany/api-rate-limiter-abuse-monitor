<?php

namespace Tests\Feature;

use App\Models\AbuseFlag;
use App\Models\RequestLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRateLimitFixtures;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use CreatesRateLimitFixtures, RefreshDatabase;

    private function traffic(string $type, string $id, int $total, int $blocked = 0): void
    {
        for ($i = 0; $i < $total; $i++) {
            RequestLog::create([
                'identity_type' => $type,
                'identity_id' => $id,
                'group_key' => 'default',
                'method' => 'GET',
                'path' => '/api/v1/documents',
                'status_code' => $i < $blocked ? 429 : 200,
                'rate_limit' => 30,
                'rate_remaining' => $i < $blocked ? 0 : 5,
                'blocked' => $i < $blocked,
                'ip' => '10.0.0.2',
                'created_at' => now()->subMinutes($i + 1),
            ]);
        }
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/keys')->assertRedirect('/login');
    }

    public function test_the_login_page_lists_the_demo_accounts(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('admin@example.com')
            ->assertSee('ops@example.com');
    }

    public function test_a_member_can_sign_in_and_see_the_overview(): void
    {
        $plan = $this->makePlan();
        $user = $this->makeUser(plan: $plan);
        $this->traffic('user', (string) $user->id, 5, 2);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Traffic overview')
            ->assertSee('Top consumers')
            ->assertSee('Requests and blocks');
    }

    public function test_the_overview_shows_top_consumers_and_open_flags(): void
    {
        $plan = $this->makePlan();
        $admin = $this->makeUser('admin', $plan);
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        $this->traffic('key', (string) $key['key']->id, 12, 4);
        $this->traffic('ip', '203.0.113.50', 3, 1);

        AbuseFlag::create([
            'identity_type' => 'ip',
            'identity_id' => '203.0.113.50',
            'type' => 'spike',
            'severity' => 'high',
            'message' => 'Request rate spiked.',
            'observed' => 60,
            'baseline' => 3.0,
            'detected_at' => now(),
        ]);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('Test key')
            ->assertSee('Request rate spiked.')
            ->assertSee('Anonymous 203.0.113.50');
    }

    public function test_a_member_cannot_inspect_someone_elses_identity(): void
    {
        $plan = $this->makePlan();
        $member = $this->makeUser(plan: $plan);
        $other = $this->makeUser(plan: $plan);

        $this->actingAs($member)
            ->get('/dashboard/identities/user/'.$other->id)
            ->assertForbidden();

        $this->actingAs($member)
            ->get('/dashboard/identities/user/'.$member->id)
            ->assertOk();
    }

    public function test_a_member_cannot_open_plan_administration(): void
    {
        $plan = $this->makePlan();
        $member = $this->makeUser(plan: $plan);

        $this->actingAs($member)->get('/plans')->assertForbidden();
        $this->actingAs($member)->get('/plans/'.$plan->id.'/edit')->assertForbidden();
    }

    public function test_an_admin_can_update_plan_limits_and_the_next_request_uses_them(): void
    {
        $plan = $this->makePlan(['default' => ['limit' => 3, 'window' => 60]], slug: 'free');
        $admin = $this->makeUser('admin', $plan);
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        $limits = [];
        foreach (['default' => 9, 'search' => 8, 'write' => 7, 'export' => 6] as $group => $limit) {
            $limits[$group] = ['limit' => $limit, 'window' => 30];
        }

        $this->actingAs($admin)->put('/plans/'.$plan->id, [
            'name' => 'Free',
            'description' => 'Updated',
            'limits' => $limits,
        ])->assertRedirect('/plans');

        $plan->refresh();
        $this->assertSame(9, $plan->limits['default']['limit']);
        $this->assertSame(30, $plan->limits['default']['window']);

        $this->withToken($key['plaintext'])->getJson('/api/v1/documents')
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '9');
    }

    public function test_plan_validation_rejects_a_zero_limit(): void
    {
        $plan = $this->makePlan(slug: 'free');
        $admin = $this->makeUser('admin', $plan);

        $this->actingAs($admin)->put('/plans/'.$plan->id, [
            'name' => 'Free',
            'limits' => [
                'default' => ['limit' => 0, 'window' => 60],
                'search' => ['limit' => 10, 'window' => 60],
                'write' => ['limit' => 10, 'window' => 60],
                'export' => ['limit' => 10, 'window' => 60],
            ],
        ])->assertSessionHasErrors('limits.default.limit');
    }

    public function test_the_plans_page_shows_every_group_for_every_plan(): void
    {
        $plan = $this->makePlan(slug: 'free');
        $admin = $this->makeUser('admin', $plan);

        $this->actingAs($admin)->get('/plans')
            ->assertOk()
            ->assertSee('Plans and limits')
            ->assertSee('Export');
    }
}
