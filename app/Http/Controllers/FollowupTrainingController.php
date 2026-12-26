<?php

namespace App\Http\Controllers;

use App\Models\AiTrainingExample;
use App\Models\Message;
use App\Models\Page;
use App\Models\Setting;
use App\Services\Ai\AiResponder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/** Teaching the AI from the follow-ups it really sent. Nothing here sends a message to a customer. */
class FollowupTrainingController extends Controller
{
    private const SHOWN = 30;

    public function index(Request $request)
    {
        $pageId = $request->integer('page') ?: null;
        $sent = Message::where('sender_type', 'followup')->where('status', 'sent')
            ->when($pageId, fn ($q) => $q->whereRelation('conversation', 'page_id', $pageId));

        $followups = (clone $sent)->with('conversation.page:id,name')->latest('id')->limit(self::SHOWN)->get();
        $examples = AiTrainingExample::followups()->with('page:id,name')->latest('id')
            ->when($pageId, fn ($q) => $q->forPage($pageId))->get();
        $judged = AiTrainingExample::whereIn('message_id', $followups->modelKeys())->get()->keyBy('message_id');

        $week = (clone $sent)->where('sent_at', '>=', now()->subDays(7));

        return view('training-followups', [
            'pages' => Page::orderBy('name')->get(['id', 'name']),
            'selectedPageId' => $pageId,
            'followups' => $followups->map(fn (Message $m) => $this->situation($m) + [
                'message' => $m,
                'answered' => $m->conversation->messages()->where('direction', 'in')->where('id', '>', $m->id)->exists(),
                'example' => $judged[$m->id] ?? null,
            ]),
            'examples' => $examples,
            'rules' => Setting::get('followup_instructions'),
            'weekSent' => (clone $week)->count(),
            'weekAnswered' => (clone $week)->whereExists(fn ($q) => $q->from('messages as later')
                ->whereColumn('later.conversation_id', 'messages.conversation_id')
                ->whereColumn('later.id', '>', 'messages.id')
                ->where('later.direction', 'in'))->count(),
            'aiConfigured' => AiResponder::configured(),
        ]);
    }

    public function rules(Request $request)
    {
        $data = $request->validate(['followup_instructions' => ['nullable', 'string', 'max:3000']]);
        Setting::put('followup_instructions', trim((string) ($data['followup_instructions'] ?? '')));

        return back()->with('status', 'Saved. The AI follows these rules from the next follow-up on.');
    }

    /** Follow-ups on or off: for one page, or the main switch for all pages. */
    public function toggle(Request $request)
    {
        $data = $request->validate([
            'on' => ['required', 'boolean'],
            'page' => ['nullable', 'integer', 'exists:pages,id'],
        ]);

        if (isset($data['page'])) {
            Page::whereKey($data['page'])->update(['followups_enabled' => $data['on']]);
        } else {
            Setting::put('followup_enabled', $data['on'] ? '1' : '0');
        }

        return response()->json(['ok' => true]);
    }

    /** Save a judgement: this follow-up was good, should have been different, or should not have been sent. */
    public function store(Request $request, Message $message)
    {
        abort_unless($message->sender_type === 'followup', 404);
        $data = $request->validate([
            'verdict' => ['required', Rule::in(['good', 'fix', 'none'])],
            'correct_answer' => ['required_if:verdict,fix', 'nullable', 'string', 'max:1000'],
            'scope' => ['required', Rule::in(['page', 'all'])],
        ]);
        $situation = $this->situation($message);

        AiTrainingExample::updateOrCreate(['message_id' => $message->id], [
            'type' => AiTrainingExample::FOLLOWUP,
            'page_id' => $data['scope'] === 'page' ? $message->conversation->page_id : null,
            // These texts are shown to the AI in other customers' chats: no phone numbers.
            'customer_message' => AiTrainingExample::withoutNumbers($situation['customer']),
            'our_message' => AiTrainingExample::withoutNumbers($situation['ours']),
            'wrong_answer' => $data['verdict'] === 'good' ? null : AiTrainingExample::withoutNumbers((string) $message->text),
            'correct_answer' => match ($data['verdict']) {
                'good' => AiTrainingExample::withoutNumbers((string) $message->text),
                'fix' => trim($data['correct_answer']),
                'none' => AiResponder::NO_FOLLOWUP,
            },
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['ok' => true]);
    }

    /** What the AI would write for this chat today, with everything it has learned. Not sent. */
    public function preview(Message $message, AiResponder $responder)
    {
        abort_unless($message->sender_type === 'followup', 404);

        try {
            $result = $responder->followUp($message->conversation->load('page'), null, $message);
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['text' => $result ? AiResponder::clean($result->text) : null]);
    }

    /** @return array{customer: string, ours: string} what was said before this follow-up */
    private function situation(Message $followup): array
    {
        $before = fn (string $direction) => $followup->conversation->messages()
            ->where('direction', $direction)->where('status', 'sent')->where('id', '<', $followup->id)
            ->whereNotNull('text')->where('text', '!=', '')->latest('id')->value('text');

        return [
            'customer' => mb_substr($before('in') ?? '(photo or no text)', 0, 500),
            'ours' => mb_substr($before('out') ?? '(photo or no text)', 0, 500),
        ];
    }
}
