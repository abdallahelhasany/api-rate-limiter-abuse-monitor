<?php

namespace App\Services\RateLimiting\Contracts;

use App\Services\RateLimiting\Window;

interface CounterStore
{
    /**
     * Atomically add one hit to the bucket and return the new total.
     *
     * The increment and the read must be a single operation: two requests
     * arriving at the same instant must never both observe the same count.
     */
    public function hit(string $identityKey, string $group, Window $window): int;

    /**
     * Current hits in a bucket without incrementing it.
     */
    public function read(string $identityKey, string $group, Window $window): int;

    /**
     * Remove every counter for an identity (all groups), or one group.
     */
    public function reset(string $identityKey, ?string $group = null): int;
}
