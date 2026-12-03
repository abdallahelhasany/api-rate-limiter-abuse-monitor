@extends('layouts.app')

@section('title', 'Identity')

@section('content')
    @php
        $blockRate = $totalRequests > 0 ? round($blockedRequests / $totalRequests * 100, 1) : 0.0;
        $openFlags = $flags->whereNull('resolved_at')->count();
    @endphp

    <div class="breadcrumb">
        <a href="{{ route('dashboard') }}">Overview</a> / {{ $identity->label }}
    </div>

    <div class="page-head">
        <div>
            <h1>{{ $identity->label }}</h1>
            <p class="subtitle">
                <span class="badge brand">{{ $identity->type }}:{{ $identity->id }}</span>
                <span class="badge" style="margin-left:6px">{{ $plan->name }} plan</span>
            </p>
        </div>
    </div>

    <div class="cards">
        <div class="card">
            <div class="kpi-label">Requests</div>
            <div class="kpi-value">{{ number_format($totalRequests) }}</div>
            <div class="kpi-label">last 24 hours</div>
        </div>
        <div class="card">
            <div class="kpi-label">Blocked</div>
            <div class="kpi-value">{{ number_format($blockedRequests) }}</div>
            <div class="kpi-label">rejected with 429</div>
        </div>
        <div class="card">
            <div class="kpi-label">Block rate</div>
            <div class="kpi-value">{{ $blockRate }}%</div>
            <div class="kpi-label">of this identity's traffic</div>
        </div>
        <div class="card">
            <div class="kpi-label">Open flags</div>
            <div class="kpi-value">{{ $openFlags }}</div>
            <div class="kpi-label">abuse signals on record</div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <h2>Current window usage</h2>
                <p class="card-sub">Live counters for the window in progress, per endpoint group</p>
            </div>
        </div>

        @foreach($usage as $group => $state)
            @php
                $percent = $state['limit'] > 0 ? min(100, round($state['hits'] / $state['limit'] * 100)) : 0;
                $tone = $percent >= 100 ? 'danger' : ($percent >= 70 ? 'warn' : '');
            @endphp
            <div class="usage-row">
                <div>
                    <div class="usage-name">{{ config('rate_limits.groups.'.$group.'.label', ucfirst($group)) }}</div>
                    <div class="usage-meta">{{ $group }} · {{ $state['window'] }}s window</div>
                </div>
                <div>
                    <div class="progress {{ $tone }}"><span style="width: {{ $percent }}%"></span></div>
                    <div class="usage-meta" style="margin-top:6px">{{ $state['hits'] }} of {{ $state['limit'] }} used</div>
                </div>
                <div class="usage-right">
                    {{ $state['remaining'] }} left<br>
                    resets {{ $state['reset_at']->format('H:i:s') }} UTC
                </div>
            </div>
        @endforeach
    </div>

    <div class="card section">
        <div class="card-head">
            <div>
                <h2>Requests and blocks</h2>
                <p class="card-sub">Hourly buckets over the last 24 hours, UTC</p>
            </div>
        </div>
        <x-traffic-chart :series="$series" />
    </div>

    <div class="card section">
        <div class="card-head">
            <div>
                <h2>Abuse signals</h2>
                <p class="card-sub">Spike detector and blocked-burst rule</p>
            </div>
        </div>

        @forelse($flags as $flag)
            <div class="flag">
                <div class="flag-body">
                    <div class="inline">
                        <span class="badge {{ $flag->severity === 'high' ? 'danger' : 'warn' }}">{{ $flag->severity }}</span>
                        <span class="badge sky">{{ $flag->type === 'spike' ? 'rate spike' : 'blocked burst' }}</span>
                        @if($flag->resolved_at)
                            <span class="badge ok">resolved</span>
                        @endif
                    </div>
                    <p class="flag-message">{{ $flag->message }}</p>
                    <div class="flag-meta">
                        {{ $flag->detected_at->format('M j, H:i') }} UTC
                        · observed {{ $flag->observed }}
                        · baseline {{ number_format($flag->baseline, 1) }} per window
                    </div>
                </div>
            </div>
        @empty
            <div class="empty">No abuse signals for this identity.</div>
        @endforelse
    </div>

    <div class="card section">
        <div class="card-head">
            <div>
                <h2>Recent requests</h2>
                <p class="card-sub">Newest 40 entries</p>
            </div>
        </div>

        @if($logs->isEmpty())
            <div class="empty">No requests recorded for this identity yet.</div>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Time</th>
                        <th>Request</th>
                        <th>Group</th>
                        <th>Status</th>
                        <th class="num">Limit</th>
                        <th class="num">Remaining</th>
                        <th>IP</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($logs as $log)
                        <tr>
                            <td class="muted small nowrap">{{ $log->created_at?->format('M j, H:i:s') }}</td>
                            <td><span class="mono small">{{ $log->method }}</span> {{ $log->path }}</td>
                            <td><span class="badge">{{ $log->group_key }}</span></td>
                            <td>
                                <span class="badge {{ $log->blocked ? 'danger' : ($log->status_code >= 400 ? 'warn' : 'ok') }}">
                                    {{ $log->status_code }}
                                </span>
                            </td>
                            <td class="num">{{ $log->rate_limit }}</td>
                            <td class="num">{{ $log->rate_remaining }}</td>
                            <td class="muted small mono">{{ $log->ip }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
