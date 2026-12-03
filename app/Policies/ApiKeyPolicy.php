<?php

namespace App\Policies;

use App\Models\ApiKey;
use App\Models\User;

class ApiKeyPolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, ApiKey $apiKey): bool
    {
        return $user->isAdmin() || $apiKey->user_id === $user->id;
    }

    public function revoke(User $user, ApiKey $apiKey): bool
    {
        return $user->isAdmin() || $apiKey->user_id === $user->id;
    }
}
