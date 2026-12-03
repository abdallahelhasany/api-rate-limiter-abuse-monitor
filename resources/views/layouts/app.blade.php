<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Overview') · Rate Limiter &amp; Abuse Monitor</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Space+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="topbar">
    <div class="shell topbar-inner">
        <a class="brand" href="{{ route('dashboard') }}">
            <span class="wordmark">Abdallah Elhasany</span>
            <span class="product">Rate Limiter &amp; Abuse Monitor</span>
        </a>

        @auth
            <nav class="nav">
                <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard', 'identities.show') ? 'active' : '' }}">Overview</a>
                <a href="{{ route('keys.index') }}" class="{{ request()->routeIs('keys.*') ? 'active' : '' }}">API keys</a>
                @if(auth()->user()->isAdmin())
                    <a href="{{ route('plans.index') }}" class="{{ request()->routeIs('plans.*') ? 'active' : '' }}">Plans</a>
                @endif
                <a href="{{ route('docs') }}" class="{{ request()->routeIs('docs') ? 'active' : '' }}">Docs</a>
            </nav>
            <div class="account">
                <span class="account-name">{{ auth()->user()->email }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-quiet">Sign out</button>
                </form>
            </div>
        @else
            <nav class="nav">
                <a href="{{ route('docs') }}">Docs</a>
                <a href="{{ route('login') }}" class="active">Sign in</a>
            </nav>
        @endauth
    </div>
</header>

<main class="shell main">
    @if(session('status'))
        <div class="alert alert-ok">{{ session('status') }}</div>
    @endif

    @yield('content')
</main>

<footer class="footer">
    <div class="shell footer-inner">
        <span>Abdallah Elhasany | عبدالله الحسني</span>
        <span>Laravel {{ app()->version() }} · PHP {{ PHP_VERSION }}</span>
    </div>
</footer>
<script>document.querySelectorAll("table").forEach(function(t){var h=[].map.call(t.querySelectorAll("thead th"),function(x){return x.textContent.trim()});t.querySelectorAll("tbody tr").forEach(function(r){[].forEach.call(r.children,function(c,i){if(h[i])c.setAttribute("data-label",h[i])})});t.classList.add("stackable")})</script></body>
</html>
