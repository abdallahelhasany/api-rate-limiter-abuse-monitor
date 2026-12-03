<?php

namespace Tests\Concerns;

use App\Models\ApiKey;
use App\Models\Plan;
use App\Models\User;
use App\Services\ApiKeys\ApiKeyIssuer;

trait CreatesRateLimitFixtures
{
    /**
     * @param  array<string, array{limit: int, window: int}>|null  $limits
     */
    protected function makePlan(?array $limits = null, bool $isDefault = false, string $slug = 'free'): Plan
    {
        return Plan::factory()->create([
            'slug' => $slug,
            'is_default' => $isDefault,
            'limits' => $limits ?? [
                'default' => ['limit' => 3, 'window' => 60],
                'search' => ['limit' => 2, 'window' => 60],
                'write' => ['limit' => 5, 'window' => 60],
                'export' => ['limit' => 1, 'window' => 60],
            ],
        ]);
    }

    protected function makeUser(string $role = 'member', ?Plan $plan = null): User
    {
        return User::factory()->create([
            'role' => $role,
            'plan_id' => $plan?->id,
        ]);
    }

    /**
     * @return array{key: ApiKey, plaintext: string}
     */
    protected function makeKey(User $user, ?Plan $plan = null, string $name = 'Test key'): array
    {
        $issued = app(ApiKeyIssuer::class)->issue($user, $name, $plan);

        return ['key' => $issued->apiKey, 'plaintext' => $issued->plaintext];
    }
}
