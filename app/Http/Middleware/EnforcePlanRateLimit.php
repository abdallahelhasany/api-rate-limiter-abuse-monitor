<?php

namespace App\Http\Middleware;

use App\Services\Abuse\AbuseMonitor;
use App\Services\RateLimiting\RateLimitService;
use App\Services\RateLimiting\RequestRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the plan limit for one endpoint group and stamps every response
 * with the standard rate limit headers. Rejected requests are counted too.
 */
class EnforcePlanRateLimit
{
    public function __construct(
        private readonly RateLimitService $limiter,
        private readonly RequestRecorder $recorder,
        private readonly AbuseMonitor $abuse,
    ) {}

    public function handle(Request $request, Closure $next, string $group = 'default'): Response
    {
        $identity = $request->attributes->get('rate_identity');
        $plan = $request->attributes->get('rate_plan');

        if ($identity === null || $plan === null) {
            abort(500, 'Rate limit identity was not resolved before the limiter ran.');
        }

        $decision = $this->limiter->attempt($identity, $plan, $group);

        if (! $decision->allowed) {
            $this->recorder->record($request, $identity, $plan, $group, 429, $decision, true);
            $this->abuse->evaluate($identity);

            return response()->json($decision->toArray(), 429, array_merge(
                $decision->headers(),
                ['Retry-After' => (string) $decision->retryAfter],
            ));
        }

        $response = $next($request);

        foreach ($decision->headers() as $name => $value) {
            $response->headers->set($name, $value);
        }

        $this->recorder->record($request, $identity, $plan, $group, $response->getStatusCode(), $decision, false);

        return $response;
    }
}
