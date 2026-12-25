<?php

namespace App\Jobs;

use App\Models\Comment;
use App\Models\Setting;
use App\Services\Ai\CommentResponder;
use App\Services\CommentSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Lets the AI answer a comment. Runs after the webhook response, like GenerateAiReply. */
class GenerateCommentReply implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $commentId) {}

    public function handle(CommentResponder $responder, CommentSender $sender): void
    {
        ignore_user_abort(true);
        set_time_limit(120);

        $comment = Comment::with(['page.group', 'post', 'root'])->find($this->commentId);
        if (! $comment || ! $comment->aiMayReply()) {
            return;
        }
        $thread = $comment->thread();

        // Only emojis or stickers: nothing to answer, so no AI cost either.
        if (! preg_match('/[\p{L}\p{N}]/u', (string) $comment->text)) {
            $this->finish($thread, $comment);

            return;
        }

        // Added once and never released: each comment is answered by the AI at most once.
        if (! Cache::add("ai-comment:{$comment->id}", 1, now()->addDay())) {
            return;
        }

        try {
            $answer = $responder->reply($comment);
            // A person may have answered, or the comment may be gone, while the AI was thinking.
            $comment = $comment->fresh(['page.group', 'post', 'root']);
            if (! $comment || ! $comment->aiMayReply()) {
                return;
            }
            $thread = $comment->thread();
            if ($answer['skip']) {
                $this->finish($thread, $comment);

                return;
            }
            if ($answer['result']->refused || $answer['public'] === '') {
                $thread->update(['needs_human' => true]);

                return;
            }

            // Private first, so the public reply mentions the inbox only when the message really arrived.
            $public = $answer['public'];
            if ($answer['private'] !== '' && ! $answer['handoff'] && Setting::get('comments_private_reply') === '1' && $comment->canReplyPrivately()) {
                try {
                    $sender->privateReply($comment, $answer['private'], 'ai');
                    $public .= ' '.Setting::get('comments_private_notice');
                } catch (RuntimeException $e) {
                    Log::warning('Private reply to a comment failed', ['comment' => $comment->id, 'error' => $e->getMessage()]);
                }
            }

            $reply = $sender->reply($comment, Str::limit($public, $comment->maxText() - 40), 'ai', null, $answer['result']);
            if ($answer['handoff'] || $reply->status === 'failed') {
                $thread->update(['needs_human' => true]);
            } else {
                $this->finish($thread, $comment);
            }
        } catch (Throwable $e) {
            Log::error('AI comment reply failed', ['comment' => $comment->id, 'error' => $e->getMessage()]);
            $thread->update(['needs_human' => true]);
            $comment->update(['error' => 'AI reply failed: '.$e->getMessage()]);
        }
    }

    /** Close the thread, unless the customer wrote something newer meanwhile. */
    private function finish(Comment $thread, Comment $comment): void
    {
        $newer = Comment::where('root_id', $thread->id)->where('direction', 'in')->where('id', '>', $comment->id)->exists();
        if (! $newer) {
            $thread->update(['thread_status' => 'done']);
        }
    }
}
