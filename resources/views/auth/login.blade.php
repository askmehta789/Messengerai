@extends('layouts.app')
@section('title', 'Log in')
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

        <form method="post" action="{{ route('login') }}" class="auth-form">
            @csrf
            <h2>Welcome back</h2>
            <p class="muted">Sign in to your {{ config('app.name') }} account</p>

            <label>Email
                <span class="field-icon">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="m4 6 8 7 8-7"/></svg>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus placeholder="you@example.com">
                </span>
            </label>
            <label>Password
                <span class="field-icon">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="9" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                    <input type="password" name="password" required placeholder="Enter your password" data-pwd>
                    <button type="button" class="field-icon-btn" data-toggle-pwd aria-label="Show password">
                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </span>
            </label>
            <label class="check"><input type="checkbox" name="remember" value="1"> Keep me logged in</label>

            @error('email')<p class="error">{{ $message }}</p>@enderror

            <button class="btn btn-primary btn-block auth-submit">
                Log in
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
            </button>

            <p class="auth-secure">
                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2 4 5v6c0 5 3.5 9 8 11 4.5-2 8-6 8-11V5z"/></svg>
                Secure sign-in
            </p>
            <p class="muted" style="margin-top:14px;text-align:center"><a href="{{ route('password.request') }}">Forgot password?</a></p>
        </form>
    </section>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/auth.js') }}?v={{ filemtime(public_path('js/auth.js')) }}"></script>
@endpush
