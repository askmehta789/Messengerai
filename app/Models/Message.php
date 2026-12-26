<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    /** Shown in place of a message its sender took back. */
    public const UNSENT = '🚫 Message unsent';

    protected $fillable = [
        'conversation_id', 'mid', 'direction', 'sender_type', 'text', 'attachments',
        'user_id', 'status', 'error', 'error_details', 'retries', 'ai_provider', 'ai_model', 'input_tokens',
        'output_tokens', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'attachments' => 'array',
            'error_details' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A new message has not been read yet, and a new customer message is an answer. */
    protected static function booted(): void
    {
        static::created(fn (Message $m) => Conversation::whereKey($m->conversation_id)
            ->whereNotNull('read_at')->update(['read_at' => null]));
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'direction' => $this->direction,
            'sender_type' => $this->sender_type,
            'sender_name' => $this->user?->name,
            'text' => $this->text,
            'attachments' => $this->attachments ?? [],
            'status' => $this->status,
            'error' => $this->error,
            'error_details' => $this->error_details,
            'retries' => (int) $this->retries,
            'ai_model' => $this->ai_model,
            'sent_at' => ($this->sent_at ?? $this->created_at)?->toIso8601String(),
        ];
    }
}
