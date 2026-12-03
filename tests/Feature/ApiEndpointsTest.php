<?php

namespace Tests\Feature;

use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRateLimitFixtures;
use Tests\TestCase;

class ApiEndpointsTest extends TestCase
{
    use CreatesRateLimitFixtures, RefreshDatabase;

    public function test_the_document_list_is_paginated(): void
    {
        Document::factory()->count(12)->create();
        $plan = $this->makePlan(['default' => ['limit' => 50, 'window' => 60]]);
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        $this->withToken($key['plaintext'])->getJson('/api/v1/documents')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.page', 1);
    }

    public function test_search_requires_a_term_and_returns_matches(): void
    {
        Document::factory()->create(['title' => 'Access control policy']);
        Document::factory()->create(['title' => 'On-call runbook']);

        $plan = $this->makePlan();
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        $this->withToken($key['plaintext'])->getJson('/api/v1/search')
            ->assertStatus(422)
            ->assertJsonPath('error', 'missing_query');

        $this->withToken($key['plaintext'])->getJson('/api/v1/search?q=policy')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.title', 'Access control policy');
    }

    public function test_a_document_can_be_created_through_the_write_group(): void
    {
        $plan = $this->makePlan();
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        $this->withToken($key['plaintext'])->postJson('/api/v1/documents', [
            'title' => 'Incident review',
            'body' => 'Timeline and follow-ups.',
        ])->assertCreated()->assertJsonPath('data.title', 'Incident review');

        $this->assertDatabaseHas('documents', ['title' => 'Incident review']);

        $this->withToken($key['plaintext'])->postJson('/api/v1/documents', ['title' => ''])
            ->assertStatus(422);
    }

    public function test_export_summarises_documents(): void
    {
        Document::factory()->count(3)->create(['owner' => 'Security']);

        $plan = $this->makePlan();
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        $this->withToken($key['plaintext'])->getJson('/api/v1/reports/export')
            ->assertOk()
            ->assertJsonPath('documents.total', 3)
            ->assertJsonPath('documents.by_owner.0.owner', 'Security');
    }

    public function test_me_describes_the_identity_and_every_group_budget(): void
    {
        $plan = $this->makePlan();
        $key = $this->makeKey($this->makeUser(plan: $plan), $plan);

        $this->withToken($key['plaintext'])->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('identity.type', 'key')
            ->assertJsonPath('plan.slug', 'free')
            ->assertJsonPath('limits.default.limit', 3)
            ->assertJsonPath('limits.search.limit', 2)
            ->assertJsonStructure(['limits' => ['default', 'search', 'write', 'export']]);
    }

    public function test_the_docs_page_is_public_and_shows_the_group_table(): void
    {
        $this->makePlan(slug: 'free');

        $this->get('/docs')
            ->assertOk()
            ->assertSee('Endpoint groups')
            ->assertSee('X-RateLimit-Limit');
    }
}
