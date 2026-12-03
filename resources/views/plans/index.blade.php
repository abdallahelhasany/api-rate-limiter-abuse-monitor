@extends('layouts.app')

@section('title', 'Plans')

@section('content')
    <div class="page-head">
        <div>
            <h1>Plans and limits</h1>
            <p class="subtitle">Each plan sets a limit and a window per endpoint group. Changes apply to the next request.</p>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Plan</th>
                    <th class="num">Users</th>
                    @foreach($groups as $key => $group)
                        <th class="num">{{ $group['label'] }}<br><span class="muted" style="font-weight:400">{{ $key }}</span></th>
                    @endforeach
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach($plans as $plan)
                    <tr>
                        <td>
                            <strong style="font-weight:500">{{ $plan->name }}</strong>
                            @if($plan->is_default)
                                <span class="badge sky" style="margin-left:6px">default</span>
                            @endif
                            <div class="muted small">{{ $plan->description }}</div>
                        </td>
                        <td class="num">{{ $userCounts[$plan->id] ?? 0 }}</td>
                        @foreach($groups as $key => $group)
                            @php $rule = $plan->limitFor($key); @endphp
                            <td class="num">
                                {{ number_format($rule['limit']) }}
                                <span class="muted small">/ {{ $rule['window'] }}s</span>
                            </td>
                        @endforeach
                        <td style="text-align:right">
                            <a href="{{ route('plans.edit', $plan) }}" class="btn btn-secondary btn-sm">Edit</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <p class="muted small section">A plan that does not configure a group falls back to {{ config('rate_limits.fallback_limit.limit') }} requests per {{ config('rate_limits.fallback_limit.window') }} seconds.</p>
@endsection
