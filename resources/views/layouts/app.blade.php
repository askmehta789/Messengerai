<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, maximum-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">
    <title>@yield('title', 'Inbox') · {{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#f3f4f8" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b1220" media="(prefers-color-scheme: dark)">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Luprah">
    <link rel="icon" type="image/png" href="{{ asset('images/logo-mark.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Michroma&display=swap">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/glass.css') }}?v={{ filemtime(public_path('css/glass.css')) }}">
</head>
<body class="@yield('body-class') @auth has-rail @endauth">
<script>(function(){try{if(localStorage.getItem('inbox_dark')==='1')document.body.classList.add('dark');}catch(e){}})();</script>
@auth
<div class="install-banner" id="install-banner" hidden>
    <img src="{{ asset('images/logo-mark.png') }}" alt="">
    <div class="install-banner-text">
        <strong>Install {{ config('app.name') }}</strong>
        <span>Add it to your home screen — opens full-screen, like a real app.</span>
    </div>
    <button type="button" class="btn btn-primary btn-sm" id="install-banner-btn">Install</button>
    <button type="button" class="icon-btn" id="install-banner-close" aria-label="Dismiss">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
    </button>
</div>
<aside class="rail">
    <a class="rail-logo" href="{{ route('dashboard') }}" title="{{ config('app.name') }}">
        <img src="{{ asset('images/logo-mark.png') }}" alt="{{ config('app.name') }}">
    </a>
    <nav class="rail-nav">
        <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')]) data-tip="Dashboard">
            <span class="nav-icon"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="5" rx="1.5"/><rect x="13" y="10" width="8" height="11" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/></svg></span>
            <span>Dashboard</span>
        </a>
        <a href="{{ route('inbox') }}" @class(['active' => request()->routeIs('inbox')]) data-tip="Inbox">
            <span class="nav-icon"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg></span>
            <span>Inbox</span>
        </a>
        <a href="{{ route('comments.index') }}" @class(['rail-admin-link', 'active' => request()->routeIs('comments.*')]) data-tip="Comments">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.5 8.6 8.6 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8A8.5 8.5 0 0 1 12.5 3 8.5 8.5 0 0 1 21 11.5z"/></svg>
            <span>Comments</span>
        </a>
        <a href="{{ route('orders.index') }}" @class(['active' => request()->routeIs('orders.*')]) data-tip="Orders">
            <span class="nav-icon"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/></svg></span>
            <span>Orders</span>
        </a>
        <a href="{{ route('products.index') }}" @class(['active' => request()->routeIs('products.*')]) data-tip="Products & media">
            <span class="nav-icon"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg></span>
            <span>Products</span>
        </a>
        @if (auth()->user()->isAdmin())
        <a href="{{ route('pages.index') }}" @class(['rail-admin-link', 'active' => request()->routeIs('pages.*')]) data-tip="Pages">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
            <span>Pages</span>
        </a>
        <a href="{{ route('team.index') }}" @class(['rail-admin-link', 'active' => request()->routeIs('team.*')]) data-tip="Team & access">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Team</span>
        </a>
        <a href="{{ route('groups.index') }}" @class(['rail-admin-link', 'active' => request()->routeIs('groups.*')]) data-tip="Sales groups">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3"/><circle cx="17" cy="8" r="3"/><path d="M2 20c0-3.3 3.1-5.5 7-5.5s7 2.2 7 5.5"/><path d="M14.5 14.7c3.4.4 6.5 2.4 6.5 5.3"/></svg>
            <span>Groups</span>
        </a>
        <a href="{{ route('settings') }}" @class(['rail-admin-link', 'active' => request()->routeIs('settings')]) data-tip="AI settings">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>
            <span>AI</span>
        </a>
        <a href="{{ route('training') }}" @class(['rail-admin-link', 'active' => request()->routeIs('training')]) data-tip="Train AI">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 10h.01M12 10h.01M16 10h.01"/></svg>
            <span>Train AI</span>
        </a>
        @endif
        <details class="rail-more">
            <summary data-tip="More" @class(['active' => request()->routeIs(['comments.*', 'pages.*', 'team.*', 'groups.*', 'settings', 'training'])])>
                <span class="nav-icon"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></span>
                <span>More</span>
            </summary>
            <div class="rail-more-backdrop"></div>
            <div class="rail-more-sheet">
                <a href="{{ route('comments.index') }}" @class(['active' => request()->routeIs('comments.*')])>
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.5 8.6 8.6 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8A8.5 8.5 0 0 1 12.5 3 8.5 8.5 0 0 1 21 11.5z"/></svg>
                    <span>Comments</span>
                </a>
                @if (auth()->user()->isAdmin())
                <a href="{{ route('pages.index') }}" @class(['active' => request()->routeIs('pages.*')])>
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                    <span>Pages</span>
                </a>
                <a href="{{ route('team.index') }}" @class(['active' => request()->routeIs('team.*')])>
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <span>Team &amp; access</span>
                </a>
                <a href="{{ route('groups.index') }}" @class(['active' => request()->routeIs('groups.*')])>
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3"/><circle cx="17" cy="8" r="3"/><path d="M2 20c0-3.3 3.1-5.5 7-5.5s7 2.2 7 5.5"/><path d="M14.5 14.7c3.4.4 6.5 2.4 6.5 5.3"/></svg>
                    <span>Sales groups</span>
                </a>
                <a href="{{ route('settings') }}" @class(['active' => request()->routeIs('settings')])>
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>
                    <span>AI settings</span>
                </a>
                <a href="{{ route('training') }}" @class(['active' => request()->routeIs('training')])>
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 10h.01M12 10h.01M16 10h.01"/></svg>
                    <span>Train AI</span>
                </a>
                <div class="rail-more-sep"></div>
                @endif
                <button type="button" id="install-app-btn" hidden>
                    <span class="nav-icon"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/></svg></span>
                    <span>Install app</span>
                </button>
                <button type="button" class="theme-toggle" onclick="toggleTheme()">
                    <span class="nav-icon">
                        <svg class="icon-moon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3 7 7 0 0 0 21 12.8z"/></svg>
                        <svg class="icon-sun" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                    </span>
                    <span class="label-dark">Dark mode</span><span class="label-light">Light mode</span>
                </button>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">
                        <span class="nav-icon"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg></span>
                        <span>Log out</span>
                    </button>
                </form>
            </div>
        </details>
    </nav>
    <div class="rail-bottom">
        <button type="button" class="rail-btn theme-toggle" onclick="toggleTheme()" data-tip="Toggle dark mode" aria-label="Toggle dark mode">
            <span class="nav-icon">
                <svg class="icon-moon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3 7 7 0 0 0 21 12.8z"/></svg>
                <svg class="icon-sun" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
            </span>
        </button>
        <span class="rail-user" title="{{ auth()->user()->name }} ({{ auth()->user()->isAdmin() ? 'Admin' : 'Agent' }})">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
        <form method="post" action="{{ route('logout') }}">
            @csrf
            <button class="rail-btn" data-tip="Log out" aria-label="Log out">
                <span class="nav-icon"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg></span>
            </button>
        </form>
    </div>
</aside>
@endauth

<div class="main">
    @if (session('status'))
        <div class="flash flash-ok">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="flash flash-err">{{ session('error') }}</div>
    @endif

    @yield('content')
</div>

<script>
function toggleTheme(){
    var dark = document.body.classList.toggle('dark');
    try { localStorage.setItem('inbox_dark', dark ? '1' : '0'); } catch (e) {}
}
document.querySelectorAll('.rail-more-backdrop').forEach(function (b) {
    b.addEventListener('click', function () { b.closest('.rail-more').removeAttribute('open'); });
});
</script>
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('{{ asset('sw.js') }}').catch(() => {}));
}
</script>
@auth
<script>
(function () {
    var deferredPrompt = null;
    var banner = document.getElementById('install-banner');
    var menuBtn = document.getElementById('install-app-btn');
    var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    var isIOS = /iphone|ipad|ipod/i.test(window.navigator.userAgent) && !window.MSStream;

    function showInstall() {
        if (isStandalone) return;
        if (menuBtn) menuBtn.hidden = false;
        if (banner) {
            try { if (localStorage.getItem('install_dismissed') === '1') return; } catch (e) {}
            banner.hidden = false;
        }
    }

    function hideInstall() {
        if (banner) banner.hidden = true;
        if (menuBtn) menuBtn.hidden = true;
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        showInstall();
    });
    window.addEventListener('appinstalled', hideInstall);
    if (isIOS && !isStandalone) showInstall();

    function runInstall() {
        if (deferredPrompt) {
            deferredPrompt.prompt();
            deferredPrompt.userChoice.finally(function () { deferredPrompt = null; hideInstall(); });
        } else if (isIOS) {
            alert('To install: tap the Share icon in Safari, then "Add to Home Screen".');
        }
    }

    menuBtn && menuBtn.addEventListener('click', runInstall);
    var bannerBtn = document.getElementById('install-banner-btn');
    bannerBtn && bannerBtn.addEventListener('click', runInstall);
    var bannerClose = document.getElementById('install-banner-close');
    bannerClose && bannerClose.addEventListener('click', function () {
        banner.hidden = true;
        try { localStorage.setItem('install_dismissed', '1'); } catch (e) {}
    });
})();
</script>
@endauth
@stack('scripts')
</body>
</html>
