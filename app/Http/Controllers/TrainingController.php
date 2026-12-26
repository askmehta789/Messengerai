<?php

namespace App\Http\Controllers;

use App\Models\AiTrainingExample;
use App\Models\Conversation;
use App\Models\Page;
use App\Services\Ai\AiResponder;
use Illuminate\Http\Request;
use Throwable;

/**
 * A sandbox chat for teaching the AI: nothing here reaches real customers.
 * Corrections saved from this chat are injected as few-shot examples into every real reply.
 */
class TrainingController extends Controller
{
    public function index(Request $request)
    {
        $pages = Page::orderBy('name')->get(['id', 'name', 'picture_url']);
        // No "page" in the URL yet: default to the first real page. "page=" (empty) means "All pages".
        $pageId = $request->has('page')
            ? ($request->query('page') === '' ? null : (int) $request->query('page'))
            : $pages->first()?->id;

        $examples = AiTrainingExample::with(['page:id,name', 'creator:id,name'])
            ->replies()
            ->forPage($pageId)
            ->latest('id')
            ->get();

        return view('training', [
            'pages' => $pages,
            'selectedPageId' => $pageId,
            'examples' => $examples,
            'aiConfigured' => AiResponder::configured(),
        ]);
    }

    /** One turn of the sandbox chat. The history lives in the browser, not the database. */
    public function chat(Request $request)
    {
        $data = $request->validate([
            'page_id' => ['nullable', 'integer', 'exists:pages,id'],
            'message' => ['required', 'string', 'max:2000'],
            'history' => ['array'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
        ]);

        // No page selected: a generic sandbox using only global business info, shared products and global corrections.
        $page = isset($data['page_id']) ? Page::findOrFail($data['page_id']) : new Page(['name' => 'your shop (all pages)']);
        $conversation = new Conversation(['page_id' => $page->id]);
        $conversation->setRelation('page', $page);

        $responder = new AiResponder;
        $turns = $data['history'] ?? [];
        $turns[] = ['role' => 'user', 'content' => $data['message']];

        try {
            $result = AiResponder::provider()->reply(
                $responder->systemPrompt($conversation),
                $responder->contextPrompt($conversation),
                $turns,
            );
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['text' => AiResponder::clean($result->text)]);
    }

    /** Save a correction: what the customer asked, and the reply the AI should have given. */
    public function storeExample(Request $request)
    {
        $data = $request->validate([
            'page_id' => ['nullable', 'integer', 'exists:pages,id'],
            'customer_message' => ['required', 'string', 'max:2000'],
            'wrong_answer' => ['nullable', 'string', 'max:4000'],
            'correct_answer' => ['required', 'string', 'max:4000'],
        ]);
        $data['created_by'] = $request->user()->id;

        $example = AiTrainingExample::create($data)->load(['page:id,name', 'creator:id,name']);

        return response()->json(['example' => $example]);
    }

    public function destroyExample(AiTrainingExample $example)
    {
        $example->delete();

        return response()->json(['ok' => true]);
    }
}
