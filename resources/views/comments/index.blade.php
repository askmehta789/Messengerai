@extends('layouts.app')
@section('title', 'Comments')

@section('content')
@php
    use App\Http\Controllers\CommentController;
    use App\Models\Comment;
    use App\Models\Setting;
    $isAdmin = auth()->user()->isAdmin();
@endphp
<main class="container">
    <div class="page-head">
        <div>
            <h1>Comments</h1>
            <p class="muted">Comments on your Facebook and Instagram posts. Reply publicly, or move the customer to a private chat.</p>
        </div>
        @if ($enabled)
            <span class="state {{ Setting::get('comments_ai_enabled') === '1' ? 'state-on' : 'state-off' }}">{{ Setting::get('comments_ai_enabled') === '1' ? 'AI answers comments' : 'AI is off for comments' }}</span>
        @endif
    </div>

    @unless ($enabled)
        <div class="card">
            <h2>Comments are not connected yet</h2>
            <p class="muted" style="margin-bottom:0">
                New comments show up here once the comment permissions are added to your Meta app.
                @if ($isAdmin)<a href="{{ route('pages.index') }}#comments-setup">See the setup steps</a>@else Ask an admin to finish the setup.@endif
            </p>
        </div>
    @endunless

    <form class="filters cmt-filters" method="get" action="{{ route('comments.index') }}">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search comments or names" aria-label="Search comments">
        <select name="page" onchange="this.form.submit()" aria-label="Page">
            <option value="">All pages</option>
            @foreach ($pages as $page)
                <option value="{{ $page->id }}" @selected((string) request('page') === (string) $page->id)>{{ $page->name }}</option>
            @endforeach
        </select>
        <select name="channel" onchange="this.form.submit()" aria-label="Channel">
            <option value="">Facebook and Instagram</option>
            @foreach (Comment::CHANNELS as $key => $label)
                <option value="{{ $key }}" @selected(request('channel') === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-ghost">Apply</button>
    </form>

    <nav class="status-tabs">
        @foreach (CommentController::TABS as $key => $label)
            <a href="{{ route('comments.index', array_merge(request()->except(['pg', 'tab']), ['tab' => $key])) }}" @class(['active' => $tab === $key])>
                {{ $label }} @isset($counts[$key])<span>{{ $counts[$key] }}</span>@endisset
            </a>
        @endforeach
    </nav>

    <a class="cmt-new" id="cmt-new" href="{{ request()->fullUrlWithoutQuery(['pg']) }}" hidden></a>

    <div id="cmt-list">
        @forelse ($threads as $thread)
            @include('comments.card', ['thread' => $thread])
        @empty
            <div class="card empty" style="padding:50px 20px;text-align:center">
                <div class="empty-art">💬</div>
                <h3 style="margin-top:14px">{{ $tab === 'open' ? 'Nothing to answer' : 'No comments here' }}</h3>
            </div>
        @endforelse
    </div>

    @if ($threads->hasPages())
        <div class="row" style="justify-content:space-between;margin-top:14px">
            @if ($threads->previousPageUrl())<a class="btn btn-ghost" href="{{ $threads->previousPageUrl() }}">← Newer</a>@else<span></span>@endif
            <span class="muted small">Page {{ $threads->currentPage() }} of {{ $threads->lastPage() }}</span>
            @if ($threads->nextPageUrl())<a class="btn btn-ghost" href="{{ $threads->nextPageUrl() }}">Older →</a>@else<span></span>@endif
        </div>
    @endif
</main>
@endsection

@push('scripts')
<script>
(() => {
    const list = document.getElementById('cmt-list');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    async function send(url, method, body) {
        const res = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body || {}),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok && !data.html) throw new Error(data.error || data.message || 'Something went wrong. Please try again.');
        return data;
    }

    function showError(card, message) {
        const box = card.querySelector('[data-error]');
        box.textContent = '⚠ ' + message;
        box.hidden = false;
    }

    // Run an action, then swap in the updated card. A failed send keeps the typed text.
    async function run(card, action, keepText) {
        const buttons = card.querySelectorAll('button');
        buttons.forEach(b => b.disabled = true);
        try {
            const data = await action();
            if (!data.html) return;
            const typed = card.querySelector('textarea')?.value;
            const holder = document.createElement('div');
            holder.innerHTML = data.html;
            const next = holder.firstElementChild;
            card.replaceWith(next);
            const area = next.querySelector('textarea');
            if (area && typed && (keepText || data.error)) area.value = typed;
            if (data.error) showError(next, data.error);
        } catch (e) {
            showError(card, e.message);
        } finally {
            buttons.forEach(b => b.disabled = false);
        }
    }

    function reply(form, url) {
        const card = form.closest('.cmt');
        const text = form.text.value.trim();
        if (!text) { form.text.focus(); return; }
        run(card, () => send(url, 'POST', { text }));
    }

    list.addEventListener('submit', e => {
        const form = e.target.closest('.cmt-form');
        if (!form) return;
        e.preventDefault();
        reply(form, form.dataset.reply);
    });

    list.addEventListener('click', e => {
        const btn = e.target.closest('[data-act]');
        if (!btn) return;
        const card = btn.closest('.cmt');
        const form = card.querySelector('.cmt-form');
        switch (btn.dataset.act) {
            case 'private':
                reply(form, form.dataset.private);
                break;
            case 'suggest':
                btn.textContent = '✨ Writing…';
                run(card, async () => {
                    try {
                        const data = await send(form.dataset.suggest, 'POST');
                        form.text.value = data.public;
                        form.text.focus();
                        return {};
                    } finally { btn.textContent = '✨ AI draft'; }
                });
                break;
            case 'hide':
                run(card, () => send(btn.dataset.url, 'POST', { hidden: btn.dataset.value === '1' }), true);
                break;
            case 'status':
                run(card, () => send(btn.dataset.url, 'POST', { status: btn.dataset.value }), true);
                break;
            case 'delete':
                if (confirm('Delete this comment on Facebook/Instagram? This cannot be undone.')) {
                    run(card, () => send(btn.dataset.url, 'DELETE'), true);
                }
                break;
        }
    });

    // Tell the user about new comments without reloading while they may be typing.
    const banner = document.getElementById('cmt-new');
    const params = new URLSearchParams({ after: '{{ $lastId }}', page: @json((string) request('page')), channel: @json((string) request('channel')) });
    setInterval(async () => {
        if (document.hidden) return;
        try {
            const res = await fetch(@json(route('comments.poll')) + '?' + params, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const { new: count } = await res.json();
            banner.hidden = !count;
            banner.textContent = `↑ ${count} new comment${count === 1 ? '' : 's'}. Click to show`;
        } catch (e) { /* offline: try again later */ }
    }, 20000);
})();
</script>
@endpush
