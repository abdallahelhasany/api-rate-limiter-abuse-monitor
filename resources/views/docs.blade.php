@extends('layouts.app')

@section('title', 'API reference')

@section('content')
    <div class="page-head">
        <div>
            <h1>API reference</h1>
            <p class="subtitle">Authenticate with an API key, then watch the limit headers on every response.</p>
        </div>
    </div>

    <div class="card">
        <h2>Authentication</h2>
        <p class="muted small" style="margin-top:6px">
            Send your key as a bearer token or in the <code class="code">X-Api-Key</code> header.
            Requests without a key fall back to a per-IP bucket on the free plan, so the demo works before you sign in.
        </p>
        <pre class="code-block" style="margin-top:14px"><code>curl -H "Authorization: Bearer $API_KEY" {{ url('/api/v1/documents') }}</code></pre>
    </div>

    <div class="card section">
        <h2>Endpoint groups</h2>
        <p class="muted small" style="margin-top:6px">Limits are counted per identity and per group, so one noisy endpoint cannot starve the rest of the API.</p>

        <div class="table-wrap" style="margin-top:14px">
            <table>
                <thead>
                <tr>
                    <th>Group</th>
                    <th>Endpoints</th>
                    @foreach($plans as $plan)
                        <th class="num">{{ $plan->name }}</th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td><span class="badge brand">default</span></td>
                    <td class="small"><code class="code">GET /api/v1/ping</code> <code class="code">GET /api/v1/me</code> <code class="code">GET /api/v1/documents</code></td>
                    @foreach($plans as $plan)
                        @php $rule = $plan->limitFor('default'); @endphp
                        <td class="num">{{ $rule['limit'] }}<span class="muted small"> / {{ $rule['window'] }}s</span></td>
                    @endforeach
                </tr>
                <tr>
                    <td><span class="badge brand">search</span></td>
                    <td class="small"><code class="code">GET /api/v1/search?q=policy</code></td>
                    @foreach($plans as $plan)
                        @php $rule = $plan->limitFor('search'); @endphp
                        <td class="num">{{ $rule['limit'] }}<span class="muted small"> / {{ $rule['window'] }}s</span></td>
                    @endforeach
                </tr>
                <tr>
                    <td><span class="badge brand">write</span></td>
                    <td class="small"><code class="code">POST /api/v1/documents</code></td>
                    @foreach($plans as $plan)
                        @php $rule = $plan->limitFor('write'); @endphp
                        <td class="num">{{ $rule['limit'] }}<span class="muted small"> / {{ $rule['window'] }}s</span></td>
                    @endforeach
                </tr>
                <tr>
                    <td><span class="badge brand">export</span></td>
                    <td class="small"><code class="code">GET /api/v1/reports/export</code></td>
                    @foreach($plans as $plan)
                        @php $rule = $plan->limitFor('export'); @endphp
                        <td class="num">{{ $rule['limit'] }}<span class="muted small"> / {{ $rule['window'] }}s</span></td>
                    @endforeach
                </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid-2-even section">
        <div class="card">
            <h2>Rate limit headers</h2>
            <p class="muted small" style="margin-top:6px">Every response, including 429s, carries the current bucket state.</p>
            <pre class="code-block" style="margin-top:14px"><code>X-RateLimit-Limit: 30
X-RateLimit-Remaining: 12
X-RateLimit-Reset: 1764761820
X-RateLimit-Policy: 30;w=60
X-RateLimit-Group: default</code></pre>
        </div>

        <div class="card">
            <h2>When the limit is exceeded</h2>
            <p class="muted small" style="margin-top:6px">The API answers 429 with the same headers plus <code class="code">Retry-After</code>.</p>
            <pre class="code-block" style="margin-top:14px"><code>HTTP/1.1 429 Too Many Requests
Retry-After: 42

{
  "error": "rate_limit_exceeded",
  "message": "You have exceeded the 30 requests per 60 seconds allowed for the \"default\" group.",
  "group": "default",
  "limit": 30,
  "remaining": 0,
  "reset": 1764761820,
  "retry_after": 42
}</code></pre>
        </div>
    </div>

    <div class="card section">
        <h2>Try it</h2>
        <pre class="code-block" style="margin-top:14px"><code># 1. See who you are and the current bucket for every group
curl -s -H "Authorization: Bearer $API_KEY" {{ url('/api/v1/me') }}

# 2. Spend the export budget (2 per minute on the free plan)
for i in $(seq 1 4); do
  curl -s -o /dev/null -w "%{http_code} " -H "Authorization: Bearer $API_KEY" {{ url('/api/v1/reports/export') }}
done

# 3. Search, then create a document
curl -s -H "Authorization: Bearer $API_KEY" "{{ url('/api/v1/search') }}?q=policy"
curl -s -X POST -H "Authorization: Bearer $API_KEY" -H "Content-Type: application/json" \
  -d '{"title":"Incident review","body":"Timeline and follow-ups."}' {{ url('/api/v1/documents') }}</code></pre>
        <p class="muted small" style="margin-top:12px">Sign in to see the seeded demo keys, or create your own on the <a href="{{ route('keys.index') }}">API keys</a> page.</p>
    </div>

    <div class="card section">
        <h2>Errors</h2>
        <div class="table-wrap" style="margin-top:12px">
            <table>
                <thead><tr><th>Status</th><th>Code</th><th>Meaning</th></tr></thead>
                <tbody>
                <tr><td><span class="badge danger">401</span></td><td><code class="code">invalid_api_key</code></td><td class="small">The key is unknown, revoked or expired.</td></tr>
                <tr><td><span class="badge warn">422</span></td><td><code class="code">missing_query</code></td><td class="small">Search called without <code class="code">?q=</code>, or validation failed.</td></tr>
                <tr><td><span class="badge danger">429</span></td><td><code class="code">rate_limit_exceeded</code></td><td class="small">The group budget is spent for the current window.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection
