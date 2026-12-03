<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\Plan;
use App\Services\RateLimiting\Identity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Works out who is calling: an API key, a signed-in user, or a bare IP.
 *
 * An invalid, revoked or expired key is rejected here with 401 so it never
 * reaches the limiter and never consumes quota.
 */
class ResolveApiIdentity
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?: $request->header('X-Api-Key');

        if (is_string($token) && $token !== '') {
            $apiKey = ApiKey::findByPlaintext($token);

            if ($apiKey === null || ! $apiKey->isActive()) {
                return response()->json([
                    'error' => 'invalid_api_key',
                    'message' => 'The API key is invalid, revoked or expired.',
                ], 401, ['WWW-Authenticate' => 'Bearer']);
            }

            // Touch the key at most once a minute: a write per request would
            // turn every API call into two writes.
            if ($apiKey->last_used_at === null || $apiKey->last_used_at->diffInSeconds(now()) >= 60) {
                $apiKey->forceFill([
                    'last_used_at' => now(),
                    'last_used_ip' => $request->ip(),
                ])->saveQuietly();
            }

            $request->attributes->set('api_key', $apiKey);
            $request->attributes->set('rate_user', $apiKey->user);

            $plan = $apiKey->plan ?? $apiKey->user->rateLimitPlan();
            $identity = config('rate_limits.identity_scope') === 'user'
                ? Identity::user($apiKey->user)
                : Identity::apiKey($apiKey);
        } elseif (($user = Auth::guard('web')->user()) !== null) {
            $request->attributes->set('rate_user', $user);
            $plan = $user->rateLimitPlan();
            $identity = Identity::user($user);
        } else {
            $plan = Plan::query()->where('slug', config('rate_limits.anonymous_plan'))->first()
                ?? Plan::defaultPlan();
            $identity = Identity::ip((string) $request->ip());
        }

        $request->attributes->set('rate_identity', $identity);
        $request->attributes->set('rate_plan', $plan);

        return $next($request);
    }
}
