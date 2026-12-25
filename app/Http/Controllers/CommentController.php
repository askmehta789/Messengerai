<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Page;
use App\Services\Ai\CommentResponder;
use App\Services\CommentSender;
use App\Services\MetaGraph;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

/** Facebook and Instagram comments. Every action answers with the re-rendered thread card. */
class CommentController extends Controller
{
    public const TABS = ['open' => 'To answer', 'human' => 'Needs a person', 'done' => 'Done', 'all' => 'All'];

    public function index(Request $request)
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'open';
        $counts = [];
        foreach (['open', 'human'] as $key) {
            $counts[$key] = $this->tab($this->filtered($request), $key)->count();
        }

        return view('comments.index', [
            'tab' => $tab,
            'counts' => $counts,
            'threads' => $this->tab($this->filtered($request), $tab)
                ->with($this->relations())
                ->latest('last_activity_at')->latest('id')
                ->paginate(20, ['*'], 'pg')
                ->withQueryString(),
            'pages' => Page::visibleTo($request->user())->orderBy('name')->get(['id', 'name']),
            'lastId' => (int) Comment::max('id'),
            'enabled' => MetaGraph::commentsEnabled(),
        ]);
    }

    /** How many customer comments arrived since the page was loaded. */
    public function poll(Request $request): JsonResponse
    {
        return response()->json(['new' => Comment::visibleTo($request->user())
            ->where('direction', 'in')
            ->where('id', '>', $request->integer('after'))
            ->when($request->filled('page'), fn ($q) => $q->where('page_id', $request->integer('page')))
            ->when($request->filled('channel'), fn ($q) => $q->where('channel', (string) $request->query('channel')))
            ->count()]);
    }

    public function reply(Request $request, Comment $comment, CommentSender $sender): JsonResponse
    {
        abort_if($comment->direction !== 'in' || $comment->deleted, 422, 'This comment cannot be answered.');
        $data = $request->validate(['text' => ['required', 'string', 'max:'.$comment->maxText()]]);
        $reply = $sender->reply($comment, $data['text'], 'agent', $request->user()->id);

        return $this->card($comment, $reply->status === 'failed' ? $reply->error : null);
    }

    public function privateReply(Request $request, Comment $comment, CommentSender $sender): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:'.($comment->isInstagram() ? 1000 : MetaGraph::MAX_TEXT)]]);
        try {
            $sender->privateReply($comment, $data['text'], 'agent', $request->user()->id);
        } catch (RuntimeException $e) {
            return $this->card($comment, $e->getMessage());
        }
        $comment->thread()->update(['thread_status' => 'done', 'needs_human' => false, 'ai_stopped' => true]);

        return $this->card($comment);
    }

    /** AI draft for the reply box; nothing is sent. */
    public function suggest(Comment $comment, CommentResponder $responder): JsonResponse
    {
        try {
            $answer = $responder->reply($comment->load(['page', 'post', 'root']));
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        if ($answer['skip']) {
            return response()->json(['error' => 'The AI thinks this comment needs no answer.'], 422);
        }
        if ($answer['public'] === '') {
            return response()->json(['error' => 'The AI had no suggestion for this comment.'], 422);
        }

        return response()->json(['public' => $answer['public'], 'private' => $answer['private']]);
    }

    public function hide(Request $request, Comment $comment, MetaGraph $graph): JsonResponse
    {
        $data = $request->validate(['hidden' => ['required', 'boolean']]);
        abort_if($comment->direction !== 'in' || $comment->deleted, 422, 'This comment cannot be hidden.');
        try {
            $graph->hideComment($comment->page, $comment->comment_id, (bool) $data['hidden'], $comment->channel);
        } catch (RuntimeException $e) {
            return $this->card($comment, $e->getMessage());
        }
        $comment->update(['hidden' => $data['hidden']]);

        return $this->card($comment);
    }

    public function status(Request $request, Comment $comment): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:open,done']]);
        $comment->thread()->update(['thread_status' => $data['status']] + ($data['status'] === 'done' ? ['needs_human' => false] : []));

        return $this->card($comment);
    }

    /** Deletes the comment on Facebook/Instagram; it stays here, marked as deleted. */
    public function destroy(Request $request, Comment $comment, MetaGraph $graph): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only admins can delete comments.');
        abort_if($comment->comment_id === null || $comment->deleted, 422, 'This comment cannot be deleted.');
        try {
            $graph->deleteComment($comment->page, $comment->comment_id);
        } catch (RuntimeException $e) {
            return $this->card($comment, $e->getMessage());
        }
        $comment->update(['deleted' => true]);

        return $this->card($comment);
    }

    private function card(Comment $comment, ?string $error = null): JsonResponse
    {
        $thread = Comment::with($this->relations())->findOrFail($comment->root_id ?? $comment->id);

        return response()->json([
            'html' => view('comments.card', ['thread' => $thread])->render(),
            'error' => $error,
        ], $error ? 422 : 200);
    }

    private function relations(): array
    {
        return ['page:id,name,picture_url,ig_username', 'post', 'replies.user:id,name', 'replies.page:id,name'];
    }

    private function filtered(Request $request): Builder
    {
        $search = trim((string) $request->query('q'));

        return Comment::threads()->visibleTo($request->user())
            ->when($request->filled('page'), fn ($q) => $q->where('page_id', $request->integer('page')))
            ->when(array_key_exists((string) $request->query('channel'), Comment::CHANNELS), fn ($q) => $q->where('channel', $request->query('channel')))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('text', 'like', "%{$search}%")
                ->orWhere('author_name', 'like', "%{$search}%")
                ->orWhereHas('replies', fn ($r) => $r->where('text', 'like', "%{$search}%")->orWhere('author_name', 'like', "%{$search}%"))));
    }

    private function tab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'open' => $query->where('thread_status', 'open')->where('deleted', false),
            'human' => $query->where('needs_human', true)->where('deleted', false),
            'done' => $query->where('thread_status', 'done'),
            default => $query,
        };
    }
}
