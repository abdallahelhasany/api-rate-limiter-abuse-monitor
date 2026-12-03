<?php

namespace Tests\Unit;

use App\Services\ApiKeys\ApiKeyHasher;
use PHPUnit\Framework\TestCase;

class ApiKeyHasherTest extends TestCase
{
    public function test_the_same_key_hashes_the_same_way(): void
    {
        $hasher = new ApiKeyHasher;

        $this->assertSame($hasher->hash('rl_abc'), $hasher->hash('rl_abc'));
        $this->assertSame(64, strlen($hasher->hash('rl_abc')));
    }

    public function test_verification_rejects_a_different_key(): void
    {
        $hasher = new ApiKeyHasher;
        $hash = $hasher->hash('rl_abc');

        $this->assertTrue($hasher->verify('rl_abc', $hash));
        $this->assertFalse($hasher->verify('rl_abd', $hash));
    }
}
