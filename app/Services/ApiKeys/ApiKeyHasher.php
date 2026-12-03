<?php

namespace App\Services\ApiKeys;

/**
 * API keys are 40 random alphanumeric characters, so a fast one-way hash is
 * appropriate: there is nothing to brute force. Passwords use bcrypt instead.
 */
class ApiKeyHasher
{
    public function hash(string $plaintext): string
    {
        return hash('sha256', $plaintext);
    }

    public function verify(string $plaintext, string $hash): bool
    {
        return hash_equals($hash, $this->hash($plaintext));
    }
}
