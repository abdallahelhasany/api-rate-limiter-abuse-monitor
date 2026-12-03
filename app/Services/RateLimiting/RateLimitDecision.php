<?php

namespace App\Services\RateLimiting;

use Carbon\CarbonImmutable;

final readonly class RateLimitDecision
{
    public function __construct(
        public bool $allowed,
        public string $group,
        public int $limit,
        public int $remaining,
        public int $hits,
        public CarbonImmutable $resetAt,
        public int $retryAfter,
        public int $windowSeconds,
    ) {}

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return [
            'X-RateLimit-Limit' => (string) $this->limit,
            'X-RateLimit-Remaining' => (string) $this->remaining,
            'X-RateLimit-Reset' => (string) $this->resetAt->getTimestamp(),
            'X-RateLimit-Group' => $this->group,
            'X-RateLimit-Policy' => $this->limit.';w='.$this->windowSeconds,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'error' => 'rate_limit_exceeded',
            'message' => "You have exceeded the {$this->limit} requests per {$this->windowSeconds} seconds allowed for the \"{$this->group}\" group.",
            'group' => $this->group,
            'limit' => $this->limit,
            'remaining' => $this->remaining,
            'reset' => $this->resetAt->getTimestamp(),
            'retry_after' => $this->retryAfter,
        ];
    }
}
