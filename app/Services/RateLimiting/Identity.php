<?php

namespace App\Services\RateLimiting;

use App\Models\ApiKey;
use App\Models\User;

/**
 * The thing a rate limit is counted against: an API key, a user or an IP.
 */
final readonly class Identity
{
    public function __construct(
        public string $type,
        public string $id,
        public string $label,
    ) {}

    public static function user(User $user): self
    {
        return new self('user', (string) $user->getKey(), $user->name.' ('.$user->email.')');
    }

    public static function apiKey(ApiKey $key): self
    {
        $owner = $key->user?->name ?? 'unknown user';

        return new self('key', (string) $key->getKey(), $key->name.' — '.$owner);
    }

    public static function ip(string $ip): self
    {
        return new self('ip', $ip, 'Anonymous '.$ip);
    }

    public function key(): string
    {
        return $this->type.':'.$this->id;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function split(string $key): array
    {
        $parts = explode(':', $key, 2);

        return [$parts[0] ?? 'unknown', $parts[1] ?? 'unknown'];
    }
}
