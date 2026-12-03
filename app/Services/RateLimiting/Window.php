<?php

namespace App\Services\RateLimiting;

use Carbon\CarbonImmutable;

/**
 * A fixed time bucket, aligned to the Unix epoch so every app instance
 * computes the same bucket without coordination.
 */
final readonly class Window
{
    public function __construct(
        public CarbonImmutable $start,
        public int $seconds,
    ) {}

    public static function at(CarbonImmutable $moment, int $seconds): self
    {
        $seconds = max(1, $seconds);
        $aligned = intdiv($moment->getTimestamp(), $seconds) * $seconds;

        return new self(CarbonImmutable::createFromTimestamp($aligned), $seconds);
    }

    public function end(): CarbonImmutable
    {
        return $this->start->addSeconds($this->seconds);
    }

    public function secondsRemaining(CarbonImmutable $now): int
    {
        return max(0, $this->end()->getTimestamp() - $now->getTimestamp());
    }
}
