{{-- One comment thread: post, first comment, replies, and the reply box. --}}
@php
    use App\Models\Comment;
    $rows = collect([$thread])->merge($thread->replies);
    // The box answers the newest customer comment that still exists.
    $target = $rows->filter(fn ($c) => $c->direction === 'in' && ! $c->deleted)->last();
    $target?->setRelation('page', $thread->page);
    $isAdmin = auth()->user()->isAdmin();
@endphp
<article class="card cmt" data-thread="{{ $thread->id }}">
    <header class="cmt-head">
        <span class="cmt-ch cmt-ch-{{ $thread->channel }}">{{ Comment::CHANNELS[$thread->channel] ?? $thread->channel }}</span>
        <span class="page-chip page-chip-hl" style="--h:{{ crc32($thread->page->name) % 360 }}">{{ $thread->page->name }}</span>
        @if ($thread->needs_human)<span class="tag cmt-tag-human">Needs a person</span>@endif
        @if ($thread->thread_status === 'done')<span class="tag cmt-tag-done">✓ Done</span>@endif
        <span class="grow"></span>
        <button type="button" class="btn btn-ghost btn-sm" data-act="status" data-url="{{ route('comments.status', $thread) }}" data-value="{{ $thread->thread_status === 'done' ? 'open' : 'done' }}">
            {{ $thread->thread_status === 'done' ? 'Reopen' : '✓ Mark done' }}
        </button>
    </header>

    @if ($thread->post)
        <div class="cmt-post">
            @if ($thread->post->picture_url)<img src="{{ $thread->post->picture_url }}" alt="" loading="lazy" onerror="this.remove()">@endif
            <span class="cmt-post-text">{{ $thread->post->message ? Str::limit($thread->post->message, 140) : 'Post text not available' }}</span>
            @if ($thread->post->permalink && Str::startsWith($thread->post->permalink, 'https://'))
                <a href="{{ $thread->post->permalink }}" target="_blank" rel="noopener noreferrer">Open post ↗</a>
            @endif
        </div>
    @endif

    <div class="cmt-rows">
        @foreach ($rows as $c)
            <div @class(['cmt-row', 'cmt-reply' => ! $loop->first, 'cmt-out' => $c->direction === 'out', 'cmt-gone' => $c->deleted || $c->hidden])>
                <span class="avatar avatar-letter cmt-avatar" style="--h:{{ crc32($c->authorLabel()) % 360 }}">{{ mb_strtoupper(mb_substr(ltrim($c->authorLabel(), '@'), 0, 1)) }}</span>
                <div class="cmt-body">
                    <div class="cmt-meta">
                        <strong>{{ $c->authorLabel() }}</strong>
                        @if ($c->direction === 'out')
                            <span class="tag">{{ ['ai' => '✨ AI', 'agent' => '👤 '.($c->user?->name ?? 'Team'), 'business_suite' => 'Replied on '.(Comment::CHANNELS[$c->channel] ?? 'Meta')][$c->sender_type] ?? $c->sender_type }}</span>
                        @endif
                        <span class="muted small" title="{{ $c->commented_at?->format('j M Y, H:i') }}">{{ $c->commented_at?->diffForHumans() }}</span>
                        @if ($c->deleted)<span class="tag">Deleted</span>@elseif ($c->hidden)<span class="tag">Hidden</span>@endif
                    </div>
                    <div class="cmt-text">{{ $c->text ?: ($c->attachment_url ? '' : '[photo or sticker]') }}</div>
                    @if ($c->attachment_url && Str::startsWith($c->attachment_url, 'https://'))
                        <a class="small" href="{{ $c->attachment_url }}" target="_blank" rel="noopener noreferrer">📎 Attachment</a>
                    @endif
                    @if ($c->private_text)
                        <div class="cmt-private">✉️ Private message sent: {{ $c->private_text }}
                            @if ($c->conversation_id)<a href="{{ route('inbox') }}#c{{ $c->conversation_id }}">Open inbox</a>@endif
                        </div>
                    @endif
                    @if ($c->status === 'failed' || $c->error)<div class="cmt-error">⚠ {{ $c->status === 'failed' ? 'Not sent: ' : '' }}{{ $c->error }}</div>@endif
                    @if ($c->private_error)<div class="cmt-error">⚠ Private message failed: {{ $c->private_error }}</div>@endif
                    @if (! $c->deleted && $c->comment_id)
                        <div class="cmt-actions">
                            @if ($c->direction === 'in')
                                <button type="button" data-act="hide" data-url="{{ route('comments.hide', $c) }}" data-value="{{ $c->hidden ? 0 : 1 }}">{{ $c->hidden ? 'Unhide' : 'Hide' }}</button>
                            @endif
                            @if ($isAdmin)
                                <button type="button" class="danger" data-act="delete" data-url="{{ route('comments.destroy', $c) }}">Delete</button>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @if ($target)
        <form class="cmt-form" data-reply="{{ route('comments.reply', $target) }}" data-private="{{ route('comments.private', $target) }}" data-suggest="{{ route('comments.suggest', $target) }}">
            <textarea name="text" rows="2" maxlength="{{ $target->maxText() }}" placeholder="Reply to {{ $target->authorLabel() }}…" aria-label="Reply"></textarea>
            <div class="row cmt-buttons">
                <button type="button" class="btn btn-soft btn-sm" data-act="suggest">✨ AI draft</button>
                <span class="grow"></span>
                @if ($target->canReplyPrivately())
                    <button type="button" class="btn btn-ghost btn-sm" data-act="private" title="Meta allows one private message per comment, within 7 days">✉️ Send privately</button>
                @endif
                <button type="submit" class="btn btn-primary btn-sm">Reply publicly</button>
            </div>
        </form>
    @endif
    <div class="cmt-error" data-error role="alert" hidden></div>
</article>
