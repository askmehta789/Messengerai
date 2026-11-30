@extends('layouts.app')
@section('title', 'Reset password')
@section('body-class', 'center-page')

@section('content')
<form method="post" action="{{ route('password.update') }}" class="card login-card">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <span class="rail-logo">
        <img src="{{ asset('images/logo-mark.png') }}" alt="{{ config('app.name') }}">
    </span>
    <h1>Reset password</h1>
    <p class="muted">Choose a new password for your account.</p>

    <label>Email
        <input type="email" name="email" value="{{ old('email', $email) }}" required autofocus>
    </label>
    <label>New password
        <input type="password" name="password" required minlength="8">
    </label>
    <label>Confirm new password
        <input type="password" name="password_confirmation" required minlength="8">
    </label>

    @error('email')<p class="error">{{ $message }}</p>@enderror
    @error('password')<p class="error">{{ $message }}</p>@enderror

    <button class="btn btn-primary btn-block" style="margin-top:8px">Reset password</button>
</form>
@endsection
