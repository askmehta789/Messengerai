@extends('layouts.app')
@section('title', 'Forgot password')
@section('body-class', 'auth-page')

@section('content')
<div class="auth-split">
    @include('auth._promo')

    <section class="auth-form-side">
        <button type="button" class="theme-toggle auth-theme-btn" onclick="toggleTheme()" aria-label="Toggle dark mode">
            <span class="nav-icon">
                <svg class="icon-moon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1 1 11.2 3 7 7 0 0 0 21 12.8z"/></svg>
                <svg class="icon-sun" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
            </span>
            <span class="label-dark">Dark</span><span class="label-light">Light</span>
        </button>

        <form method="post" action="{{ route('password.email') }}" class="auth-form">
            @csrf
            <h2>Forgot password</h2>
            <p class="muted">Enter your email and we'll send you a link to reset your password.</p>

            <label>Email
                <span class="field-icon">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="m4 6 8 7 8-7"/></svg>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus placeholder="you@example.com">
                </span>
            </label>

            @error('email')<p class="error">{{ $message }}</p>@enderror

            <button class="btn btn-primary btn-block auth-submit">
                Send reset link
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
            </button>

            <p class="muted" style="margin-top:14px;text-align:center"><a href="{{ route('login') }}">Back to log in</a></p>
        </form>
    </section>
</div>
@endsection
