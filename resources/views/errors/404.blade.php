@extends('layouts.app')

@section('title', 'Not found')

@section('content')
    <div class="error-wrap">
        <div class="error-card">
            <div class="error-code">404</div>
            <h1>Nothing here</h1>
            <p>The page or endpoint you asked for does not exist.</p>
            <a href="{{ route('dashboard') }}" class="btn btn-primary">Back to overview</a>
        </div>
    </div>
@endsection
