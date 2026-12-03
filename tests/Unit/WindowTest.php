<?php

namespace Tests\Unit;

use App\Services\RateLimiting\Window;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class WindowTest extends TestCase
{
    public function test_windows_are_aligned_to_the_epoch(): void
    {
        $moment = CarbonImmutable::createFromTimestamp(1764761837); // 2025-12-03 10:17:17 UTC

        $window = Window::at($moment, 60);

        $this->assertSame(1764761820, $window->start->getTimestamp());
        $this->assertSame(1764761880, $window->end()->getTimestamp());
        $this->assertSame(43, $window->secondsRemaining($moment));
    }

    public function test_two_moments_in_the_same_window_share_the_bucket(): void
    {
        $first = Window::at(CarbonImmutable::createFromTimestamp(1764761837), 60);
        $second = Window::at(CarbonImmutable::createFromTimestamp(1764761879), 60);

        $this->assertSame($first->start->getTimestamp(), $second->start->getTimestamp());
    }

    public function test_a_window_never_has_zero_length(): void
    {
        $window = Window::at(CarbonImmutable::now(), 0);

        $this->assertSame(1, $window->seconds);
    }
}
