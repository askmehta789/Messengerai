@extends('layouts.app')
@section('title', 'Train follow-ups')

@php $none = \App\Services\Ai\AiResponder::NO_FOLLOWUP; @endphp

@section('content')
<main class="container container-wide">
    <div class="page-head">
        <div>
            <h1>Train AI</h1>
            <p class="muted">These are follow-ups the AI really sent. Tell it which were good and correct the others; it uses this for every new follow-up.</p>
        </div>
        <select id="page-select" aria-label="Show follow-ups of">
            <option value="">🌐 All pages</option>
            @foreach ($pages as $page)
                <option value="{{ $page->id }}" @selected($page->id === $selectedPageId)>{{ $page->name }}</option>
            @endforeach
        </select>
    </div>

    @include('training._tabs')

    @unless ($aiConfigured)
        <div class="flash flash-warn">No AI provider is connected yet. <a href="{{ route('settings') }}">Add an API key in AI settings →</a></div>
    @endunless

    <div class="followup-wrap">
        <section class="followup-list">
            @forelse ($followups as $row)
                @php $m = $row['message']; $ex = $row['example']; @endphp
                <article class="card followup-card" data-id="{{ $m->id }}">
                    <header>
                        <strong>{{ $m->conversation->page->name }}</strong>
                        <span class="muted small">{{ $m->sent_at?->format('j M, H:i') }}</span>
                        <span class="grow"></span>
                        <span class="tag {{ $row['answered'] ? 'tag-ok' : '' }}">{{ $row['answered'] ? 'Customer answered' : 'No answer yet' }}</span>
                    </header>
                    <dl class="followup-rows">
                        <dt>Customer</dt><dd>{{ $row['customer'] }}</dd>
                        <dt>We said</dt><dd>{{ $row['ours'] }}</dd>
                        <dt>Follow-up</dt><dd class="followup-text">{{ $m->text }}</dd>
                    </dl>
                    <p class="followup-taught" @if (! $ex) hidden @endif>@if ($ex){{ $ex->correct_answer === $none ? '🚫 Taught: send no follow-up here' : ($ex->wrong_answer ? '✅ Taught: '.$ex->correct_answer : '👍 Taught: good example') }}@endif</p>
                    <div class="followup-actions">
                        <button type="button" class="btn btn-ghost btn-sm" data-do="good">👍 Good</button>
                        <button type="button" class="btn btn-ghost btn-sm" data-do="fix">✏️ Fix it</button>
                        <button type="button" class="btn btn-ghost btn-sm" data-do="none">🚫 Should not send</button>
                        <span class="grow"></span>
                        <button type="button" class="btn btn-ghost btn-sm" data-do="preview" @disabled(! $aiConfigured) title="Shows what the AI would write now. Nothing is sent.">✨ Try again</button>
                    </div>
                    <p class="followup-preview" hidden aria-live="polite"></p>
                </article>
            @empty
                <div class="card empty">
                    <div class="empty-art">🔔</div>
                    <h3 style="margin-top:14px">No follow-ups sent yet</h3>
                    <p class="muted">They appear here after the AI sends the first one. You can already write rules for it.</p>
                </div>
            @endforelse
        </section>

        <aside class="followup-side">
            <div class="card">
                @include('training._followup-switches', ['title' => 'Automatic follow-ups'])
            </div>

            <form class="card" method="post" action="{{ route('training.followups.rules') }}">
                @csrf
                <h2><span class="card-icon">📏</span> Rules for follow-ups</h2>
                <label>How should the AI write them?
                    <textarea name="followup_instructions" rows="7" maxlength="3000" placeholder="Example:
Always start with &quot;हजुर&quot;.
Mention cash on delivery.
Ask for the phone number so we can call.
Never offer a discount.">{{ old('followup_instructions', $rules) }}</textarea>
                </label>
                @error('followup_instructions')<p class="error">{{ $message }}</p>@enderror
                <button class="btn btn-primary btn-sm">Save rules</button>
                <p class="muted small" style="margin:10px 0 0">Used on every page.</p>
            </form>

            <div class="card">
                <h2><span class="card-icon">📈</span> Last 7 days</h2>
                <p style="margin:0"><strong>{{ $weekSent }}</strong> sent · <strong>{{ $weekAnswered }}</strong> answered{{ $weekSent ? ' ('.round($weekAnswered / $weekSent * 100).'%)' : '' }}</p>
            </div>

            <div class="card">
                <h2><span class="card-icon">📚</span> What it has learned <small class="muted">({{ $examples->count() }})</small></h2>
                @forelse ($examples as $example)
                    <div class="example-card" data-example="{{ $example->id }}">
                        <div class="example-q">🗨️ {{ $example->customer_message }}</div>
                        <div class="example-a">{{ $example->correct_answer === $none ? '🚫 Send no follow-up' : '✅ '.$example->correct_answer }}</div>
                        <div class="example-meta">
                            <span class="tag scope-tag">{{ $example->page?->name ?? 'All pages' }}</span>
                            <button type="button" class="btn btn-ghost btn-sm" data-delete>Delete</button>
                        </div>
                    </div>
                @empty
                    <p class="muted" style="margin:0">Nothing yet. The AI uses the newest 15 for each page.</p>
                @endforelse
            </div>
        </aside>
    </div>
</main>

<template id="fix-template">
    <form class="fix-box">
        <label>What should the AI have written?<textarea rows="3" maxlength="1000" required></textarea></label>
        <div class="row" style="margin-top:8px">
            <select aria-label="Use for">
                <option value="all">For every page</option>
                <option value="page">Only for this page</option>
            </select>
            <span class="grow"></span>
            <button type="button" class="btn btn-ghost btn-sm" data-cancel>Cancel</button>
            <button class="btn btn-primary btn-sm">Save</button>
        </div>
    </form>
</template>
@endsection

@push('scripts')
<script>
(() => {
    const base = @json(url('/training'));
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const call = async (url, method, body) => {
        const res = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: body ? JSON.stringify(body) : undefined,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || data.message || 'Something went wrong. Please try again.');
        return data;
    };

    document.getElementById('page-select').addEventListener('change', e => {
        location.href = base + '/followups' + (e.target.value ? '?page=' + e.target.value : '');
    });

    document.querySelectorAll('.followup-card').forEach(card => {
        const preview = card.querySelector('.followup-preview');
        const show = (el, text) => { el.textContent = text; el.hidden = false; };

        async function teach(verdict, scope, text) {
            await call(`${base}/followups/${card.dataset.id}`, 'POST', { verdict, scope, correct_answer: text });
            location.reload(); // shows it on the card and in the learned list
        }

        function openFix() {
            if (card.querySelector('.fix-box')) return;
            const box = document.getElementById('fix-template').content.cloneNode(true).querySelector('.fix-box');
            const area = box.querySelector('textarea');
            area.value = card.querySelector('.followup-text').textContent;
            box.querySelector('[data-cancel]').addEventListener('click', () => box.remove());
            box.addEventListener('submit', async e => {
                e.preventDefault();
                try {
                    await teach('fix', box.querySelector('select').value, area.value.trim());
                    box.remove();
                } catch (err) { show(preview, '⚠️ ' + err.message); }
            });
            card.appendChild(box);
            area.focus();
        }

        card.addEventListener('click', async e => {
            const btn = e.target.closest('[data-do]');
            if (!btn) return;
            const what = btn.dataset.do;
            if (what === 'fix') return openFix();
            btn.disabled = true;
            try {
                if (what === 'preview') {
                    show(preview, '✨ Writing…');
                    const { text } = await call(`${base}/followups/${card.dataset.id}/preview`, 'POST');
                    show(preview, text ? '✨ Now it would write: ' + text : '✨ Now it would send no follow-up here.');
                } else {
                    await teach(what, 'all');
                }
            } catch (err) { show(preview, '⚠️ ' + err.message); }
            btn.disabled = false;
        });
    });

    document.querySelectorAll('[data-delete]').forEach(btn => btn.addEventListener('click', async () => {
        if (!confirm('Remove this learned follow-up?')) return;
        await call(`${base}/examples/${btn.closest('[data-example]').dataset.example}`, 'DELETE');
        location.reload();
    }));
})();
</script>
@endpush
