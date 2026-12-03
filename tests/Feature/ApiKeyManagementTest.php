<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRateLimitFixtures;
use Tests\TestCase;

class ApiKeyManagementTest extends TestCase
{
    use CreatesRateLimitFixtures, RefreshDatabase;

    public function test_a_member_sees_only_their_own_keys(): void
    {
        $plan = $this->makePlan();
        $member = $this->makeUser(plan: $plan);
        $other = $this->makeUser(plan: $plan);

        $mine = $this->makeKey($member, $plan, 'Mine');
        $theirs = $this->makeKey($other, $plan, 'Theirs');

        $this->actingAs($member)->get('/keys')
            ->assertOk()
            ->assertSee($mine['key']->name)
            ->assertDontSee($theirs['key']->name);
    }

    public function test_creating_a_key_shows_the_plaintext_once_and_stores_only_a_hash(): void
    {
        $plan = $this->makePlan();
        $member = $this->makeUser(plan: $plan);

        $response = $this->actingAs($member)->post('/keys', ['name' => 'CI runner']);

        $response->assertRedirect('/keys');
        $plaintext = session('new_key');

        $this->assertIsString($plaintext);
        $this->assertStringStartsWith('rl_', $plaintext);

        $stored = ApiKey::query()->where('name', 'CI runner')->firstOrFail();
        $this->assertSame(hash('sha256', $plaintext), $stored->key_hash);
        $this->assertNotSame($plaintext, $stored->key_hash);

        // The plaintext key works against the API.
        $this->withToken($plaintext)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('plan.slug', 'free');
    }

    public function test_a_member_cannot_attach_a_plan_to_their_key(): void
    {
        $free = $this->makePlan(slug: 'free');
        $enterprise = $this->makePlan(['default' => ['limit' => 999, 'window' => 60]], slug: 'enterprise');
        $member = $this->makeUser(plan: $free);

        $this->actingAs($member)->post('/keys', ['name' => 'Sneaky', 'plan_id' => $enterprise->id]);

        $stored = ApiKey::query()->where('name', 'Sneaky')->firstOrFail();
        $this->assertNull($stored->plan_id);
    }

    public function test_revoking_a_key_makes_it_stop_working(): void
    {
        $plan = $this->makePlan();
        $member = $this->makeUser(plan: $plan);
        $key = $this->makeKey($member, $plan);

        $this->withToken($key['plaintext'])->getJson('/api/v1/documents')->assertOk();

        $this->actingAs($member)->patch('/keys/'.$key['key']->id.'/revoke')->assertRedirect('/keys');

        $this->assertNotNull($key['key']->fresh()->revoked_at);
        $this->withToken($key['plaintext'])->getJson('/api/v1/documents')->assertStatus(401);
    }

    public function test_a_member_cannot_revoke_someone_elses_key(): void
    {
        $plan = $this->makePlan();
        $member = $this->makeUser(plan: $plan);
        $other = $this->makeUser(plan: $plan);
        $key = $this->makeKey($other, $plan);

        $this->actingAs($member)->patch('/keys/'.$key['key']->id.'/revoke')->assertForbidden();
        $this->assertNull($key['key']->fresh()->revoked_at);
    }
}
