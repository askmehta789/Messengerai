@php
    /** @var \App\Models\Group|null $group */
    $group ??= null;
    $selectedPages = collect(old('pages', $group?->pages->pluck('id')->all() ?? []))->map(fn ($id) => (int) $id)->all();
    $selectedUsers = collect(old('users', $group?->users->pluck('id')->all() ?? []))->map(fn ($id) => (int) $id)->all();
@endphp

<label>Group name
    <input name="name" value="{{ old('name', $group?->name) }}" placeholder="e.g. Kathmandu sales team" required>
</label>

<h3 class="form-sub">Pages <small class="muted">ticking a page already in another group moves it here</small></h3>
@if ($pages->isEmpty())
    <p class="muted">No pages connected yet.</p>
@else
    <div class="row" style="margin-bottom:8px">
        <button type="button" class="btn btn-ghost btn-sm" data-select="pages" data-select-pages="all">Select all</button>
        <button type="button" class="btn btn-ghost btn-sm" data-select="pages" data-select-pages="none">Clear</button>
    </div>
    <div class="page-checks">
        @foreach ($pages as $page)
            <label class="page-check">
                <input type="checkbox" name="pages[]" value="{{ $page->id }}" @checked(in_array($page->id, $selectedPages, true))>
                <span>
                    @if ($page->picture_url)
                        <img class="avatar" src="{{ $page->picture_url }}" alt="" referrerpolicy="no-referrer">
                    @else
                        <span class="avatar avatar-letter" style="--h:{{ crc32($page->name) % 360 }}">{{ mb_strtoupper(mb_substr($page->name, 0, 1)) }}</span>
                    @endif
                    {{ $page->name }}
                    @if ($page->group && $page->group->id !== $group?->id)
                        <small class="muted">({{ $page->group->name }})</small>
                    @endif
                </span>
            </label>
        @endforeach
    </div>
@endif

<h3 class="form-sub">Sales people <small class="muted">they'll see every page ticked above, on top of any page given to them directly</small></h3>
@if ($agents->isEmpty())
    <p class="muted">No agent accounts yet &mdash; add them in <a href="{{ route('team.index') }}">Team</a> first.</p>
@else
    <div class="row" style="margin-bottom:8px">
        <button type="button" class="btn btn-ghost btn-sm" data-select="users" data-select-pages="all">Select all</button>
        <button type="button" class="btn btn-ghost btn-sm" data-select="users" data-select-pages="none">Clear</button>
    </div>
    <div class="page-checks">
        @foreach ($agents as $agent)
            <label class="page-check">
                <input type="checkbox" name="users[]" value="{{ $agent->id }}" @checked(in_array($agent->id, $selectedUsers, true))>
                <span>
                    <span class="avatar avatar-letter" style="--h:{{ crc32($agent->name) % 360 }}">{{ mb_strtoupper(mb_substr($agent->name, 0, 1)) }}</span>
                    {{ $agent->name }}
                </span>
            </label>
        @endforeach
    </div>
@endif

@if ($errors->any())
    <div class="flash flash-err" style="border-radius:8px;margin-top:12px">{{ $errors->first() }}</div>
@endif

@once
@push('scripts')
<script>
document.querySelectorAll('[data-select-pages]').forEach(btn => {
    btn.addEventListener('click', () => {
        const form = btn.closest('form');
        const name = btn.dataset.select === 'users' ? 'users[]' : 'pages[]';
        form.querySelectorAll(`input[name="${name}"]`).forEach(cb => { cb.checked = btn.dataset.selectPages === 'all'; });
    });
});
</script>
@endpush
@endonce
