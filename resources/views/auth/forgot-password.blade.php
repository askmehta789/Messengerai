@extends('layouts.app')
@section('title', 'Forgot password')
@section('body-class', 'center-page')

@section('content')
<form method="post" action="{{ route('password.email') }}" class="card login-card">
    @csrf
    <span class="rail-logo">
        <img src="{{ asset('images/logo-mark.png') }}" alt="{{ config('app.name') }}">
    </span>
    <h1>Forgot password</h1>
    <p class="muted">Enter your email and we'll send you a link to reset your password.</p>

    <label>Email
        <input type="email" name="email" value="{{ old('email') }}" required autofocus>
    </label>

    @error('email')<p class="error">{{ $message }}</p>@enderror

    <button class="btn btn-primary btn-block" style="margin-top:8px">Send reset link</button>
    <p class="muted" style="margin-top:12px"><a href="{{ route('login') }}">Back to log in</a></p>
</form>
@endsection
