<?php

namespace App\Models;

use App\Services\OrderDetails;
use App\Services\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Conversation extends Model
{
    protected $fillable = [
        'page_id', 'channel', 'psid', 'customer_name', 'customer_pic', 'phone', 'phone_at', 'phone_seen_at', 'details_at', 'last_message_text',
        'last_message_from', 'last_message_at', 'last_customer_message_at', 'followup_sent_at', 'read_at',
        'unread_count', 'ai_enabled', 'ai_paused_until', 'needs_human', 'status',
        'ad_id', 'ad_title', 'ad_context', 'labels', 'notes',
    ];

    /** Labels a team can put on a conversation. */
    public const LABELS = ['Interested', 'Ordered', 'Delivered', 'Follow up', 'VIP', 'Complaint'];

    public const CHANNELS = ['messenger' => 'Messenger', 'instagram' => 'Instagram'];

    /** Mirror the column defaults so new, unsaved models behave the same as loaded ones. */
    protected $attributes = [
        'channel' => 'messenger',
        'unread_count' => 0,
        'ai_enabled' => true,
        'needs_human' => false,
        'status' => 'open',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'last_customer_message_at' => 'datetime',
            'followup_sent_at' => 'datetime',
            'read_at' => 'datetime',
            'phone_at' => 'datetime',
            'phone_seen_at' => 'datetime',
            'details_at' => 'datetime',
            'ai_paused_until' => 'datetime',
            'ai_enabled' => 'boolean',
            'needs_human' => 'boolean',
            'ad_context' => 'array',
            'labels' => 'array',
        ];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest('id');
    }

    public function checkoutLinks(): HasMany
    {
        return $this->hasMany(CheckoutLink::class)->latest('id');
    }

    /** Conversations of the pages a user may see. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->pageIds();

        return $ids === null ? $query : $query->whereIn('page_id', $ids);
    }

    public function isInstagram(): bool
    {
        return $this->channel === 'instagram';
    }

    /** Messenger and Instagram only allow free-form replies within 24 hours of the customer's last message. */
    public function withinReplyWindow(): bool
    {
        return $this->last_customer_message_at !== null
            && $this->last_customer_message_at->gt(now()->subHours(24));
    }

    /** Whether the AI is currently allowed to answer in this conversation. */
    public function aiActive(): bool
    {
        if (! $this->ai_enabled || ! $this->page->aiAllowed()) {
            return false;
        }

        return $this->ai_paused_until === null || $this->ai_paused_until->isPast();
    }

    /**
     * The customer read our newest message a while ago, did not answer, and got no follow-up since
     * their last message. Chats waiting for a person and customers who just ordered are left alone.
     */
    public function scopeDueForFollowup(Builder $query, int $afterMinutes): Builder
    {
        return $query->where('status', '!=', 'done')
            ->where('needs_human', false)
            ->where('last_message_from', '!=', 'customer')
            ->where('read_at', '<=', now()->subMinutes($afterMinutes))
            ->where('last_customer_message_at', '>', now()->subHours(23)->subMinutes(30))
            ->where(fn ($q) => $q->whereNull('followup_sent_at')
                ->orWhereColumn('followup_sent_at', '<', 'last_customer_message_at'))
            ->whereDoesntHave('orders', fn ($q) => $q->where('orders.created_at', '>=', now()->subDays(3)));
    }

    /** The customer sent a phone number, and nobody has saved an order or called yet. */
    public function scopeWaitingForCall(Builder $query): Builder
    {
        return $query->whereNotNull('phone_at')->where('status', '!=', 'done');
    }

    /** Sent a number and nothing else: a salesperson calls them. */
    public function scopeOnlyNumber(Builder $query): Builder
    {
        return $query->waitingForCall()->whereNull('details_at');
    }

    /** Sent a number together with a name or an address, but no order is saved yet. */
    public function scopeGaveDetails(Builder $query): Builder
    {
        return $query->waitingForCall()->whereNotNull('details_at');
    }

    /** Phone numbers that nobody of the team has looked at yet; an AI reply does not count. */
    public function scopePhoneUnseen(Builder $query): Builder
    {
        return $query->waitingForCall()->whereNull('phone_seen_at');
    }

    /** Remember a phone number the customer wrote, unless it belongs to an order from the last days. */
    public function rememberPhone(?string $text, Carbon $at): void
    {
        $phone = PhoneNumber::find($text);
        if ($phone === null) {
            return;
        }

        if ($this->phone !== $phone || $this->phone_at === null) {
            $this->phone_seen_at = null;
        }
        $this->phone = $phone;
        if (! $this->orders()->where('orders.created_at', '>=', $at->copy()->subDays(3))->exists()) {
            $this->phone_at = $at;
        }
    }

    /** Call after rememberPhone() with a stored message: did the customer also give a name or an address? */
    public function rememberDetails(?string $text, Carbon $at): void
    {
        if ($this->phone_at === null) {
            return;
        }
        if ($this->isDirty('phone_at') && $this->getOriginal('phone_at') === null) {
            // The number is new: the address may have come shortly before it.
            $this->details_at = $this->messages()->where('direction', 'in')->whereNotNull('text')
                ->where('sent_at', '>=', $at->copy()->subDays(3))->orderBy('id')->get(['text', 'sent_at'])
                ->first(fn (Message $m) => OrderDetails::in($m->text))?->sent_at;
        } elseif ($this->details_at === null && OrderDetails::in($text)) {
            $this->details_at = $at;
        }
    }

    /** Pause the AI because a human took over. Hours <= 0 means until resumed manually. */
    /** The AI is on for this chat, but rests because a person took over. */
    public function aiPaused(): bool
    {
        return $this->ai_enabled && $this->page->aiAllowed() && $this->ai_paused_until !== null && $this->ai_paused_until->isFuture();
    }

    public function pauseAi(int $hours): void
    {
        if ($hours > 0) {
            $this->ai_paused_until = now()->addHours($hours);
        } else {
            $this->ai_enabled = false;
        }
        $this->save();
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'page_id' => $this->page_id,
            'page_name' => $this->page?->name,
            'channel' => $this->channel,
            'channel_label' => self::CHANNELS[$this->channel] ?? $this->channel,
            'ig_username' => $this->channel === 'instagram' ? $this->page?->ig_username : null,
            'customer_name' => $this->customer_name ?: ($this->channel === 'instagram' ? 'Instagram user' : 'Facebook user'),
            'customer_pic' => $this->customer_pic,
            'phone' => $this->phone,
            'phone_waiting' => $this->phone_at !== null && $this->status !== 'done',
            'gave_details' => $this->phone_at !== null && $this->details_at !== null && $this->status !== 'done',
            'phone_new' => $this->phone_at !== null && $this->phone_seen_at === null,
            'last_message_text' => $this->last_message_text,
            'last_message_from' => $this->last_message_from,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'last_customer_message_at' => $this->last_customer_message_at?->toIso8601String(),
            'unread_count' => $this->unread_count,
            'ai_enabled' => $this->ai_enabled,
            'ai_active' => $this->aiActive(),
            'ai_paused_until' => $this->ai_paused_until?->toIso8601String(),
            'needs_human' => $this->needs_human,
            'status' => $this->status,
            'ad_id' => $this->ad_id,
            'ad_title' => $this->ad_title,
            'ad_context' => $this->ad_context,
            'within_window' => $this->withinReplyWindow(),
            'labels' => $this->labels ?? [],
            'notes' => $this->notes,
            'page_picture' => $this->page?->picture_url,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
