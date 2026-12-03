<?php

namespace App\Services\RateLimiting;

use App\Models\Plan;
use App\Services\RateLimiting\Contracts\CounterStore;
use Carbon\CarbonImmutable;

class RateLimitService
{
    public function __construct(private readonly CounterStore $store) {}

    /**
     * Count this request and decide whether it may proceed.
     *
     * Every attempt is counted, including rejected ones, so a client that
     * keeps hammering a blocked endpoint keeps its bucket full instead of
     * resetting it.
     */
    public function attempt(Identity $identity, Plan $plan, string $group, ?CarbonImmutable $now = null): RateLimitDecision
    {
        $now ??= CarbonImmutable::now();
        $rule = $plan->limitFor($group);
        $window = Window::at($now, $rule['window']);

        $hits = $this->store->hit($identity->key(), $group, $window);
        $remaining = max(0, $rule['limit'] - $hits);
        $allowed = $hits <= $rule['limit'];

        return new RateLimitDecision(
            allowed: $allowed,
            group: $group,
            limit: $rule['limit'],
            remaining: $remaining,
            hits: $hits,
            resetAt: $window->end(),
            retryAfter: max(1, $window->secondsRemaining($now)),
            windowSeconds: $rule['window'],
        );
    }

    /**
     * Inspect the current bucket without consuming a request (dashboard use).
     *
     * @return array{limit: int, window: int, hits: int, remaining: int, reset_at: CarbonImmutable}
     */
    public function inspect(Identity $identity, Plan $plan, string $group, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $rule = $plan->limitFor($group);
        $window = Window::at($now, $rule['window']);
        $hits = $this->store->read($identity->key(), $group, $window);

        return [
            'limit' => $rule['limit'],
            'window' => $rule['window'],
            'hits' => $hits,
            'remaining' => max(0, $rule['limit'] - $hits),
            'reset_at' => $window->end(),
        ];
    }
}
