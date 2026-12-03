@extends('layouts.app')

@section('title', 'API keys')

@section('content')
    <div class="page-head">
        <div>
            <h1>API keys</h1>
            <p class="subtitle">Keys are stored as SHA-256 hashes. The plaintext is shown once, at creation.</p>
        </div>
    </div>

    @if(session('new_key'))
        <div class="alert alert-info">
            <strong>{{ session('new_key_name') }}</strong> — copy this key now, it cannot be shown again:
            <div style="margin-top:8px"><code class="code">{{ session('new_key') }}</code></div>
        </div>
    @endif

    <div class="grid-2">
        <div class="card">
            <div class="card-head">
                <div>
                    <h2>Issue a key</h2>
                    <p class="card-sub">{{ $isAdmin ? 'Administrators can attach any plan to a key.' : 'New keys inherit your plan.' }}</p>
                </div>
            </div>

            <form method="POST" action="{{ route('keys.store') }}">
                @csrf

                <div class="field">
                    <label for="name">Key name</label>
                    <input id="name" name="name" class="input" value="{{ old('name') }}" placeholder="Production server" required>
                    @error('name')<div class="field-error">{{ $message }}</div>@enderror
                </div>

                <div class="form-row">
                    @if($isAdmin)
                        <div class="field">
                            <label for="plan_id">Plan</label>
                            <select id="plan_id" name="plan_id" class="input">
                                <option value="">Owner's plan</option>
                                @foreach($plans as $plan)
                                    <option value="{{ $plan->id }}" @selected(old('plan_id') == $plan->id)>{{ $plan->name }}</option>
                                @endforeach
                            </select>
                            @error('plan_id')<div class="field-error">{{ $message }}</div>@enderror
                        </div>
                    @endif

                    <div class="field">
                        <label for="expires_in_days">Expires in (days)</label>
                        <input id="expires_in_days" name="expires_in_days" type="number" min="1" max="365" class="input" value="{{ old('expires_in_days') }}" placeholder="Never">
                        @error('expires_in_days')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Create key</button>
            </form>
        </div>

        <div class="card">
            <div class="card-head">
                <div>
                    <h2>Seeded demo keys</h2>
                    <p class="card-sub">Local demo data only — never reuse these outside this installation</p>
                </div>
            </div>

            @if(empty($demoKeys))
                <div class="empty">Demo keys are hidden in this environment.</div>
            @else
                <div class="stack">
                    @foreach($demoKeys as $demo)
                        <div>
                            <div class="small muted">{{ $demo['label'] }}</div>
                            <code class="code" style="display:inline-block;margin-top:4px">{{ $demo['plaintext'] }}</code>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="card section">
        <div class="card-head">
            <div>
                <h2>{{ $isAdmin ? 'All keys' : 'Your keys' }}</h2>
                <p class="card-sub">{{ $keys->count() }} {{ Str::plural('key', $keys->count()) }}</p>
            </div>
        </div>

        @if($keys->isEmpty())
            <div class="empty">No keys yet. Create one above.</div>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th>Prefix</th>
                        @if($isAdmin)<th>Owner</th>@endif
                        <th>Plan</th>
                        <th>Last used</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($keys as $key)
                        <tr>
                            <td>{{ $key->name }}</td>
                            <td><code class="code">{{ $key->masked() }}</code></td>
                            @if($isAdmin)<td class="muted small">{{ $key->user?->name }}</td>@endif
                            <td><span class="badge brand">{{ $key->plan?->name ?? $key->user?->rateLimitPlan()->name }}</span></td>
                            <td class="muted small">
                                {{ $key->last_used_at ? $key->last_used_at->diffForHumans(short: true) : 'never' }}
                                @if($key->last_used_ip)
                                    <span class="mono">· {{ $key->last_used_ip }}</span>
                                @endif
                            </td>
                            <td>
                                @if($key->revoked_at)
                                    <span class="badge danger">revoked</span>
                                @elseif($key->expires_at && $key->expires_at->isPast())
                                    <span class="badge warn">expired</span>
                                @else
                                    <span class="badge ok">active</span>
                                @endif
                            </td>
                            <td style="text-align:right">
                                @if(! $key->revoked_at)
                                    <form method="POST" action="{{ route('keys.revoke', $key) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-danger btn-sm">Revoke</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
