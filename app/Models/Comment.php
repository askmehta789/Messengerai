<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A public comment on a Facebook or Instagram post, or our reply to one.
 *
 * A thread is the first comment (root_id null) plus its replies; the thread's
 * state (open/done, needs_human, ai_stopped) lives on that first comment.
 */
class Comment extends Model
{
    public const CHANNELS = ['facebook' => 'Facebook', 'instagram' => 'Instagram'];

    /** Meta accepts a private reply only this long after the comment. */
    public const PRIVATE_REPLY_DAYS = 7;

    /** Automatic replies per thread, so the AI never argues endlessly in public. */
    public const MAX_AI_REPLIES = 3;

    /** Instagram rejects longer comments. */
    public const MAX_TEXT_INSTAGRAM = 300;

    public const MAX_TEXT = 2000;

    protected $fillable = [
        'page_id', 'comment_post_id', 'root_id', 'channel', 'comment_id', 'direction', 'sender_type',
        'author_id', 'author_name', 'user_id', 'text', 'attachment_url', 'status', 'error', 'hidden', 'deleted',
        'commented_at', 'thread_status', 'needs_human', 'ai_stopped', 'last_activity_at',
        'private_replied_at', 'private_text', 'private_error', 'conversation_id',
        'ai_model', 'input_tokens', 'output_tokens',
    ];

    protected $attributes = [
        'channel' => 'facebook',
        'direction' => 'in',
        'sender_type' => 'customer',
        'status' => 'sent',
        'hidden' => false,
        'deleted' => false,
        'thread_status' => 'open',
        'needs_human' => false,
        'ai_stopped' => false,
    ];

    protected function casts(): array
    {
        return [
            'hidden' => 'boolean',
            'deleted' => 'boolean',
            'needs_human' => 'boolean',
            'ai_stopped' => 'boolean',
            'commented_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'private_replied_at' => 'datetime',
        ];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(CommentPost::class, 'comment_post_id');
    }

    public function root(): BelongsTo
    {
        return $this->belongsTo(self::class, 'root_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'root_id')->orderBy('commented_at')->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** First comments of threads. */
    public function scopeThreads(Builder $query): Builder
    {
        return $query->whereNull('root_id');
    }

    /** Comments of the pages a user may see. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->pageIds();

        return $ids === null ? $query : $query->whereIn('page_id', $ids);
    }

    /** The first comment of this comment's thread (itself when it is the first). */
    public function thread(): self
    {
        return $this->root_id ? ($this->root ?? $this) : $this;
    }

    public function isInstagram(): bool
    {
        return $this->channel === 'instagram';
    }

    public function maxText(): int
    {
        return $this->isInstagram() ? self::MAX_TEXT_INSTAGRAM : self::MAX_TEXT;
    }

    public function authorLabel(): string
    {
        if ($this->direction === 'out') {
            return $this->page?->name ?? 'Page';
        }
        if ($this->author_name) {
            return ($this->isInstagram() ? '@' : '').$this->author_name;
        }

        return $this->isInstagram() ? 'Instagram user' : 'Facebook user';
    }

    public function canReplyPrivately(): bool
    {
        return $this->direction === 'in'
            && ! $this->deleted
            && $this->comment_id !== null
            && $this->private_replied_at === null
            && $this->commented_at !== null
            && $this->commented_at->gt(now()->subDays(self::PRIVATE_REPLY_DAYS));
    }

    /** Whether the AI may answer this comment by itself. */
    public function aiMayReply(): bool
    {
        $thread = $this->thread();

        return $this->direction === 'in'
            && ! $this->deleted
            && ! $this->hidden
            && ! $thread->ai_stopped
            && Setting::get('comments_ai_enabled') === '1'
            && $this->page->aiAllowed()
            && $this->commented_at?->gt(now()->subDay()) === true
            && self::where('root_id', $thread->id)->where('sender_type', 'ai')->where('status', 'sent')->count() < self::MAX_AI_REPLIES
            // Our own pages commenting on each other would make the AI talk to itself.
            && ! ($this->author_id && Page::where('page_id', $this->author_id)->orWhere('ig_account_id', $this->author_id)->exists());
    }
}
