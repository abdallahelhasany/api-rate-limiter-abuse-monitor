@extends('layouts.app')

@section('title', 'Server error')

@section('content')
    <div class="error-wrap">
        <div class="error-card">
            <div class="error-code">500</div>
            <h1>Something went wrong</h1>
            <p>The request could not be completed. The error has been logged.</p>
            <a href="{{ route('dashboard') }}" class="btn btn-primary">Back to overview</a>
        </div>
    </div>
@endsection
