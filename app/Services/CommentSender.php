<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\AiResult;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

/** Answers comments, publicly under the post or with a private message. */
class CommentSender
{
    public function __construct(private MetaGraph $graph) {}

    /** Reply under the comment's thread, as the Page. The returned comment has status "sent" or "failed". */
    public function reply(Comment $comment, string $text, string $senderType, ?int $userId = null, ?AiResult $ai = null): Comment
    {
        $thread = $comment->thread();
        // Instagram keeps all replies on one level, so name the person when answering a reply.
        if ($comment->isInstagram() && $comment->isNot($thread) && $comment->author_name && ! str_contains($text, '@'.$comment->author_name)) {
            $text = '@'.$comment->author_name.' '.$text;
        }

        // Saved before sending, so the webhook of our own reply is recognised as ours.
        $reply = Comment::create([
            'page_id' => $comment->page_id,
            'comment_post_id' => $comment->comment_post_id,
            'root_id' => $thread->id,
            'channel' => $comment->channel,
            'direction' => 'out',
            'sender_type' => $senderType,
            'user_id' => $userId,
            'text' => $text,
            'status' => 'sending',
            'commented_at' => now(),
            'ai_model' => $ai?->model,
            'input_tokens' => $ai?->inputTokens,
            'output_tokens' => $ai?->outputTokens,
        ]);

        try {
            $id = $this->graph->replyToComment($comment->page, $thread->comment_id, $text, $comment->channel);
        } catch (RuntimeException $e) {
            $reply->update(['status' => 'failed', 'error' => $e->getMessage()]);

            return $reply;
        }

        $reply->refresh();
        try {
            $reply->update(['status' => 'sent', 'comment_id' => $reply->comment_id ?? $id]);
        } catch (UniqueConstraintViolationException) {
            // The webhook stored this reply as a separate comment first: keep ours.
            Comment::where('comment_id', $id)->whereKeyNot($reply->id)->delete();
            $reply->update(['status' => 'sent', 'comment_id' => $id]);
        }
        $thread->update(['last_activity_at' => now()] + ($senderType === 'agent'
            ? ['thread_status' => 'done', 'needs_human' => false, 'ai_stopped' => true]
            : []));

        return $reply;
    }

    /**
     * Send the one private message Meta allows per comment and open the chat in the inbox.
     *
     * @throws RuntimeException when it is not allowed or Meta refuses it
     */
    public function privateReply(Comment $comment, string $text, string $senderType, ?int $userId = null): void
    {
        if (! $comment->canReplyPrivately()) {
            throw new RuntimeException('Meta allows one private message per comment, within '.Comment::PRIVATE_REPLY_DAYS.' days.');
        }
        // Claim it first, so two people (or the AI) never send it twice.
        $claimed = Comment::whereKey($comment->id)->whereNull('private_replied_at')->update(['private_replied_at' => now()]);
        if (! $claimed) {
            throw new RuntimeException('A private message was already sent for this comment.');
        }

        // Only one message is allowed, so a long text is cut instead of split.
        $text = MetaGraph::chunk($text, MetaGraph::MAX_TEXT, $comment->isInstagram() ? MetaGraph::MAX_TEXT_INSTAGRAM_BYTES : null)[0];
        try {
            $sent = $this->graph->privateReply($comment->page, $comment->comment_id, $text, $comment->channel);
        } catch (RuntimeException $e) {
            $comment->refresh()->update(['private_replied_at' => null, 'private_error' => $e->getMessage()]);

            throw $e;
        }

        $conversation = $sent['recipient_id'] ? $this->openChat($comment, $sent['recipient_id'], $sent['message_id'], $text, $senderType, $userId) : null;
        $comment->refresh()->update(['private_text' => $text, 'private_error' => null, 'conversation_id' => $conversation?->id]);
    }

    /** Record the comment and our message in the inbox, so the chat has its context when the customer answers. */
    private function openChat(Comment $comment, string $customerId, ?string $mid, string $text, string $senderType, ?int $userId): Conversation
    {
        $conversation = Conversation::firstOrCreate([
            'page_id' => $comment->page_id,
            'channel' => $comment->isInstagram() ? 'instagram' : 'messenger',
            'psid' => $customerId,
        ]);
        $name = $comment->author_name ? ($comment->isInstagram() ? '@' : '').$comment->author_name : null;

        // Instagram's copy of the message can arrive before this and look like a person's reply.
        $copy = $mid ? Message::where('mid', $mid)->first() : null;
        if ($copy) {
            $copy->delete();
            if ($copy->sender_type === 'business_suite') {
                $conversation->ai_enabled = true;
                $conversation->ai_paused_until = null;
            }
        }

        // The 24-hour window opens only when the customer answers, so last_customer_message_at stays as it is.
        $conversation->messages()->create([
            'direction' => 'in',
            'sender_type' => 'customer',
            'text' => '💬 Commented on your post: '.($comment->text ?: '[photo or sticker]'),
            'sent_at' => $comment->commented_at,
        ]);
        $conversation->messages()->create([
            'mid' => $mid,
            'direction' => 'out',
            'sender_type' => $senderType,
            'user_id' => $userId,
            'text' => $text,
            'sent_at' => now(),
        ]);
        $conversation->fill([
            'customer_name' => $conversation->customer_name ?: $name,
            'last_message_text' => $text,
            'last_message_from' => $senderType,
            'last_message_at' => now(),
        ])->save();

        return $conversation;
    }
}
