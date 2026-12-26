<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tries AI replies again that Meta refused. Meta sometimes refuses a reply and accepts the same
 * one minutes later. A chat whose reply still fails is marked "Needs human", so it is not missed.
 */
class ReplyRetrier
{
    public const MAX_RETRIES = 3;

    /** Chats handled in one run; the rest wait for the next run. */
    private const CHATS_PER_RUN = 40;

    /** Minutes between two tries on a page that Meta restricts, so that retries do not add to the problem. */
    private const RESTRICTED_WAIT = 30;

    /** Meta error codes that can pass by themselves: temporary trouble, rate limits, refused permission. */
    private const PASSING_CODES = [1, 2, 4, 10, 32, 613, 1200];

    /** Code 10 with these subcodes means the 24-hour window has closed. */
    private const WINDOW_SUBCODES = [2018065, 2018278];

    /** @var array<int, true> pages that Meta restricted during this run */
    private array $resting = [];

    public function __construct(private ReplySender $sender) {}

    /** @return array{sent: int, flagged: int} number of chats */
    public function run(): array
    {
        $done = ['sent' => 0, 'flagged' => 0];
        $this->resting = [];

        $ids = Conversation::where('status', '!=', 'done')
            ->where('last_customer_message_at', '>', now()->subHours(24))
            ->whereHas('messages', fn ($q) => $this->refused($q))
            ->orderBy('last_customer_message_at')
            ->pluck('id');

        $tried = 0;
        foreach ($ids as $id) {
            if ($tried >= self::CHATS_PER_RUN) {
                break;
            }
            // The same lock as the AI reply: never send while the AI is answering a newer message.
            $lock = Cache::lock("ai-reply:{$id}", 90);
            if (! $lock->get()) {
                continue;
            }
            try {
                $result = $this->retry($id);
                $tried += $result === null ? 0 : 1;
                if (isset($done[$result])) {
                    $done[$result]++;
                }
            } catch (Throwable $e) {
                Log::error('Retry of a refused reply failed', ['conversation' => $id, 'error' => $e->getMessage()]);
            } finally {
                $lock->release();
            }
        }

        return $done;
    }

    /** @return string|null "sent", "flagged", "waiting" (tried, will try again) or null when there is nothing to do */
    private function retry(int $id): ?string
    {
        $conversation = Conversation::with('page')->find($id);
        if (! $conversation?->page) {
            return null;
        }

        $messages = $this->unanswered($conversation);
        if ($messages->isEmpty()) {
            return null;
        }

        // The AI was turned off or paused since, or trying again cannot help: a person has to answer.
        if (! $conversation->aiActive() || ! $messages->every(fn (Message $m) => self::canPass($m))) {
            return $this->giveUp($conversation, $messages);
        }

        $page = $conversation->page;
        if (isset($this->resting[$page->id])
            || ($page->followupsPausedUntil() && $messages->max('sent_at')->gt(now()->subMinutes(self::RESTRICTED_WAIT)))) {
            return null;
        }

        $messages->each->increment('retries');
        foreach ($messages as $message) {
            if ($this->sender->retry($conversation, $message)) {
                continue;
            }
            if ((int) ($message->error_details['subcode'] ?? 0) === MetaApiException::RESTRICTED) {
                $this->resting[$page->id] = true;
            }

            return $message->retries >= self::MAX_RETRIES || ! self::canPass($message)
                ? $this->giveUp($conversation, $messages)
                : 'waiting';
        }

        return 'sent';
    }

    /** The refused replies to the customer's last message, unless a person has answered it since. */
    private function unanswered(Conversation $conversation): Collection
    {
        $asked = (int) $conversation->messages()->where('direction', 'in')->max('id');
        $answered = $conversation->messages()->where('id', '>', $asked)
            ->whereIn('sender_type', ['agent', 'business_suite', 'followup'])
            ->whereIn('status', ['sent', 'sending'])
            ->exists();

        return $answered || $asked === 0
            ? new Collection
            : $this->refused($conversation->messages()->where('id', '>', $asked))->orderBy('id')->get();
    }

    /** AI replies that were written but not delivered, at least 2 minutes ago. */
    private function refused($query)
    {
        return $query->where('direction', 'out')
            ->where('sender_type', 'ai')
            ->where('status', 'failed')
            ->where('retries', '<', self::MAX_RETRIES)
            ->where('sent_at', '<=', now()->subMinutes(2))
            ->where(fn ($q) => $q->whereNotNull('text')->orWhereNotNull('attachments'));
    }

    private static function canPass(Message $message): bool
    {
        $details = $message->error_details;
        if ($details === null) {
            // Refused before the details were kept. After a timeout the customer may have got the message.
            return str_contains((string) $message->error, 'does not have permission for this action');
        }

        return in_array((int) ($details['code'] ?? 0), self::PASSING_CODES, true)
            && ! in_array((int) ($details['subcode'] ?? 0), self::WINDOW_SUBCODES, true);
    }

    private function giveUp(Conversation $conversation, Collection $messages): string
    {
        Message::whereIn('id', $messages->pluck('id'))->where('status', 'failed')->update(['retries' => self::MAX_RETRIES]);
        $conversation->update(['needs_human' => true]);

        return 'flagged';
    }
}
