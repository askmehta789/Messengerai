@extends('layouts.app')
@section('title', 'Pages')

@section('content')
<main class="container container-wide">
    <div class="page-head">
        <div>
            <h1>Facebook pages</h1>
            <p class="muted">Connect every page you manage. Each page can have its own products and prices for the AI.</p>
        </div>
        <div class="row">
            <a class="btn btn-ghost" href="{{ route('pages.diagnostics') }}" title="Find out why messages are not arriving">🩺 Messages not arriving?</a>
            @if ($metaReady)
                <a class="btn btn-primary" href="{{ route('pages.connect') }}">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg>
                    Connect pages
                </a>
            @endif
        </div>
    </div>

    @php
        $connected = $pages->isNotEmpty();
        $followupsOn = \App\Models\Setting::get('followup_enabled') === '1';
        $receiving = $pages->where('subscribed', true)->isNotEmpty();
    @endphp
    <div class="steps">
        <div @class(['step', 'done' => $metaReady])><b>{{ $metaReady ? '✓' : '1' }}</b><div><strong>Meta app</strong><p>App ID and secret in .env</p></div></div>
        <div @class(['step', 'done' => $metaReady && $verifyToken])><b>{{ $metaReady && $verifyToken ? '✓' : '2' }}</b><div><strong>Webhook</strong><p>Callback URL in Messenger settings</p></div></div>
        <div @class(['step', 'done' => $connected])><b>{{ $connected ? '✓' : '3' }}</b><div><strong>Connect pages</strong><p>Login with Facebook</p></div></div>
        <div @class(['step', 'done' => $receiving])><b>{{ $receiving ? '✓' : '4' }}</b><div><strong>Receiving</strong><p>Messages arrive in the inbox</p></div></div>
    </div>

    @unless ($metaReady)
        <div class="card setup">
            <h2><span class="card-icon">🔑</span> First, connect your Meta app</h2>
            <ol>
                <li>Create an app at <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com/apps</a> (type: Business) and add the <strong>Messenger</strong> and <strong>Facebook Login</strong> products.</li>
                <li>Put the App ID and App Secret in the <code>.env</code> file as <code>META_APP_ID</code> and <code>META_APP_SECRET</code>, and choose any secret text for <code>META_VERIFY_TOKEN</code>.</li>
                <li>Run <code>php artisan config:cache</code> and reload this page.</li>
            </ol>
        </div>
    @endunless

    @if ($pages->isEmpty())
        <div class="card empty">
            <div class="empty-art">📄</div>
            <h3 style="margin-top:14px">No pages connected yet</h3>
            <p class="muted">Click <strong>Connect pages</strong>, log in with Facebook and tick all the pages you want in this inbox.</p>
        </div>
    @else
        @if ($errors->any())
            <div class="flash flash-err" style="border-radius:8px;margin-bottom:12px">{{ $errors->first() }}</div>
        @endif
        <div class="bulk-bar" id="bulk-bar">
            <input type="search" id="page-search" placeholder="Search {{ $pages->count() }} pages" aria-label="Search pages">
            <button type="button" class="btn btn-ghost btn-sm" data-select="all">Select all</button>
            <button type="button" class="btn btn-ghost btn-sm" data-select="empty">Select pages with no conversations</button>
            <button type="button" class="btn btn-ghost btn-sm" data-select="none">Clear</button>
            <span class="grow"></span>
            <span class="muted" id="bulk-count">Tick pages to remove them</span>
            <button type="button" class="btn btn-danger btn-sm" id="bulk-open" disabled>Remove selected</button>
        </div>

        <dialog class="dialog" id="bulk-dialog">
            <form method="post" action="{{ route('pages.bulk-destroy') }}" id="bulk-remove" class="dialog-form">
                @csrf @method('delete')
                <header class="dialog-head">
                    <h2 id="bulk-title">Remove pages</h2>
                    <button type="button" class="icon-btn" data-bulk-close aria-label="Close">✕</button>
                </header>
                <div class="dialog-body">
                    <p id="bulk-names" class="bulk-names"></p>
                    <p>This permanently deletes <strong id="bulk-conversations"></strong> with all their messages. It cannot be undone.</p>
                    <div id="bulk-orders-box" class="bulk-orders">
                        <p id="bulk-orders"></p>
                        <label class="check"><input type="checkbox" name="delete_orders" value="1"> Also delete their orders (export them from Orders first if you need them)</label>
                    </div>
                    <p class="muted small">Products that belong only to these pages are hidden, not deleted. Your pages on Facebook are not changed.</p>
                    <label>Type REMOVE to confirm
                        <input name="confirm" autocomplete="off" required pattern="REMOVE" placeholder="REMOVE">
                    </label>
                </div>
                <footer class="dialog-foot">
                    <button type="button" class="btn btn-ghost" data-bulk-close>Cancel</button>
                    <button type="submit" class="btn btn-danger">Remove pages</button>
                </footer>
            </form>
        </dialog>

        <div class="pages-grid">
        @foreach ($pages as $page)
            <div class="card page-card" data-page-name="{{ mb_strtolower($page->name) }}">
                <div class="page-card-head">
                    <input type="checkbox" class="page-pick" name="pages[]" value="{{ $page->id }}" form="bulk-remove" aria-label="Select {{ $page->name }}"
                           data-name="{{ $page->name }}" data-conversations="{{ $page->conversations_count }}" data-orders="{{ $page->orders_count }}">
                    @if ($page->picture_url)
                        <img class="avatar" src="{{ $page->picture_url }}" alt="" referrerpolicy="no-referrer">
                    @else
                        <span class="avatar avatar-letter" style="--h:{{ crc32($page->name) % 360 }}">{{ mb_strtoupper(mb_substr($page->name, 0, 1)) }}</span>
                    @endif
                    <div class="page-title">
                        <h2 title="{{ $page->name }}">{{ $page->name }}</h2>
                        <span class="muted">{{ number_format($page->conversations_count) }} {{ Str::plural('conversation', $page->conversations_count) }}</span>
                    </div>
                    <form method="post" action="{{ route('pages.update', $page) }}">
                        @csrf @method('patch')
                        <input type="hidden" name="ai_toggle" value="1">
                        <label class="switch" title="Turn AI auto-reply {{ $page->ai_enabled ? 'off' : 'on' }} for this page">
                            <input type="checkbox" name="ai_enabled" value="1" onchange="this.form.submit()" @checked($page->ai_enabled)>
                            <span class="switch-label">AI</span>
                        </label>
                    </form>
                </div>

                @if ($page->followupsPausedUntil())
                    <p class="page-limit">Follow-ups off until {{ $page->followupsPausedUntil()->format('j M, H:i') }}. AI replies continue.</p>
                @endif
                @if ($page->last_error)
                    <p class="error">{{ $page->last_error }}</p>
                @endif

                @php $team = $page->users->isEmpty() ? 'Admins only' : $page->users->pluck('name')->join(', '); @endphp
                <dl class="page-rows">
                    <dt>Messages</dt>
                    <dd>
                        @if ($page->subscribed && $page->followupsPausedUntil())
                            <span class="tag tag-human" title="Meta temporarily restricts sending from this page. AI replies continue; follow-ups start again {{ $page->followupsPausedUntil()->format('j M, H:i') }} if Meta refuses nothing more.">● Limited by Meta</span>
                        @elseif ($page->subscribed)
                            <span class="tag tag-ok">● Receiving</span>
                        @else
                            <span class="tag tag-human">● Not receiving</span>
                        @endif
                    </dd>
                    <dd></dd>

                    <dt>Follow-ups</dt>
                    <dd @class(['muted' => ! $followupsOn || ! $page->followups_enabled])>{{ ! $followupsOn ? 'Off for all pages' : ($page->followups_enabled ? 'On' : 'Off') }}</dd>
                    <dd>
                        @if ($followupsOn)
                            <form method="post" action="{{ route('pages.update', $page) }}">
                                @csrf @method('patch')
                                <input type="hidden" name="followups_toggle" value="1">
                                <label class="switch switch-bare" title="Turn automatic follow-ups {{ $page->followups_enabled ? 'off' : 'on' }} for this page">
                                    <input type="checkbox" name="followups_enabled" value="1" onchange="this.form.submit()" @checked($page->followups_enabled) aria-label="Follow-ups for {{ $page->name }}">
                                </label>
                            </form>
                        @else
                            <a href="{{ route('training.followups') }}">Turn on</a>
                        @endif
                    </dd>

                    <dt>Team</dt>
                    <dd title="{{ $team }}">{{ $team }}</dd>
                    <dd><a href="{{ route('team.index') }}">Manage</a></dd>

                    <dt>Sales group</dt>
                    <dd @class(['muted' => ! $page->group]) title="{{ $page->group->name ?? '' }}">{{ $page->group->name ?? 'No group' }}</dd>
                    <dd><a href="{{ route('groups.index') }}">{{ $page->group ? 'Manage' : 'Add' }}</a></dd>

                    <dt>Instagram</dt>
                    @if (! \App\Services\MetaGraph::instagramEnabled())
                        <dd class="muted">Off</dd>
                        <dd><a href="#instagram-setup">Turn on</a></dd>
                    @elseif ($page->ig_account_id)
                        <dd title="{{ $page->ig_username ? '@'.$page->ig_username : 'Instagram' }}">{{ $page->ig_username ? '@'.$page->ig_username : 'Connected' }}</dd>
                        <dd><span class="tag {{ $page->subscribed ? 'tag-ok' : 'tag-human' }}">{{ $page->subscribed ? 'On' : 'Not receiving' }}</span></dd>
                    @else
                        <dd class="muted">Not linked</dd>
                        <dd><a href="#instagram-setup">Link</a></dd>
                    @endif
                </dl>

                <details class="page-advanced">
                    <summary>⚙️ AI knowledge &amp; connection <span class="chev">▾</span></summary>
                    <div class="advanced-body">
                        <form method="post" action="{{ route('pages.update', $page) }}">
                            @csrf @method('patch')
                            <label>What the AI should know about this page
                                <textarea name="ai_instructions" rows="7" placeholder="Example:
Product: Dashain special combo - Rs. 2,499 (was Rs. 3,200)
Delivery: inside Kathmandu valley free, outside Rs. 150, 2-4 days
Payment: cash on delivery, eSewa, Khalti
To order, ask for name, phone number and full address.">{{ $page->ai_instructions }}</textarea>
                            </label>
                            <div class="row">
                                <button class="btn btn-primary btn-sm">Save</button>
                                <span class="grow"></span>
                                <button class="btn btn-ghost btn-sm" form="resub-{{ $page->id }}">↻ Re-subscribe</button>
                                <button class="btn btn-danger btn-sm" form="del-{{ $page->id }}">Disconnect</button>
                            </div>
                        </form>
                    </div>
                </details>
                <form id="resub-{{ $page->id }}" method="post" action="{{ route('pages.resubscribe', $page) }}" hidden>@csrf</form>
                <form id="del-{{ $page->id }}" method="post" action="{{ route('pages.destroy', $page) }}" hidden
                      onsubmit="return confirm('Disconnect this page? Its {{ $page->conversations_count }} conversation(s) will be deleted from this inbox. A page with orders is kept.')">@csrf @method('delete')</form>
            </div>
        @endforeach
        </div>
    @endif

    <div class="card setup" style="margin-top:16px">
        <h2><span class="card-icon">⚙️</span> Meta app settings</h2>
        <p class="muted" style="margin-top:-6px">Paste these into your Meta app dashboard.</p>
        <dl class="kv">
            <dt>Webhook callback URL <br><small class="muted">Messenger → Settings → Webhooks</small></dt>
            <dd><code>{{ $webhookUrl }}</code></dd>
            <dd><button type="button" class="btn btn-ghost btn-sm copy" data-copy="{{ $webhookUrl }}">Copy</button></dd>

            <dt>Verify token</dt>
            <dd><code>{{ $verifyToken ?: 'not set: add META_VERIFY_TOKEN to .env' }}</code></dd>
            <dd>@if ($verifyToken)<button type="button" class="btn btn-ghost btn-sm copy" data-copy="{{ $verifyToken }}">Copy</button>@endif</dd>

            <dt>Webhook fields: Page <br><small class="muted">Webhooks → object “Page”</small></dt>
            <dd><code>{{ implode(', ', \App\Services\MetaGraph::pageWebhookFields()) }}</code></dd>
            <dd></dd>

            <dt>Webhook fields: Instagram <br><small class="muted">Instagram settings → Webhooks, same callback URL</small></dt>
            <dd><code>{{ implode(', ', \App\Services\MetaGraph::instagramWebhookFields()) }}</code></dd>
            <dd></dd>

            <dt>OAuth redirect URI <br><small class="muted">Facebook Login → Settings</small></dt>
            <dd><code>{{ $callbackUrl }}</code></dd>
            <dd><button type="button" class="btn btn-ghost btn-sm copy" data-copy="{{ $callbackUrl }}">Copy</button></dd>

            <dt>Privacy policy URL <br><small class="muted">App settings → Basic</small></dt>
            <dd><code>{{ route('privacy') }}</code></dd>
            <dd><button type="button" class="btn btn-ghost btn-sm copy" data-copy="{{ route('privacy') }}">Copy</button></dd>
        </dl>
    </div>

    <div class="card setup" id="instagram-setup">
        <h2><span class="card-icon"><span class="ch-icon ch-instagram"></span></span> Connect Instagram</h2>
        <p class="muted" style="margin-top:-6px">Instagram DMs come in through the Facebook Page the Instagram account is linked to.</p>
        <ol>
            <li>The Instagram account must be a <strong>Business or Creator</strong> account (Instagram app → Settings → Account type and tools).</li>
            <li>Link it to the Facebook Page: Meta Business Suite → <strong>Settings → Instagram accounts → Connect</strong>.</li>
            <li>In the Instagram app: Settings → <strong>Messages and story replies → Message controls → Connected tools</strong> → turn on <strong>Allow access to messages</strong>.</li>
            <li>In the Meta app dashboard: Use cases → Messenger from Meta → <strong>Instagram settings → Webhooks → Add callback URL</strong>, with the same callback URL and verify token as above, then subscribe to the Instagram fields listed above.</li>
            <li>In the Meta app dashboard, add <code>instagram_basic</code> and <code>instagram_manage_messages</code> under <strong>Permissions and features</strong>. Only then set <code>META_INSTAGRAM=true</code> in <code>.env</code> and run <code>php artisan config:cache</code>. Turning it on earlier makes Facebook block the login with “Invalid Scopes”.</li>
            <li>Back here, click <strong>Connect pages</strong> again and allow the Instagram permissions, or <strong>↻ Re-subscribe</strong> on the page. The page card then shows the Instagram account as <strong>Connected</strong>.</li>
        </ol>
        <p class="muted small">For customers' messages (not only people with a role on the app) Meta must approve <code>instagram_basic</code> and <code>instagram_manage_messages</code> in App Review. Use <a href="{{ route('pages.diagnostics') }}">🩺 Messages not arriving?</a> to check each step.</p>
    </div>

    <div class="card setup" id="comments-setup">
        <h2><span class="card-icon">💬</span> Connect comments <small class="muted">{{ \App\Services\MetaGraph::commentsEnabled() ? 'turned on' : 'turned off' }}</small></h2>
        <ol>
            <li>In the Meta app dashboard, add <code>pages_read_user_content</code> and <code>pages_manage_engagement</code> (and <code>instagram_manage_comments</code> if you use Instagram).</li>
            <li>In the webhook settings, subscribe the <strong>Page</strong> object to <code>feed</code>, and the <strong>Instagram</strong> object to <code>comments</code>.</li>
            <li>Only then set <code>META_COMMENTS=true</code> in <code>.env</code> and run <code>php artisan config:cache</code>. Turning it on earlier makes Facebook block the login with “Invalid Scopes”.</li>
            <li>Back here, click <strong>Connect pages</strong> again and allow the new permissions for every page.</li>
            <li>To let the AI answer comments, turn it on in <a href="{{ route('settings') }}">AI settings</a>.</li>
        </ol>
        <p class="muted small">For comments by customers Meta must approve these permissions in App Review. Only comments written after the setup appear here.</p>
    </div>
</main>
@endsection

@push('scripts')
<script>
(() => {
    const dialog = document.getElementById('bulk-dialog');
    if (!dialog) return;
    const $ = id => document.getElementById(id);
    const picks = [...document.querySelectorAll('.page-pick')];
    const visible = p => !p.closest('.page-card').hidden;
    const plural = (n, word) => `${n.toLocaleString()} ${word}${n === 1 ? '' : 's'}`;
    const selected = () => picks.filter(p => p.checked);

    function refresh() {
        const n = selected().length;
        $('bulk-count').textContent = n ? `${plural(n, 'page')} selected` : 'Tick pages to remove them';
        $('bulk-open').disabled = !n;
        picks.forEach(p => p.closest('.page-card').classList.toggle('picked', p.checked));
    }
    picks.forEach(p => p.addEventListener('change', refresh));

    // Pages hidden by the search are never selected by accident.
    $('page-search').addEventListener('input', e => {
        const q = e.target.value.trim().toLowerCase();
        picks.forEach(p => {
            const card = p.closest('.page-card');
            card.hidden = !card.dataset.pageName.includes(q);
            if (card.hidden) p.checked = false;
        });
        refresh();
    });
    document.querySelectorAll('[data-select]').forEach(btn => btn.addEventListener('click', () => {
        picks.forEach(p => {
            p.checked = visible(p) && (btn.dataset.select === 'all' || (btn.dataset.select === 'empty' && p.dataset.conversations === '0'));
        });
        refresh();
    }));

    $('bulk-open').addEventListener('click', () => {
        const chosen = selected();
        const sum = key => chosen.reduce((t, p) => t + Number(p.dataset[key]), 0);
        const orders = sum('orders');
        const withOrders = chosen.filter(p => Number(p.dataset.orders) > 0).length;
        $('bulk-title').textContent = `Remove ${plural(chosen.length, 'page')}?`;
        $('bulk-names').textContent = chosen.map(p => p.dataset.name).join(', ');
        $('bulk-conversations').textContent = plural(sum('conversations'), 'conversation');
        $('bulk-orders-box').hidden = !orders;
        $('bulk-orders').textContent = `${plural(withOrders, 'selected page')} with ${plural(orders, 'order')}: kept unless you tick this box.`;
        $('bulk-remove').elements.delete_orders.checked = false;
        $('bulk-remove').elements.confirm.value = '';
        dialog.showModal();
    });
    document.querySelectorAll('[data-bulk-close]').forEach(b => b.addEventListener('click', () => dialog.close()));
    refresh();
})();

document.addEventListener('click', async e => {
    const btn = e.target.closest('[data-copy]');
    if (!btn) return;
    try {
        await navigator.clipboard.writeText(btn.dataset.copy);
        btn.textContent = 'Copied ✓';
        setTimeout(() => { btn.textContent = 'Copy'; }, 1500);
    } catch {
        prompt('Copy this:', btn.dataset.copy);
    }
});
</script>
@endpush
