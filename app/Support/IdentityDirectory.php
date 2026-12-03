<?php

namespace App\Support;

use App\Models\ApiKey;
use App\Models\User;

/**
 * Turns "type:id" identity keys into readable labels for the dashboard.
 */
class IdentityDirectory
{
    /**
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    public function labels(array $keys): array
    {
        $wanted = ['user' => [], 'key' => [], 'ip' => []];

        foreach ($keys as $key) {
            [$type, $id] = explode(':', $key, 2) + [1 => ''];
            if (array_key_exists($type, $wanted)) {
                $wanted[$type][] = $id;
            }
        }

        $labels = [];

        if ($wanted['user'] !== []) {
            foreach (User::query()->whereIn('id', $wanted['user'])->get() as $user) {
                $labels['user:'.$user->id] = $user->name.' ('.$user->email.')';
            }
        }

        if ($wanted['key'] !== []) {
            $apiKeys = ApiKey::query()->with('user')->whereIn('id', $wanted['key'])->get();
            foreach ($apiKeys as $apiKey) {
                $labels['key:'.$apiKey->id] = $apiKey->name.' — '.($apiKey->user?->name ?? 'unknown user');
            }
        }

        foreach ($wanted['ip'] as $ip) {
            $labels['ip:'.$ip] = 'Anonymous '.$ip;
        }

        return $labels;
    }

    public function label(string $key): string
    {
        return $this->labels([$key])[$key] ?? $key;
    }
}
