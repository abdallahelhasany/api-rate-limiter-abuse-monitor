<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RateLimiting\RateLimitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __invoke(Request $request, RateLimitService $limiter): JsonResponse
    {
        $identity = $request->attributes->get('rate_identity');
        $plan = $request->attributes->get('rate_plan');
        $apiKey = $request->attributes->get('api_key');

        $limits = [];
        foreach (array_keys(config('rate_limits.groups')) as $group) {
            $state = $limiter->inspect($identity, $plan, $group);
            $limits[$group] = [
                'limit' => $state['limit'],
                'window' => $state['window'],
                'used' => $state['hits'],
                'remaining' => $state['remaining'],
                'reset' => $state['reset_at']->getTimestamp(),
            ];
        }

        return response()->json([
            'identity' => [
                'type' => $identity->type,
                'id' => $identity->id,
                'label' => $identity->label,
            ],
            'api_key' => $apiKey === null ? null : [
                'name' => $apiKey->name,
                'prefix' => $apiKey->masked(),
            ],
            'plan' => [
                'name' => $plan->name,
                'slug' => $plan->slug,
            ],
            'limits' => $limits,
        ]);
    }
}
