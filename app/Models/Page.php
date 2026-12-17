<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Page extends Model
{
    protected $fillable = [
        'page_id', 'name', 'access_token', 'picture_url', 'ai_enabled', 'group_id',
        'ai_instructions', 'subscribed', 'last_error',
        'ig_account_id', 'ig_username', 'ig_picture_url',
    ];

    protected $hidden = ['access_token'];

    protected $attributes = [
        'ai_enabled' => true,
        'subscribed' => false,
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'ai_enabled' => 'boolean',
            'subscribed' => 'boolean',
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
     * Active agents who handle a page: given access directly or through its sales group.
     * Used to credit AI-taken orders to the page's salesperson.
     *
     * @return list<int>
     */
    public static function agentIdsFor(int $pageId): array
    {
        $groupId = DB::table('pages')->where('id', $pageId)->value('group_id');

        return DB::table('users')
            ->where('role', 'agent')
            ->where('active', true)
            ->where(fn ($q) => $q
                ->whereIn('id', DB::table('page_user')->where('page_id', $pageId)->select('user_id'))
                ->when($groupId, fn ($q2) => $q2->orWhereIn('id', DB::table('group_user')->where('group_id', $groupId)->select('user_id'))))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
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

    /** Pages a user may see. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->pageIds();

        return $ids === null ? $query : $query->whereIn('id', $ids);
    }
}
