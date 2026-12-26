<?php

namespace App\Services;

use App\Jobs\GenerateAiReply;
use App\Jobs\SendAskedPhoto;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Page;
use App\Models\Setting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Turns Messenger and Instagram webhook events into conversations and messages.
 *
 * Both arrive at the same callback URL with the same event shape; they differ in
 * the "object" ("page" or "instagram") and in which id the entry carries (the
 * Facebook Page id, or the id of the Instagram account linked to the Page).
 */
class MessengerWebhook
{
    /** Conversations that received a new customer message in this request. */
    private array $needsReply = [];

    /** Automatic greetings arrive 3 to 7 seconds after the customer's message. */
    private const INSTANT_SECONDS = 15;

    public function __construct(private MetaGraph $graph, private CommentWebhook $comments) {}

    /**
     * Process a webhook. Returns a summary for the Diagnostics screen: per entry,
     * the account id, the connected page it matched (if any) and the event types.
     *
     * @return list<array{id: string, page: ?string, events: list<string>}>
     */
    public function handle(array $payload): array
    {
        $channel = match ($payload['object'] ?? null) {
            'page' => 'messenger',
            'instagram' => 'instagram',
            default => null,
        };
        if (! $channel) {
            return [];
        }

        $summary = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            $id = (string) ($entry['id'] ?? '');
            $page = $id === '' ? null : Page::where($channel === 'instagram' ? 'ig_account_id' : 'page_id', $id)->first();
            $events = array_map([self::class, 'kind'], $entry['messaging'] ?? []);
            if (! isset($entry['messaging']) && isset($entry['changes'])) {
                $events = array_map(fn ($c) => CommentWebhook::isComment($c)
                    ? 'comment:'.($c['value']['verb'] ?? 'add')
                    : 'change:'.($c['field'] ?? '?'), $entry['changes']);
            }
            $summary[] = ['id' => $id, 'page' => $page?->name, 'events' => $events];

            if (! $page) {
                continue;
            }
            foreach ($entry['messaging'] ?? [] as $event) {
                $this->event($page, $channel, $event);
            }
            foreach (MetaGraph::commentsEnabled() ? ($entry['changes'] ?? []) : [] as $change) {
                if (CommentWebhook::isComment($change)) {
                    $this->comments->handle($page, $payload['object'], $change, isset($entry['time']) ? (int) $entry['time'] : null);
                }
            }
        }

        foreach ($this->needsReply as $conversation) {
            if (! $conversation->withinReplyWindow()) {
                continue;
            }
            if ($conversation->aiActive()) {
                GenerateAiReply::dispatchAfterResponse($conversation->id);
            } elseif ($conversation->aiPaused()) {
                if ($kind = PhotoRequest::in($conversation->last_message_text)) {
                    SendAskedPhoto::dispatchAfterResponse($conversation->id, $kind);
                }
            } elseif ($conversation->ai_enabled && $conversation->page->ai_enabled && ! Setting::aiScheduleAllowsNow()) {
                // The AI is otherwise on, just outside its scheduled hours: flag it for a human.
                $conversation->update(['needs_human' => true]);
            }
        }

        return $summary;
    }

    /** Short name of a messaging event, for the webhook log. */
    private static function kind(array $event): string
    {
        $message = $event['message'] ?? null;

        return match (true) {
            $message !== null && ($message['is_deleted'] ?? false) => 'deleted',
            $message !== null && ($message['is_echo'] ?? false) => 'echo',
            $message !== null => 'message',
            isset($event['postback']) => 'postback',
            isset($event['referral']) => 'referral',
            isset($event['read']) => 'read',
            isset($event['delivery']) => 'delivery',
            isset($event['reaction']) => 'reaction',
            default => 'other',
        };
    }

    private function event(Page $page, string $channel, array $event): void
    {
        if (isset($event['read'])) {
            $this->read($page, $channel, $event);

            return;
        }
        $message = $event['message'] ?? null;
        if ($message['is_deleted'] ?? false) {
            $this->unsent($page, (string) ($message['mid'] ?? ''));

            return;
        }
        $isEcho = (bool) ($message['is_echo'] ?? false);

        // For echoes the business is the sender and the customer is the recipient.
        $ownId = $channel === 'instagram' ? $page->ig_account_id : $page->page_id;
        $customerId = (string) ($isEcho ? ($event['recipient']['id'] ?? '') : ($event['sender']['id'] ?? ''));
        if ($customerId === '' || $customerId === $ownId) {
            return;
        }

        // Only events we act on create a conversation (not reads, reactions, etc.).
        if (! $message && ! isset($event['postback']) && ! isset($event['referral'])) {
            return;
        }

        // Meta sends milliseconds; divide as float so it also works on 32-bit PHP.
        $at = isset($event['timestamp'])
            ? Carbon::createFromTimestamp(((float) $event['timestamp']) / 1000, config('app.timezone'))
            : now();

        $conversation = $this->conversation($page, $channel, $customerId);

        $referral = $event['referral'] ?? $message['referral'] ?? $event['postback']['referral'] ?? null;
        if ($referral) {
            $this->applyReferral($conversation, $referral);
        }

        if ($message && $isEcho) {
            $this->echo($conversation, $message, $at);
        } elseif ($message) {
            $this->incoming($conversation, $message['mid'] ?? null, $this->textOf($message), $message['attachments'] ?? [], $at);
        } elseif (isset($event['postback'])) {
            $title = $event['postback']['title'] ?? $event['postback']['payload'] ?? 'Button';
            $this->incoming($conversation, $event['postback']['mid'] ?? null, $title, [], $at);
        }

        $conversation->save();
    }

    /** The customer read our messages: remember when they first read the newest one. */
    private function read(Page $page, string $channel, array $event): void
    {
        $conversation = Conversation::where('page_id', $page->id)->where('channel', $channel)
            ->where('psid', (string) ($event['sender']['id'] ?? ''))->whereNull('read_at')->first();
        $newest = $conversation?->messages()->latest('id')->first();
        if (! $newest || $newest->direction !== 'out') {
            return;
        }

        // Messenger: everything up to the watermark was read. Instagram: names the message.
        $read = isset($event['read']['watermark'])
            ? (int) ((float) $event['read']['watermark'] / 1000) >= $newest->sent_at->getTimestamp()
            : $newest->mid !== null && $newest->mid === ($event['read']['mid'] ?? null);
        if ($read) {
            $conversation->update(['read_at' => now()]);
        }
    }

    /** The sender took a message back: remove its content here as well. */
    private function unsent(Page $page, string $mid): void
    {
        $message = $mid === '' ? null : Message::where('mid', $mid)
            ->whereIn('conversation_id', Conversation::where('page_id', $page->id)->select('id'))->first();
        if (! $message) {
            return;
        }

        $phone = PhoneNumber::find($message->text);
        $message->update(['text' => Message::UNSENT, 'attachments' => null]);
        if ($message->direction === 'in' && $phone !== null && $message->conversation->phone === $phone) {
            $message->conversation->update(['phone' => null, 'phone_at' => null]);
        }
        // The chat list and the search use a copy of the newest message.
        if ($message->conversation->messages()->max('id') === $message->id) {
            $message->conversation->update(['last_message_text' => Message::UNSENT]);
        }
    }

    /** Message text, noting Instagram story replies so the team knows the context. */
    private function textOf(array $message): ?string
    {
        $text = $message['text'] ?? null;
        if (isset($message['reply_to']['story'])) {
            $text = '↩️ Replied to your story'.($text ? ': '.$text : '');
        }

        return $text;
    }

    private function conversation(Page $page, string $channel, string $customerId): Conversation
    {
        // A new customer often sends two messages at once, and Meta delivers them in
        // parallel requests. firstOrCreate inserts, and if the other request won the
        // race (unique index), loads its row instead of failing and dropping the message.
        $conversation = Conversation::firstOrCreate(['page_id' => $page->id, 'channel' => $channel, 'psid' => $customerId]);

        // Meta often blocks the name/pic lookup for a new PSID; keep retrying on
        // later messages instead of giving up forever after the first attempt.
        if ($conversation->wasRecentlyCreated || ! $conversation->customer_name) {
            if ($this->applyProfile($conversation, $page, $customerId, $channel)) {
                $conversation->save();
            }
        }
        $conversation->setRelation('page', $page);

        return $conversation;
    }

    /** Fetch the customer's profile and apply any new name/pic. Returns true if something changed. */
    private function applyProfile(Conversation $conversation, Page $page, string $customerId, string $channel): bool
    {
        $profile = $this->graph->customerProfile($page, $customerId, $channel);
        $changed = false;

        if ($profile['name'] && $conversation->customer_name !== $profile['name']) {
            $conversation->customer_name = $profile['name'];
            $changed = true;
        }
        if ($profile['pic'] && $conversation->customer_pic !== $profile['pic']) {
            $conversation->customer_pic = $profile['pic'];
            $changed = true;
        }

        return $changed;
    }

    private function incoming(Conversation $conversation, ?string $mid, ?string $text, array $attachments, Carbon $at): void
    {
        if ($mid && Message::where('mid', $mid)->exists()) {
            return; // Meta retries webhooks; ignore duplicates.
        }

        $attachments = array_map(fn (array $a) => [
            'type' => $a['type'] ?? 'file',
            'url' => $a['payload']['url'] ?? null,
        ], $attachments);

        try {
            $conversation->messages()->create([
                'mid' => $mid,
                'direction' => 'in',
                'sender_type' => 'customer',
                'text' => $text,
                'attachments' => $attachments ?: null,
                'sent_at' => $at,
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // A parallel retry of the same webhook stored it first.
        }

        $conversation->fill([
            'last_message_text' => $text ?: '['.($attachments[0]['type'] ?? 'attachment').']',
            'last_message_from' => 'customer',
            'last_message_at' => $at,
            'last_customer_message_at' => $at,
            'status' => 'open',
        ]);
        $conversation->unread_count++;
        $conversation->rememberPhone($text, $at);
        $conversation->rememberDetails($text, $at);

        $this->needsReply[$conversation->id] = $conversation;
    }

    /** A message sent by the business: either by this app (already stored) or by a person in Business Suite / the Instagram app. */
    private function echo(Conversation $conversation, array $message, Carbon $at): void
    {
        $mid = $message['mid'] ?? null;
        if ($mid && Message::where('mid', $mid)->exists()) {
            return;
        }
        if ((string) ($message['app_id'] ?? '') === (string) config('services.meta.app_id')) {
            return; // Sent by us; the sender stores it with its mid.
        }
        if ($this->claimOwnMessage($conversation, $message, $mid)) {
            return; // Sent by us (Instagram echoes carry no app id).
        }

        $automatic = $this->isAutomaticGreeting($conversation, $message, $at);

        try {
            $conversation->messages()->create([
                'mid' => $mid,
                'direction' => 'out',
                'sender_type' => $automatic ? 'automatic' : 'business_suite',
                'text' => $message['text'] ?? null,
                'sent_at' => $at,
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // A parallel retry of the same webhook stored it first.
        }

        if ($automatic) {
            return; // Nobody took over: the AI still answers, and the list keeps showing the customer's message.
        }

        $conversation->fill([
            'last_message_text' => $message['text'] ?? '[attachment]',
            'last_message_from' => 'page',
            'last_message_at' => $at,
        ]);
        if ($conversation->phone_at) {
            $conversation->phone_seen_at ??= $at; // Whoever wrote has seen the phone number.
        }

        // A person replied from Meta Business Suite or the Instagram app: let them handle it.
        $conversation->pauseAi((int) Setting::get('ai_pause_hours'));
    }

    /**
     * Whether an echo is an automatic greeting set up in Meta (instant reply, away message)
     * rather than a person. Meta does not mark these, so both signs are required: it follows the
     * customer's message within seconds, and the same text was already sent just as quickly in
     * another chat of the page. A saved text that the team pastes later still counts as a person.
     */
    private function isAutomaticGreeting(Conversation $conversation, array $message, Carbon $at): bool
    {
        $text = (string) ($message['text'] ?? '');
        $asked = $conversation->last_customer_message_at;
        if (trim($text) === '' || $asked === null || ! self::isInstant($asked, $at)) {
            return false;
        }

        return Message::whereIn('sender_type', ['business_suite', 'automatic'])
            ->where('text', $text)
            ->where('created_at', '>=', now()->subDays(7))
            ->where('conversation_id', '!=', $conversation->id)
            ->whereIn('conversation_id', Conversation::where('page_id', $conversation->page_id)->select('id'))
            ->latest('id')
            ->limit(5)
            ->get()
            ->contains(function (Message $m) {
                $asked = Message::where('conversation_id', $m->conversation_id)
                    ->where('direction', 'in')
                    ->where('sent_at', '<=', $m->sent_at->copy()->addSecond())
                    ->max('sent_at');

                return $asked !== null && self::isInstant(Carbon::parse($asked, config('app.timezone')), $m->sent_at);
            });
    }

    /** Sent within seconds of the customer's message (one second of slack for rounding). */
    private static function isInstant(Carbon $asked, Carbon $answered): bool
    {
        $seconds = $answered->getTimestamp() - $asked->getTimestamp();

        return $seconds >= -1 && $seconds <= self::INSTANT_SECONDS;
    }

    /**
     * Match an echo to a message this app sent in the last few minutes (it may still
     * be in flight, or be one part of a long reply that was split). Returns true when
     * the echo is ours.
     */
    private function claimOwnMessage(Conversation $conversation, array $message, ?string $mid): bool
    {
        $text = trim((string) ($message['text'] ?? ''));
        $recent = $conversation->messages()
            ->where('direction', 'out')
            ->whereNotIn('sender_type', ['business_suite', 'automatic'])
            ->whereIn('status', ['sending', 'sent'])
            ->where('sent_at', '>=', now()->subMinutes(5)) // A retried message keeps its old created_at.
            ->oldest('id')
            ->get();

        $own = $recent->first(fn (Message $m) => $text === ''
            ? $m->text === null && ! empty($m->attachments) && $m->mid === null
            : $m->text !== null && str_contains($m->text, $text));

        if (! $own) {
            return false;
        }
        if ($mid && $own->mid === null) {
            $own->update(['mid' => $mid]);
        }

        return true;
    }

    private function applyReferral(Conversation $conversation, array $referral): void
    {
        if (empty($referral['ad_id'])) {
            return;
        }
        $context = $referral['ads_context_data'] ?? [];
        $conversation->ad_id = (string) $referral['ad_id'];
        $conversation->ad_title = isset($context['ad_title']) ? Str::limit($context['ad_title'], 500) : $conversation->ad_title;
        $conversation->ad_context = $context ?: $conversation->ad_context;
    }
}
