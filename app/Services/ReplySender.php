<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\AiResult;
use RuntimeException;

/** Sends a reply through Messenger and records it in the inbox. */
class ReplySender
{
    private const WINDOW_CLOSED = 'The 24-hour reply window has closed. Messenger and Instagram only allow replies within 24 hours of the customer\'s last message.';

    public function __construct(private MetaGraph $graph) {}

    public function send(Conversation $conversation, string $text, string $senderType, ?int $userId = null, ?AiResult $ai = null): Message
    {
        $attrs = [
            'direction' => 'out',
            'sender_type' => $senderType,
            'text' => $text,
            'user_id' => $userId,
            'ai_provider' => $ai?->provider,
            'ai_model' => $ai?->model,
            'input_tokens' => $ai?->inputTokens,
            'output_tokens' => $ai?->outputTokens,
            'sent_at' => now(),
        ];

        return $this->deliver($conversation, $attrs, $text, function () use ($conversation, $text) {
            return $this->graph->sendText($conversation->page, $conversation->psid, $text, $conversation->channel)[0] ?? null;
        });
    }

    /** Send a photo, video or file that is already stored at a public URL. */
    public function sendMedia(Conversation $conversation, string $type, string $url, string $senderType, ?int $userId = null): Message
    {
        $attrs = [
            'direction' => 'out',
            'sender_type' => $senderType,
            'attachments' => [['type' => $type, 'url' => $url]],
            'user_id' => $userId,
            'sent_at' => now(),
        ];

        return $this->deliver($conversation, $attrs, '['.$type.']', function () use ($conversation, $type, $url) {
            return $this->graph->sendAttachment($conversation->page, $conversation->psid, $type, $url, $conversation->channel);
        });
    }

    /** @param callable(): ?string $send returns the Messenger/Instagram message id */
    private function deliver(Conversation $conversation, array $attrs, string $preview, callable $send): Message
    {
        if (! $conversation->withinReplyWindow()) {
            return $conversation->messages()->create($attrs + ['status' => 'failed', 'error' => self::WINDOW_CLOSED]);
        }

        // Saved before sending: Meta's "echo" of this message can arrive before the send
        // call returns, and the webhook must recognise it as ours (Instagram echoes carry no app id).
        $message = $conversation->messages()->create($attrs + ['status' => 'sending']);

        try {
            $mid = $send();
        } catch (RuntimeException $e) {
            $message->update(['status' => 'failed', 'error' => $e->getMessage()]);

            return $message;
        }

        // The echo may already have claimed this record and set the mid; never store a mid twice.
        $taken = $mid && Message::where('mid', $mid)->whereKeyNot($message->id)->exists();
        $message->refresh()->update(['mid' => $taken ? $message->mid : ($mid ?? $message->mid), 'status' => 'sent']);

        $conversation->update([
            'last_message_text' => $preview,
            'last_message_from' => $attrs['sender_type'],
            'last_message_at' => now(),
            'unread_count' => 0,
        ]);

        return $message;
    }
}
