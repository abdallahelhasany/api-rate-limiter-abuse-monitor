<?php

namespace App\Services\RateLimiting;

use App\Models\Plan;
use App\Models\RequestLog;
use Illuminate\Http\Request;

class RequestRecorder
{
    public function record(
        Request $request,
        Identity $identity,
        ?Plan $plan,
        string $group,
        int $statusCode,
        RateLimitDecision $decision,
        bool $blocked,
    ): RequestLog {
        $apiKey = $request->attributes->get('api_key');
        $user = $request->attributes->get('rate_user');

        return RequestLog::create([
            'identity_type' => $identity->type,
            'identity_id' => $identity->id,
            'api_key_id' => $apiKey?->getKey(),
            'user_id' => $user?->getKey() ?? $apiKey?->user_id,
            'plan_id' => $plan?->getKey(),
            'group_key' => $group,
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
            'status_code' => $statusCode,
            'rate_limit' => $decision->limit,
            'rate_remaining' => $decision->remaining,
            'blocked' => $blocked,
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
