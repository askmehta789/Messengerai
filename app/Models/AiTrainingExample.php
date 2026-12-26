<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiTrainingExample extends Model
{
    public const REPLY = 'reply';

    public const FOLLOWUP = 'followup';

    protected $fillable = [
        'type', 'message_id', 'page_id', 'customer_message', 'our_message', 'wrong_answer', 'correct_answer', 'created_by',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeReplies(Builder $query): Builder
    {
        return $query->where('type', self::REPLY);
    }

    public function scopeFollowups(Builder $query): Builder
    {
        return $query->where('type', self::FOLLOWUP);
    }

    /** Replaces phone numbers (Latin or Nepali digits); prices stay. */
    public static function withoutNumbers(string $text): string
    {
        return preg_replace('/(?<![\p{Nd},.])\+?\p{Nd}(?:[\s-]?\p{Nd}){6,}/u', '(number)', $text) ?? $text;
    }

    /** Examples that apply to this page: the global ones (page_id null) plus this page's own. */
    public function scopeForPage(Builder $query, ?int $pageId): Builder
    {
        return $pageId === null
            ? $query->whereNull('page_id')
            : $query->where(fn ($q) => $q->whereNull('page_id')->orWhere('page_id', $pageId));
    }
}
