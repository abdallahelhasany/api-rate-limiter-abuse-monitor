<?php

namespace App\Services\ApiKeys;

use App\Models\ApiKey;

final readonly class IssuedApiKey
{
    public function __construct(
        public ApiKey $apiKey,
        public string $plaintext,
    ) {}
}
