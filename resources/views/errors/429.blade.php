@extends('layouts.app')

@section('title', 'Too many requests')

@section('content')
    <div class="error-wrap">
        <div class="error-card">
            <div class="error-code">429</div>
            <h1>Too many requests</h1>
            <p>You have hit the limit for this endpoint group. Wait for the window to reset and try again.</p>
            <a href="{{ route('dashboard') }}" class="btn btn-primary">Back to overview</a>
        </div>
    </div>
@endsection
