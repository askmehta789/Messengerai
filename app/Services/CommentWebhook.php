<?php

namespace App\Services;

use App\Jobs\GenerateCommentReply;
use App\Models\Comment;
use App\Models\CommentPost;
use App\Models\Page;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/** Stores comment events: Facebook "feed" changes and Instagram "comments" changes. */
class CommentWebhook
{
    public function __construct(private MetaGraph $graph) {}

    /** Whether a webhook change is about a comment (the "feed" field also reports posts, likes, ...). */
    public static function isComment(array $change): bool
    {
        return match ($change['field'] ?? null) {
            'comments' => true,
            'feed' => ($change['value']['item'] ?? null) === 'comment',
            default => false,
        };
    }

    public function handle(Page $page, string $object, array $change, ?int $entryTime = null): void
    {
        $value = $change['value'] ?? [];
        $event = $object === 'instagram' ? $this->fromInstagram($value, $entryTime) : $this->fromFacebook($value);
        if ($event['comment_id'] === '') {
            return;
        }

        $existing = Comment::where('page_id', $page->id)->where('comment_id', $event['comment_id'])->first();
        match ($event['verb']) {
            'remove' => $existing?->update(['deleted' => true]),
            'hide' => $existing?->update(['hidden' => true]),
            'unhide' => $existing?->update(['hidden' => false]),
            'edited' => $existing?->update(['text' => $event['text']]),
            'add' => $existing ?: $this->add($page, $event),
            default => null,
        };
    }

    private function fromFacebook(array $v): array
    {
        $postId = (string) ($v['post_id'] ?? '');
        $parent = (string) ($v['parent_id'] ?? '');

        return [
            'channel' => 'facebook',
            'verb' => (string) ($v['verb'] ?? 'add'),
            'comment_id' => (string) ($v['comment_id'] ?? ''),
            'post_id' => $postId,
            // The parent of a first-level comment is the post itself.
            'parent_id' => $parent === $postId ? '' : $parent,
            'author_id' => isset($v['from']['id']) ? (string) $v['from']['id'] : null,
            'author_name' => $v['from']['name'] ?? null,
            'text' => $v['message'] ?? null,
            'attachment_url' => $v['photo'] ?? $v['video'] ?? null,
            'permalink' => $v['post']['permalink_url'] ?? null,
            'post_title' => null,
            'at' => $this->time($v['created_time'] ?? null),
        ];
    }

    private function fromInstagram(array $v, ?int $entryTime): array
    {
        return [
            'channel' => 'instagram',
            'verb' => 'add',
            'comment_id' => (string) ($v['id'] ?? $v['comment_id'] ?? ''),
            'post_id' => (string) ($v['media']['id'] ?? ''),
            'parent_id' => (string) ($v['parent_id'] ?? ''),
            'author_id' => isset($v['from']['id']) ? (string) $v['from']['id'] : null,
            'author_name' => $v['from']['username'] ?? null,
            'text' => $v['text'] ?? null,
            'attachment_url' => null,
            'permalink' => null,
            'post_title' => $v['media']['ad_title'] ?? null,
            'at' => $this->time($entryTime),
        ];
    }

    private function time(int|string|null $seconds): Carbon
    {
        if (! is_numeric($seconds)) {
            return now();
        }

        // Some Meta events use milliseconds. A float also works on 32-bit PHP.
        $seconds = (float) $seconds;

        return Carbon::createFromTimestamp($seconds > 1e11 ? $seconds / 1000 : $seconds, config('app.timezone'));
    }

    private function add(Page $page, array $e): void
    {
        $parent = $e['parent_id'] === '' ? null
            : Comment::where('page_id', $page->id)->where('comment_id', $e['parent_id'])->first();
        $root = $parent?->thread();
        $own = $e['channel'] === 'instagram'
            ? ($e['author_id'] !== null && $e['author_id'] === $page->ig_account_id)
                || ($page->ig_username && strcasecmp((string) $e['author_name'], $page->ig_username) === 0)
            : $e['author_id'] === $page->page_id;

        if ($own && $this->claimOwnReply($page, $root, $e)) {
            return;
        }
        if ($own && ! $root) {
            return; // Our own comment under a post, not an answer to a customer.
        }

        try {
            $comment = Comment::create([
                'page_id' => $page->id,
                'comment_post_id' => $this->post($page, $e)?->id,
                'root_id' => $root?->id,
                'channel' => $e['channel'],
                'comment_id' => $e['comment_id'],
                'direction' => $own ? 'out' : 'in',
                'sender_type' => $own ? 'business_suite' : 'customer',
                'author_id' => $e['author_id'],
                'author_name' => $e['author_name'],
                'text' => $e['text'],
                'attachment_url' => $e['attachment_url'],
                'commented_at' => $e['at'],
                'last_activity_at' => $e['at'],
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // A parallel retry of the same webhook stored it first.
        }

        if ($own) {
            // Someone answered on Facebook or Instagram directly: leave the thread to people.
            $root->update(['thread_status' => 'done', 'needs_human' => false, 'ai_stopped' => true, 'last_activity_at' => $e['at']]);

            return;
        }

        $root?->update(['thread_status' => 'open', 'last_activity_at' => $e['at']]);
        $comment->setRelation('page', $page);
        if ($comment->aiMayReply()) {
            GenerateCommentReply::dispatchAfterResponse($comment->id);
        }
    }

    /** Match the webhook of a reply this app just sent, which can arrive before the API call returns. */
    private function claimOwnReply(Page $page, ?Comment $root, array $e): bool
    {
        $reply = Comment::where('page_id', $page->id)
            ->when($root, fn ($q) => $q->where('root_id', $root->id))
            ->where('direction', 'out')
            ->where('sender_type', '!=', 'business_suite')
            ->whereNull('comment_id')
            ->where('status', 'sending')
            ->where('created_at', '>=', now()->subMinutes(5))
            ->get()
            ->first(fn (Comment $c) => trim((string) $c->text) === trim((string) $e['text']));
        $reply?->update(['comment_id' => $e['comment_id'], 'status' => 'sent']);

        return $reply !== null;
    }

    private function post(Page $page, array $e): ?CommentPost
    {
        if ($e['post_id'] === '') {
            return null;
        }
        $post = CommentPost::firstOrCreate(['post_id' => $e['post_id']], ['page_id' => $page->id]);
        if ($post->wasRecentlyCreated || ($post->message === null && $post->permalink === null)) {
            $info = $this->graph->post($page, $e['post_id'], $e['channel']);
            $post->update([
                'message' => $info['message'] ?? $e['post_title'],
                'permalink' => $info['permalink'] ?? $e['permalink'],
                'picture_url' => $info['picture_url'],
            ]);
        }

        return $post;
    }
}
