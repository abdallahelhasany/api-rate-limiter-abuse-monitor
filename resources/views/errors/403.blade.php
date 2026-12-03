@extends('layouts.app')

@section('title', 'Forbidden')

@section('content')
    <div class="error-wrap">
        <div class="error-card">
            <div class="error-code">403</div>
            <h1>You cannot open this page</h1>
            <p>Your account does not have access to this identity or resource.</p>
            <a href="{{ route('dashboard') }}" class="btn btn-primary">Back to overview</a>
        </div>
    </div>
@endsection
