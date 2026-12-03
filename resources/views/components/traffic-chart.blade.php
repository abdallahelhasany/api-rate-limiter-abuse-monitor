@props(['series'])

@php
    $max = max(1, collect($series)->max('total'));
@endphp

<div class="chart" role="img" aria-label="Requests and blocked requests per hour">
    @foreach($series as $point)
        @php
            $totalHeight = max(2, (int) round($point['total'] / $max * 100));
            $blockedHeight = (int) round($point['blocked'] / $max * 100);
        @endphp
        <div class="chart-col" title="{{ $point['label'] }} — {{ $point['total'] }} requests, {{ $point['blocked'] }} blocked">
            <div class="chart-bar {{ $point['total'] === 0 ? 'zero' : '' }}" style="height: {{ $totalHeight }}%"></div>
            <div class="chart-bar blocked {{ $blockedHeight === 0 ? 'zero' : '' }}" style="height: {{ $blockedHeight }}%"></div>
        </div>
    @endforeach
</div>

<div class="chart-axis">
    @foreach($series as $index => $point)
        <span>{{ $index % 4 === 0 ? $point['label'] : '' }}</span>
    @endforeach
</div>

<div class="legend">
    <span><i style="background:var(--mist)"></i>Requests</span>
    <span><i style="background:var(--brand)"></i>Blocked</span>
</div>
