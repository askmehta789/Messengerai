<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Page extends Model
{
    /** How long follow-ups rest after Meta last refused a message because of a restriction. */
    public const RESTRICTION_HOURS = 24;

    protected $fillable = [
        'page_id', 'name', 'access_token', 'picture_url', 'ai_enabled', 'followups_enabled', 'group_id',
        'ai_instructions', 'subscribed', 'last_error', 'restricted_at',
        'ig_account_id', 'ig_username', 'ig_picture_url',
    ];

    protected $hidden = ['access_token'];

    protected $attributes = [
        'ai_enabled' => true,
        'followups_enabled' => true,
        'subscribed' => false,
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'ai_enabled' => 'boolean',
            'followups_enabled' => 'boolean',
            'subscribed' => 'boolean',
            'restricted_at' => 'datetime',
        ];
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * The salesperson for a page's orders: the one active member of the page's sales group.
     * Null when the page has no group, or its group has no one or several active members.
     */
    public static function salespersonFor(int $pageId): ?int
    {
        $groupId = DB::table('pages')->where('id', $pageId)->value('group_id');
        if (! $groupId) {
            return null;
        }

        $members = DB::table('group_user')
            ->join('users', 'users.id', '=', 'group_user.user_id')
            ->where('group_user.group_id', $groupId)
            ->where('users.active', true)
            ->limit(2)
            ->pluck('users.id');

        return $members->count() === 1 ? (int) $members->first() : null;
    }

    /**
     * The same rule as salespersonFor(), for all pages at once.
     *
     * @return Collection<int, object{id: int, name: string}> page id => salesperson; pages without one are left out
     */
    public static function salespeople(): Collection
    {
        $byGroup = DB::table('group_user')
            ->join('users', 'users.id', '=', 'group_user.user_id')
            ->where('users.active', true)
            ->get(['group_user.group_id', 'users.id', 'users.name'])
            ->groupBy('group_id')
            ->filter(fn (Collection $members) => $members->count() === 1)
            ->map(fn (Collection $members) => $members->first());

        return DB::table('pages')->whereIn('group_id', $byGroup->keys())->pluck('group_id', 'id')
            ->map(fn ($groupId) => $byGroup[$groupId]);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /** Whether the AI is on for this page right now: master switch, schedule, sales group and page. */
    public function aiAllowed(): bool
    {
        return $this->ai_enabled
            && Setting::get('ai_master_enabled') === '1'
            && Setting::aiScheduleAllowsNow()
            && (! $this->group || $this->group->ai_enabled);
    }

    /** When follow-ups start again after a restriction by Meta; null when the page is not restricted. */
    public function followupsPausedUntil(): ?Carbon
    {
        $until = $this->restricted_at?->copy()->addHours(self::RESTRICTION_HOURS);

        return $until?->isFuture() ? $until : null;
    }

    /** Pages a user may see. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->pageIds();

        return $ids === null ? $query : $query->whereIn('id', $ids);
    }
}
