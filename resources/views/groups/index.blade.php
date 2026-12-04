@extends('layouts.app')
@section('title', 'Groups')

@section('content')
<main class="container container-wide">
    <div class="page-head">
        <div>
            <h1>Sales groups</h1>
            <p class="muted">Group your sales people by the pages they work on, with one AI on/off switch per group.</p>
        </div>
        <a class="btn btn-primary" href="#add-group">+ New group</a>
    </div>

    @if ($groups->isEmpty())
        <div class="card empty">
            <div class="empty-art">👥</div>
            <h3 style="margin-top:14px">No groups yet</h3>
            <p class="muted">Create one below to assign pages to a team and control their AI together.</p>
        </div>
    @else
        <div class="groups-grid">
        @foreach ($groups as $group)
            <div class="card page-card group-card" style="--h:{{ crc32($group->name) % 360 }}">
                <div class="page-card-head">
                    <span class="avatar avatar-letter" style="--h:{{ crc32($group->name) % 360 }}">{{ mb_strtoupper(mb_substr($group->name, 0, 1)) }}</span>
                    <div class="grow">
                        <h2>{{ $group->name }}</h2>
                        <span class="muted">{{ $group->pages->count() }} {{ \Illuminate\Support\Str::plural('page', $group->pages->count()) }} &middot; {{ $group->users_count }} {{ \Illuminate\Support\Str::plural('person', $group->users_count) }}</span>
                    </div>
                    <form method="post" action="{{ route('groups.ai', $group) }}">
                        @csrf @method('patch')
                        <label class="switch" title="Turn AI {{ $group->ai_enabled ? 'off' : 'on' }} for this group">
                            <input type="checkbox" name="ai_enabled" value="1" onchange="this.form.submit()" @checked($group->ai_enabled)>
                            <span class="switch-label">✨ AI {{ $group->ai_enabled ? 'on' : 'off' }}</span>
                        </label>
                    </form>
                </div>

                <div class="group-roster">
                    <div class="group-roster-col">
                        <h4>Pages</h4>
                        <div class="page-chips">
                            @forelse ($group->pages as $page)
                                <span class="page-chip">{{ $page->name }}</span>
                            @empty
                                <span class="muted small">none yet</span>
                            @endforelse
                        </div>
                    </div>
                    <div class="group-roster-col">
                        <h4>Team</h4>
                        <div class="page-chips">
                            @forelse ($group->users as $member)
                                <span class="page-chip">{{ $member->name }}</span>
                            @empty
                                <span class="muted small">no one yet</span>
                            @endforelse
                        </div>
                    </div>
                </div>

                <form method="post" action="{{ route('groups.destroy', $group) }}" style="margin-top:auto" onsubmit="return confirm('Remove {{ $group->name }}? Its pages and members are unassigned, not deleted.')">
                    @csrf @method('delete')
                    <div class="row" style="justify-content:flex-end">
                        <a class="btn btn-ghost btn-sm" href="{{ route('groups.edit', $group) }}">Edit</a>
                        <button class="btn btn-danger btn-sm">Remove</button>
                    </div>
                </form>
            </div>
        @endforeach
        </div>
    @endif

    <form method="post" action="{{ route('groups.store') }}" class="card" id="add-group">
        @csrf
        <h2><span class="card-icon">➕</span> New group</h2>
        @include('groups._form', ['group' => null])
        <div class="row" style="margin-top:16px">
            <button class="btn btn-primary">Create group</button>
        </div>
    </form>
</main>
@endsection
