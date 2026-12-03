@extends('layouts.app')

@section('title', 'Edit plan')

@section('content')
    <div class="breadcrumb">
        <a href="{{ route('plans.index') }}">Plans</a> / {{ $plan->name }}
    </div>

    <div class="page-head">
        <div>
            <h1>{{ $plan->name }}</h1>
            <p class="subtitle">Set the limit and window for each endpoint group.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="card" style="max-width:760px">
        <form method="POST" action="{{ route('plans.update', $plan) }}">
            @csrf
            @method('PUT')

            <div class="form-row" style="grid-template-columns:1fr 1fr">
                <div class="field">
                    <label for="name">Plan name</label>
                    <input id="name" name="name" class="input" value="{{ old('name', $plan->name) }}" required>
                    @error('name')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="description">Description</label>
                    <input id="description" name="description" class="input" value="{{ old('description', $plan->description) }}">
                    @error('description')<div class="field-error">{{ $message }}</div>@enderror
                </div>
            </div>

            @foreach($groups as $key => $group)
                @php $rule = $plan->limitFor($key); @endphp
                <div style="border-top:1px solid var(--line);padding-top:16px;margin-top:8px">
                    <h3>{{ $group['label'] }} <span class="badge" style="margin-left:6px">{{ $key }}</span></h3>
                    <p class="muted small" style="margin:0 0 12px">{{ $group['description'] }}</p>
                    <div class="form-row" style="grid-template-columns:1fr 1fr">
                        <div class="field">
                            <label for="limit-{{ $key }}">Requests allowed</label>
                            <input id="limit-{{ $key }}" name="limits[{{ $key }}][limit]" type="number" min="1" max="100000" class="input" value="{{ old('limits.'.$key.'.limit', $rule['limit']) }}" required>
                            @error('limits.'.$key.'.limit')<div class="field-error">{{ $message }}</div>@enderror
                        </div>
                        <div class="field">
                            <label for="window-{{ $key }}">Window (seconds)</label>
                            <input id="window-{{ $key }}" name="limits[{{ $key }}][window]" type="number" min="5" max="86400" class="input" value="{{ old('limits.'.$key.'.window', $rule['window']) }}" required>
                            @error('limits.'.$key.'.window')<div class="field-error">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            @endforeach

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save limits</button>
                <a href="{{ route('plans.index') }}" class="btn btn-quiet">Cancel</a>
            </div>
        </form>
    </div>
@endsection
