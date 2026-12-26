<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Models\Setting;
use App\Services\Ai\AiResponder;
use App\Services\CheckoutService;
use App\Services\MetaGraph;
use App\Services\OrderService;
use App\Services\PhoneNumber;
use App\Services\PhotoRequest;
use App\Services\ProductPhotos;
use App\Services\ReplySender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Generates and sends an AI reply for a conversation.
 *
 * Dispatched "after response" from the webhook, so it runs in the same PHP
 * process once Meta has already received its 200 OK. This needs no queue
 * worker, which suits shared hosting.
 */
class GenerateAiReply implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $conversationId) {}

    public function handle(AiResponder $responder, ReplySender $sender, MetaGraph $graph): void
    {
        ignore_user_abort(true);
        set_time_limit(120);

        $conversation = Conversation::with('page')->find($this->conversationId);
        if (! $conversation) {
            return;
        }
        $newest = fn () => $conversation->messages()->where('sender_type', '!=', 'automatic')->max('id');
        $lastId = $newest();

        $graph->typing($conversation->page, $conversation->psid);

        // Customers often send several short messages in a row ("hi", "price?").
        // Wait a moment and let only the job for the newest message answer.
        $delay = max(0, min(15, (int) Setting::get('ai_reply_delay')));
        if ($delay > 0) {
            sleep($delay);
        }
        if ($newest() !== $lastId) {
            return;
        }

        $lock = Cache::lock("ai-reply:{$conversation->id}", 90);
        if (! $lock->get()) {
            return;
        }

        try {
            $conversation->refresh();
            if (! $conversation->aiActive() || ! $conversation->withinReplyWindow()) {
                return;
            }

            // What the customer wrote since our last message, before our answer is added.
            $answered = (int) $conversation->messages()->where('direction', 'out')->where('sender_type', '!=', 'automatic')->max('id');
            $wrote = $conversation->messages()->where('direction', 'in')->where('id', '>', $answered)->pluck('text');
            $sentNumber = $wrote->contains(fn ($text) => PhoneNumber::isOnlyNumber($text));

            $result = $responder->reply($conversation);
            $handoff = $result->refused || $result->text === '' || str_contains($result->text, AiResponder::HANDOFF);
            $text = AiResponder::clean($result->text);
            if ($text === '') {
                $text = (string) Setting::get('ai_handoff_message');
            }

            $sender->send($conversation, $text, 'ai', null, $result);

            // The customer confirmed an order: save it as a pending order for the team to check.
            $order = ($payload = AiResponder::orderRequest($result->text))
                ? app(OrderService::class)->fromAi($conversation, $payload)
                : null;

            // Only a phone number: someone should call. The AI stays on to collect the rest.
            if ($sentNumber && ! $order) {
                $conversation->update(['needs_human' => true]);
            }

            // The customer is ready to buy: send them a link to fill in their own delivery details.
            if (Setting::get('checkout_form_enabled') === '1' && ($formPayload = AiResponder::checkoutFormRequest($result->text))) {
                $link = app(CheckoutService::class)->createFromAi($conversation, $formPayload);
                if ($link) {
                    $sender->send(
                        $conversation,
                        "Please fill in your delivery details here so we can confirm your order:\n".route('checkout.show', $link->token),
                        'ai'
                    );
                }
            }

            // Send product photos/videos the AI asked for, up to 3 per product.
            $photos = app(ProductPhotos::class);
            $wanted = AiResponder::mediaRequests($result->text);
            $kind = null;
            // The customer asked to see it, but the AI forgot the photo.
            if ($wanted === [] && ! $handoff && ! $order && ($kind = $wrote->map(fn ($text) => PhotoRequest::in($text))->filter()->last())) {
                $wanted = array_filter([$photos->only($conversation, $kind)]);
            }
            $photos->send($conversation, $wanted, $kind);

            if ($handoff) {
                $conversation->update(['needs_human' => true]);
                $conversation->pauseAi((int) Setting::get('ai_pause_hours'));
            }
        } catch (Throwable $e) {
            Log::error('AI reply failed', ['conversation' => $conversation->id, 'error' => $e->getMessage()]);
            $conversation->messages()->create([
                'direction' => 'out',
                'sender_type' => 'ai',
                'status' => 'failed',
                'error' => 'AI reply failed: '.$e->getMessage(),
                'sent_at' => now(),
            ]);
            $conversation->update(['needs_human' => true]);
        } finally {
            $graph->typing($conversation->page, $conversation->psid, false);
            $lock->release();
        }
    }
}
