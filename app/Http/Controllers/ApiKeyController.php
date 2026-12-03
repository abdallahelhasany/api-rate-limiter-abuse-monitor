<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreApiKeyRequest;
use App\Models\ApiKey;
use App\Models\Plan;
use App\Services\ApiKeys\ApiKeyIssuer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApiKeyController extends Controller
{
    public function __construct(private readonly ApiKeyIssuer $issuer) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $keys = ApiKey::query()
            ->with(['user', 'plan'])
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderByDesc('created_at')
            ->get();

        return view('keys.index', [
            'keys' => $keys,
            'plans' => Plan::query()->orderBy('id')->get(),
            'isAdmin' => $user->isAdmin(),
            'demoKeys' => config('demo.show_seeded_keys') ? config('demo.keys') : [],
        ]);
    }

    public function store(StoreApiKeyRequest $request): RedirectResponse
    {
        $user = $request->user();

        $plan = null;
        if ($user->isAdmin() && $request->filled('plan_id')) {
            $plan = Plan::query()->find($request->integer('plan_id'));
        }

        $expiresAt = $request->filled('expires_in_days')
            ? now()->addDays($request->integer('expires_in_days'))
            : null;

        $issued = $this->issuer->issue($user, $request->string('name')->toString(), $plan, $expiresAt);

        return redirect()
            ->route('keys.index')
            ->with('status', 'API key created. Copy it now: it is stored hashed and cannot be shown again.')
            ->with('new_key', $issued->plaintext)
            ->with('new_key_name', $issued->apiKey->name);
    }

    public function revoke(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $this->authorize('revoke', $apiKey);

        if ($apiKey->revoked_at !== null) {
            return redirect()->route('keys.index')->with('status', 'That key was already revoked.');
        }

        $apiKey->forceFill(['revoked_at' => now()])->save();

        return redirect()->route('keys.index')->with('status', 'Key "'.$apiKey->name.'" revoked. Requests with it now return 401.');
    }
}
