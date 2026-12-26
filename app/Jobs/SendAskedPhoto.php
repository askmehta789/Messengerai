<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Services\Ai\AiResponder;
use App\Services\ProductPhotos;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The customer asked for a photo while the AI is paused because a person took over. The AI stays
 * silent, but the saved photo is sent. Without a fitting photo the chat is marked "Needs human".
 */
class SendAskedPhoto implements ShouldQueue
{
    use Queueable;

    /** A person who wrote this recently is still in the chat and answers personally. */
    private const PERSON_MINUTES = 10;

    public function __construct(public int $conversationId, public string $kind) {}

    public function handle(AiResponder $responder, ProductPhotos $photos): void
    {
        ignore_user_abort(true);
        set_time_limit(120);

        $lock = Cache::lock("ai-reply:{$this->conversationId}", 90);
        if (! $lock->get()) {
            return;
        }

        try {
            $conversation = Conversation::with('page')->find($this->conversationId);
            if (! $conversation || ! $conversation->aiPaused() || ! $conversation->withinReplyWindow()) {
                return;
            }
            $recent = $conversation->messages()->where('direction', 'out')->where('sent_at', '>', now()->subMinutes(self::PERSON_MINUTES))->get();
            if ($recent->contains(fn ($m) => $m->sender_type === 'ai' && $m->attachments)) {
                return; // "Photo" and "herum na" right after each other: once is enough.
            }

            $unread = $conversation->unread_count;
            $sent = 0;
            if (! $recent->contains(fn ($m) => in_array($m->sender_type, ['agent', 'business_suite'], true))) {
                $only = $photos->only($conversation, $this->kind);
                $sent = $photos->send($conversation, $only ? [$only] : $this->chosen($responder, $conversation), $this->kind);
            }

            // Still the team's chat: it stays unread for them.
            $conversation->update(['unread_count' => $unread] + ($sent ? [] : ['needs_human' => true]));
        } catch (Throwable $e) {
            Log::error('Sending an asked photo failed', ['conversation' => $this->conversationId, 'error' => $e->getMessage()]);
            Conversation::whereKey($this->conversationId)->update(['needs_human' => true]);
        } finally {
            $lock->release();
        }
    }

    /** Several products: the AI reads the chat and says which one is meant. Its text is not sent. */
    private function chosen(AiResponder $responder, Conversation $conversation): array
    {
        return AiResponder::mediaRequests($responder->reply($conversation)->text);
    }
}
