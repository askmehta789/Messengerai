@extends('layouts.app')
@section('title', 'Train AI')

@section('content')
<main class="container train-page">
    <div class="page-head">
        <div>
            <h1>Train AI</h1>
            <p class="muted">Chat with your AI like a customer would. When it answers badly, fix it on the spot &mdash; the correction is saved and used on every real reply from then on.</p>
        </div>
        <select id="page-select" title="Test as this page">
            <option value="" @selected($selectedPageId === null)>🌐 All pages (general)</option>
            @foreach ($pages as $page)
                <option value="{{ $page->id }}" @selected($page->id === $selectedPageId)>{{ $page->name }}</option>
            @endforeach
        </select>
    </div>

    @include('training._tabs')

    @unless ($aiConfigured)
        <div class="flash flash-warn">No AI provider is connected yet. <a href="{{ route('settings') }}">Add an API key in AI settings →</a></div>
    @endunless

    <div class="train-wrap">
        <section class="card train-chat">
            <div class="messages" id="train-messages">
                <div class="empty-chat" id="train-empty">
                    <div class="empty-art">🎓</div>
                    <h3>Say something a customer might say</h3>
                    <p class="muted">Try a price question, a complaint, or something only your shop would know. If the reply is wrong, click <b>Fix this reply</b> underneath it.</p>
                </div>
            </div>
            <form class="composer" id="train-form">
                <div class="composer-box">
                    <textarea id="train-text" rows="1" placeholder="Type as a customer…"></textarea>
                    <button type="submit" class="btn btn-primary send-btn" aria-label="Send">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M3.4 20.4 21 12 3.4 3.6l-.01 6.53L15 12 3.39 13.87z"/></svg>
                    </button>
                </div>
                <div class="composer-hint muted">Enter to send · Shift + Enter for a new line · This is a practice chat, nothing is sent to real customers</div>
            </form>
        </section>

        <aside class="card examples-col">
            <h2 style="margin-bottom:10px"><span class="card-icon">📚</span> What it has learned <small class="muted">(<span id="examples-count">{{ $examples->count() }}</span>)</small></h2>
            <div id="examples-list">
                @forelse ($examples as $example)
                    @include('training._example', ['example' => $example])
                @empty
                    <p class="muted" id="examples-empty">Nothing saved yet. Corrections you make in the chat will show up here.</p>
                @endforelse
            </div>
        </aside>
    </div>
</main>

<template id="fix-template">
    <div class="fix-box">
        <label>Correct reply<textarea class="fix-text" rows="3" placeholder="What the AI should have said instead…"></textarea></label>
        <div class="row" style="margin-top:8px">
            <select class="fix-scope">
                <option value="page">Only for this page</option>
                <option value="all">For every page</option>
            </select>
            <span class="grow"></span>
            <button type="button" class="btn btn-ghost btn-sm" data-action="cancel-fix">Cancel</button>
            <button type="button" class="btn btn-primary btn-sm" data-action="save-fix">Save correction</button>
        </div>
    </div>
</template>

<template id="example-template">
    <div class="example-card" data-id="">
        <div class="example-q"></div>
        <div class="example-a"></div>
        <div class="example-meta">
            <span class="tag scope-tag"></span>
            <button type="button" class="btn btn-ghost btn-sm" data-action="delete-example">Delete</button>
        </div>
    </div>
</template>
@endsection

@push('scripts')
<script>
(() => {
    const pageSelect = document.getElementById('page-select');
    const messages = document.getElementById('train-messages');
    const empty = document.getElementById('train-empty');
    const form = document.getElementById('train-form');
    const text = document.getElementById('train-text');
    const examplesList = document.getElementById('examples-list');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    let history = [];
    let pageId = () => pageSelect.value === '' ? null : parseInt(pageSelect.value, 10);

    pageSelect.addEventListener('change', () => {
        window.location.href = '{{ route('training') }}?page=' + pageSelect.value;
    });

    function addBubble(role, content) {
        empty?.remove();
        const wrap = document.createElement('div');
        wrap.className = 'msg ' + (role === 'user' ? 'in' : 'out');
        const col = document.createElement('div');
        col.className = 'msg-col';
        const bubble = document.createElement('div');
        bubble.className = 'bubble';
        bubble.textContent = content;
        col.appendChild(bubble);
        if (role === 'assistant') {
            const actions = document.createElement('div');
            actions.className = 'msg-actions';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-ghost btn-sm';
            btn.textContent = '✏️ Fix this reply';
            btn.addEventListener('click', () => openFix(btn, col, bubble));
            actions.appendChild(btn);
            col.appendChild(actions);
        }
        wrap.appendChild(col);
        messages.appendChild(wrap);
        messages.scrollTop = messages.scrollHeight;
        return bubble;
    }

    function openFix(trigger, col, bubble) {
        if (col.querySelector('.fix-box')) return;
        const tpl = document.getElementById('fix-template').content.cloneNode(true);
        const box = tpl.querySelector('.fix-box');
        col.appendChild(box);
        trigger.disabled = true;
        const scopeSelect = box.querySelector('.fix-scope');
        if (pageId() === null) {
            scopeSelect.value = 'all';
            scopeSelect.disabled = true;
            scopeSelect.title = 'Testing in "All pages" mode, so this applies everywhere';
        }
        box.querySelector('[data-action="cancel-fix"]').addEventListener('click', () => {
            box.remove();
            trigger.disabled = false;
        });
        box.querySelector('[data-action="save-fix"]').addEventListener('click', async () => {
            const correct = box.querySelector('.fix-text').value.trim();
            if (!correct) return;
            const scope = box.querySelector('.fix-scope').value;
            const idx = history.findIndex(t => t.role === 'assistant' && t.content === bubble.textContent);
            const prevUser = [...history].slice(0, idx === -1 ? history.length : idx).reverse().find(t => t.role === 'user');
            let errorEl = box.querySelector('.fix-error');
            if (!errorEl) {
                errorEl = document.createElement('p');
                errorEl.className = 'fix-error error';
                box.insertBefore(errorEl, box.querySelector('.row'));
            }
            if (!prevUser) {
                errorEl.textContent = "Couldn't find the customer message this reply answers.";
                return;
            }
            errorEl.textContent = '';
            const res = await fetch('{{ route('training.examples.store') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({
                    page_id: scope === 'page' ? pageId() : null,
                    customer_message: prevUser.content.slice(0, 2000),
                    wrong_answer: bubble.textContent.slice(0, 4000),
                    correct_answer: correct.slice(0, 4000),
                }),
            });
            if (!res.ok) { errorEl.textContent = 'Could not save that correction. Please try again.'; return; }
            const data = await res.json();
            bubble.textContent = correct;
            if (idx !== -1) history[idx].content = correct;
            box.remove();
            prependExample(data.example);
        });
    }

    const countEl = document.getElementById('examples-count');
    function bumpCount(delta) {
        countEl.textContent = Math.max(0, parseInt(countEl.textContent, 10) + delta);
        if (examplesList.querySelectorAll('.example-card').length === 0 && !document.getElementById('examples-empty')) {
            const p = document.createElement('p');
            p.className = 'muted';
            p.id = 'examples-empty';
            p.textContent = 'Nothing saved yet. Corrections you make in the chat will show up here.';
            examplesList.appendChild(p);
        }
    }

    function wireDelete(card, id) {
        card.querySelector('[data-action="delete-example"]').addEventListener('click', async () => {
            if (!confirm('Remove this learned correction?')) return;
            await fetch('/training/examples/' + id, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            card.remove();
            bumpCount(-1);
        });
    }

    function prependExample(example) {
        document.getElementById('examples-empty')?.remove();
        const tpl = document.getElementById('example-template').content.cloneNode(true);
        const card = tpl.querySelector('.example-card');
        card.dataset.id = example.id;
        card.querySelector('.example-q').textContent = '🗨️ ' + example.customer_message;
        card.querySelector('.example-a').textContent = '✅ ' + example.correct_answer;
        const scopeTag = card.querySelector('.scope-tag');
        scopeTag.textContent = example.page ? example.page.name : 'All pages';
        wireDelete(card, example.id);
        examplesList.prepend(card);
        bumpCount(1);
    }

    document.querySelectorAll('.example-card').forEach(card => wireDelete(card, card.dataset.id));

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const value = text.value.trim();
        if (!value) return;
        text.value = '';
        text.style.height = 'auto';
        addBubble('user', value);
        history.push({ role: 'user', content: value });

        const thinking = addBubble('assistant', '…');
        thinking.closest('.msg').classList.add('thinking');
        try {
            const res = await fetch('{{ route('training.chat') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ page_id: pageId(), message: value, history: history.slice(0, -1) }),
            });
            const data = await res.json();
            thinking.closest('.msg').classList.remove('thinking');
            if (!res.ok) {
                thinking.textContent = '⚠️ ' + (data.error || 'Something went wrong.');
                thinking.closest('.msg-col').querySelector('.msg-actions')?.remove();
                history.pop();
                return;
            }
            thinking.textContent = data.text;
            history.push({ role: 'assistant', content: data.text });
        } catch (err) {
            thinking.closest('.msg').classList.remove('thinking');
            thinking.textContent = '⚠️ Network error.';
            thinking.closest('.msg-col').querySelector('.msg-actions')?.remove();
            history.pop();
        }
    });

    text.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            form.requestSubmit();
        }
    });
    text.addEventListener('input', () => {
        text.style.height = 'auto';
        text.style.height = text.scrollHeight + 'px';
    });
})();
</script>
@endpush
