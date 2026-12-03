@extends('layouts.app')

@section('title', 'Overview')

@section('content')
    @php
        $blockRate = $totalRequests > 0 ? round($blockedRequests / $totalRequests * 100, 1) : 0.0;
    @endphp

    <div class="page-head">
        <div>
            <h1>Traffic overview</h1>
            <p class="subtitle">
                Last 24 hours · {{ number_format($activeIdentities) }} active {{ Str::plural('identity', $activeIdentities) }}
                · generated {{ $now->format('H:i') }} UTC
            </p>
        </div>
        <a href="{{ route('docs') }}" class="btn btn-secondary">API reference</a>
    </div>

    <div class="cards">
        <div class="card">
            <div class="kpi-label">Requests</div>
            <div class="kpi-value">{{ number_format($totalRequests) }}</div>
            <div class="kpi-label">across every plan and group</div>
        </div>
        <div class="card">
            <div class="kpi-label">Blocked</div>
            <div class="kpi-value">{{ number_format($blockedRequests) }}</div>
            <div class="kpi-label">rejected with 429</div>
        </div>
        <div class="card">
            <div class="kpi-label">Block rate</div>
            <div class="kpi-value">{{ $blockRate }}%</div>
            <div class="kpi-label">of all traffic</div>
        </div>
        <div class="card">
            <div class="kpi-label">Open flags</div>
            <div class="kpi-value">{{ number_format($openFlagCount) }}</div>
            <div class="kpi-label">unresolved abuse signals</div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <h2>Requests and blocks</h2>
                <p class="card-sub">Hourly buckets over the last 24 hours, UTC</p>
            </div>
        </div>
        <x-traffic-chart :series="$series" />
    </div>

    <div class="grid-2 section">
        <div class="card">
            <div class="card-head">
                <div>
                    <h2>Top consumers</h2>
                    <p class="card-sub">Ranked by request volume</p>
                </div>
            </div>

            @if($top->isEmpty())
                <div class="empty">No API traffic recorded yet.</div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Identity</th>
                            <th class="num">Requests</th>
                            <th class="num">Blocked</th>
                            <th class="num">Block rate</th>
                            <th>Last seen</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($top as $row)
                            @php
                                $key = $row->identity_type.':'.$row->identity_id;
                                $share = $row->total > 0 ? round($row->blocked_count / $row->total * 100) : 0;
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('identities.show', ['type' => $row->identity_type, 'id' => $row->identity_id]) }}">
                                        {{ $labels[$key] ?? $row->identity_id }}
                                    </a>
                                    <span class="badge" style="margin-left:6px">{{ $row->identity_type }}</span>
                                </td>
                                <td class="num">{{ number_format($row->total) }}</td>
                                <td class="num">{{ number_format($row->blocked_count) }}</td>
                                <td class="num">{{ $share }}%</td>
                                <td class="muted small nowrap">{{ \Illuminate\Support\Carbon::parse($row->last_seen)->diffForHumans(short: true) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="card">
            <div class="card-head">
                <div>
                    <h2>Abuse signals</h2>
                    <p class="card-sub">Spikes and blocked bursts</p>
                </div>
                <span class="badge {{ $openFlagCount > 0 ? 'danger' : 'ok' }}">{{ $openFlagCount }} open</span>
            </div>

            @forelse($flags as $entry)
                @php $flag = $entry['flag']; @endphp
                <div class="flag">
                    <div class="flag-body">
                        <div class="inline">
                            <span class="badge {{ $flag->severity === 'high' ? 'danger' : 'warn' }}">{{ $flag->severity }}</span>
                            <span class="badge sky">{{ $flag->type === 'spike' ? 'rate spike' : 'blocked burst' }}</span>
                        </div>
                        <p class="flag-message">{{ $flag->message }}</p>
                        <div class="flag-meta">
                            <a href="{{ route('identities.show', ['type' => $flag->identity_type, 'id' => $flag->identity_id]) }}">{{ $entry['label'] }}</a>
                            · {{ $flag->detected_at->diffForHumans(short: true) }}
                        </div>
                    </div>
                </div>
            @empty
                <div class="empty">Nothing flagged. Traffic is within each identity's normal range.</div>
            @endforelse
        </div>
    </div>

    <div class="card section">
        <div class="card-head">
            <div>
                <h2>Traffic by endpoint group</h2>
                <p class="card-sub">Limits are applied per group, so a strict export limit never blocks document reads</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Group</th>
                    <th>Endpoints</th>
                    <th class="num">Requests</th>
                    <th class="num">Blocked</th>
                </tr>
                </thead>
                <tbody>
                @foreach($groups as $group)
                    <tr>
                        <td><span class="badge brand">{{ $group->group_key }}</span></td>
                        <td class="muted small">{{ config('rate_limits.groups.'.$group->group_key.'.description') }}</td>
                        <td class="num">{{ number_format($group->total) }}</td>
                        <td class="num">{{ number_format($group->blocked_count) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
