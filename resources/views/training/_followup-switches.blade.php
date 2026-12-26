{{-- The main follow-up switch and one switch per page. Used on AI settings and on Train AI > Follow-ups. Saves at once. --}}
@php
    $switchPages = \App\Models\Page::orderBy('name')->get(['id', 'name', 'followups_enabled', 'restricted_at']);
    $followupsOn = \App\Models\Setting::get('followup_enabled') === '1';
@endphp
<div id="followup-switches">
    <div class="switch-head">
        <h2><span class="card-icon">🔔</span> {{ $title }}</h2>
        <label class="switch"><input type="checkbox" name="followup_enabled" value="1" data-switch="" @checked($followupsOn) aria-label="Follow-ups for all pages"></label>
    </div>
    <p class="muted small" data-state></p>
    @if ($switchPages->count() > 8)
        <input type="search" id="switch-search" placeholder="Search {{ $switchPages->count() }} pages" aria-label="Search pages">
    @endif
    <div class="switch-list">
        @foreach ($switchPages as $page)
            <label class="switch-row">
                <span class="switch-name" title="{{ $page->name }}">{{ $page->name }}</span>
                @if ($page->followupsPausedUntil())
                    <span class="tag tag-human" title="Meta limits this page: no follow-ups until then, also when switched on">Paused until {{ $page->followupsPausedUntil()->format('j M, H:i') }}</span>
                @endif
                <span class="switch"><input type="checkbox" data-switch="{{ $page->id }}" @checked($page->followups_enabled)></span>
            </label>
        @endforeach
    </div>
    <p class="error" data-error hidden></p>
</div>

@push('scripts')
<script>
(() => {
    const box = document.getElementById('followup-switches');
    const main = box.querySelector('[data-switch=""]');
    const perPage = [...box.querySelectorAll('.switch-list [data-switch]')];
    function showState() {
        const on = perPage.filter(i => i.checked).length;
        box.classList.toggle('all-off', !main.checked);
        box.querySelector('[data-state]').textContent = main.checked
            ? `On for ${on} of ${perPage.length} pages. Only where AI replies are on too.`
            : 'Off for all pages. AI replies to customers continue.';
    }
    async function save(input) {
        const res = await fetch(@json(route('training.followups.switch')), {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ on: input.checked, page: input.dataset.switch || null }),
        });
        if (!res.ok) throw new Error('Please reload the page and try again.');
    }
    box.addEventListener('change', async e => {
        const input = e.target.closest('[data-switch]');
        if (!input) return;
        const error = box.querySelector('[data-error]');
        error.hidden = true;
        // Not "disabled": a disabled box would be missing if the settings form is saved right now.
        input.style.pointerEvents = 'none';
        try {
            await save(input);
        } catch (err) {
            input.checked = !input.checked;
            error.textContent = 'Not saved. ' + err.message;
            error.hidden = false;
        }
        input.style.pointerEvents = '';
        showState();
    });
    const search = document.getElementById('switch-search');
    search?.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        box.querySelectorAll('.switch-row').forEach(row => { row.hidden = !row.querySelector('.switch-name').textContent.toLowerCase().includes(q); });
    });
    search?.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    showState();
})();
</script>
@endpush
