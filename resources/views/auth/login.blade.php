@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
    <div class="auth-wrap">
        <div class="auth-card">
            <div class="card">
                <h1>Sign in</h1>
                <p class="subtitle">Operator access to the abuse monitor.</p>

                @if($errors->any())
                    <div class="alert alert-danger" style="margin-top:18px">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" style="margin-top:18px">
                    @csrf

                    <div class="field">
                        <label for="email">Email</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" class="input" required autofocus>
                    </div>

                    <div class="field">
                        <label for="password">Password</label>
                        <input id="password" type="password" name="password" class="input" required>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%">Sign in</button>
                </form>

                <div class="demo-accounts">
                    <strong style="color:var(--text);font-weight:500">Demo accounts</strong> — password <code class="code">{{ config('demo.password') }}</code>
                    <p style="margin:8px 0 0">Click an account for a one-click sign-in (local demo only), or type the password.</p>
                    <ul>
                        @foreach($accounts as $account)
                            <li>
                                <a href="{{ route('demo.login', $account['email']) }}"><code class="code">{{ $account['email'] }}</code></a>
                                · {{ $account['role'] }} · {{ $account['plan'] }} plan
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
