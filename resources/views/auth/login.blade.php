@extends('layouts.app')
@section('title', 'Log in')
@section('body-class', 'center-page')

@section('content')
<form method="post" action="{{ route('login') }}" class="card login-card">
    @csrf
    <span class="rail-logo">
        <img src="{{ asset('images/logo-mark.png') }}" alt="{{ config('app.name') }}">
    </span>
    <h1>Welcome back</h1>
    <p class="muted">Log in to {{ config('app.name') }}: all your page messages, answered by AI.</p>

    <label>Email
        <input type="email" name="email" value="{{ old('email') }}" required autofocus>
    </label>
    <label>Password
        <input type="password" name="password" required>
    </label>
    <label class="check"><input type="checkbox" name="remember" value="1"> Keep me logged in</label>

    @error('email')<p class="error">{{ $message }}</p>@enderror

    <button class="btn btn-primary btn-block" style="margin-top:8px">Log in</button>
    <p class="muted" style="margin-top:12px"><a href="{{ route('password.request') }}">Forgot password?</a></p>
</form>
@endsection
