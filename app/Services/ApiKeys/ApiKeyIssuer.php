<?php

namespace App\Services\ApiKeys;

use App\Models\Plan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class ApiKeyIssuer
{
    public function __construct(private readonly ApiKeyHasher $hasher) {}

    public function issue(User $user, string $name, ?Plan $plan = null, ?CarbonInterface $expiresAt = null): IssuedApiKey
    {
        $plaintext = config('rate_limits.key_prefix').'_'.Str::random(40);

        $apiKey = $user->apiKeys()->create([
            'plan_id' => $plan?->getKey(),
            'name' => $name,
            'prefix' => substr($plaintext, 0, 11),
            'key_hash' => $this->hasher->hash($plaintext),
            'expires_at' => $expiresAt,
        ]);

        return new IssuedApiKey($apiKey, $plaintext);
    }
}
