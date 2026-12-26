<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\AiResponder;
use App\Services\MediaStore;
use App\Services\ReplySender;
use App\Services\XlsxWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * The shared inbox. Every query is limited to the pages the logged-in user may see;
 * routes that take a {conversation} are guarded by the "access-conversation" gate.
 */
class InboxController extends Controller
{
    public function index(Request $request)
    {
        $provider = Setting::get('ai_provider');
        $pages = Page::visibleTo($request->user())->orderBy('name')->get(['id', 'name', 'picture_url']);

        return view('inbox', [
            'pages' => $pages,
            'salespeople' => Page::salespeople()->only($pages->modelKeys())->unique('id')->sortBy('name'),
            'aiConfigured' => AiResponder::configured() && Setting::get('ai_master_enabled') === '1',
            'aiMasterOff' => AiResponder::configured() && Setting::get('ai_master_enabled') !== '1',
            'aiLabel' => AiResponder::PROVIDERS[$provider] ?? $provider,
            'aiModel' => Setting::get('ai_model') ?: (AiResponder::MODEL_SUGGESTIONS[$provider][0] ?? ''),
            'labels' => Conversation::LABELS,
            'quickReplies' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) Setting::get('quick_replies'))))),
        ]);
    }

    /** Counters for the stats strip at the top of the inbox. */
    private function stats(User $user): array
    {
        $today = now()->startOfDay();
        $conversations = Conversation::visibleTo($user);
        $messages = Message::whereIn('conversation_id', Conversation::visibleTo($user)->select('id'))
            ->where('created_at', '>=', $today);
        $out = (clone $messages)->where('direction', 'out')->where('status', 'sent');
        $unread = (clone $conversations)->where('unread_count', '>', 0)->where('status', '!=', 'done')
            ->selectRaw('channel, count(*) as n')->groupBy('channel')->pluck('n', 'channel');

        return [
            'today_in' => (clone $messages)->where('direction', 'in')->count(),
            'today_ai' => (clone $out)->where('sender_type', 'ai')->count(),
            'today_team' => (clone $out)->whereIn('sender_type', ['agent', 'business_suite'])->count(),
            'unread' => (int) $unread->sum(),
            'unread_messenger' => (int) ($unread['messenger'] ?? 0),
            'unread_instagram' => (int) ($unread['instagram'] ?? 0),
            'human' => (clone $conversations)->where('needs_human', true)->count(),
            'phone' => (clone $conversations)->onlyNumber()->count(),
            'details' => (clone $conversations)->gaveDetails()->count(),
            'phone_unread' => (clone $conversations)->onlyNumber()->phoneUnseen()->count(),
        ];
    }

    public function conversations(Request $request)
    {
        $stats = $this->stats($request->user());
        $salespeople = collect();
        if (self::isPhoneList($request)) {
            $salespeople = Page::salespeople();
            // Next to "Unread only": the unread numbers within the other chosen filters.
            $stats['phone_unread'] = $this->filtered($request)->phoneUnseen()->count();
        }

        return response()->json([
            'conversations' => $this->filtered($request)->limit(200)->get()
                ->map(fn (Conversation $c) => $c->toListArray() + ['salesperson' => $salespeople->get($c->page_id)?->name]),
            'stats' => $stats,
        ]);
    }

    /** Excel list of the customers who wait for a call, with the filters chosen in the inbox. */
    public function exportPhones(Request $request, XlsxWriter $xlsx)
    {
        if (! self::isPhoneList($request)) {
            $request->query->set('filter', 'phone');
        }
        $details = $request->query('filter') === 'details';
        $chats = $this->filtered($request)->get();
        $salespeople = Page::salespeople();

        $rows = $chats->map(fn (Conversation $c) => [
            $c->phone,
            $c->customer_name,
            $c->page?->name,
            $salespeople->get($c->page_id)?->name ?? 'Unassigned',
            Conversation::CHANNELS[$c->channel] ?? $c->channel,
            $c->phone_at->format('Y-m-d H:i'),
            $c->phone_seen_at ? 'Read' : 'Unread',
            $c->last_message_text,
            $c->last_message_at->format('Y-m-d H:i'),
            implode(', ', $c->labels ?? []),
            $c->notes,
            route('inbox').'#c'.$c->id,
        ]);

        $file = tempnam(sys_get_temp_dir(), 'phones');
        $xlsx->write($file, $details ? 'Order details' : 'Phone numbers',
            ['Phone', 'Customer', 'Page', 'Salesperson', 'Channel', 'Number sent', 'Read or unread', 'Last message', 'Last message at', 'Labels', 'Notes', 'Open chat'],
            $rows, [0 => 14, 1 => 24, 2 => 24, 3 => 16, 4 => 12, 5 => 16, 6 => 14, 7 => 44, 8 => 16, 9 => 18, 10 => 30, 11 => 34]);

        return response()->download($file, ($details ? 'order-details-' : 'phone-numbers-').now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** The two lists of customers who sent a phone number share their filters and the Excel export. */
    private static function isPhoneList(Request $request): bool
    {
        return in_array($request->query('filter'), ['phone', 'details'], true);
    }

    /** The chats that match the filters of the list, newest first. */
    private function filtered(Request $request): Builder
    {
        $query = Conversation::visibleTo($request->user())
            ->with('page')
            ->whereNotNull('last_message_at')
            ->when(self::isPhoneList($request), fn ($q) => $q->orderByDesc('phone_at'))
            ->orderByDesc('last_message_at');

        if ($request->filled('page')) {
            $query->where('page_id', $request->integer('page'));
        }
        if (array_key_exists((string) $request->query('channel'), Conversation::CHANNELS)) {
            $query->where('channel', $request->query('channel'));
        }
        match ($request->query('filter')) {
            'unread' => $query->where('unread_count', '>', 0),
            'human' => $query->where('needs_human', true),
            'phone' => $query->onlyNumber(),
            'details' => $query->gaveDetails(),
            'ads' => $query->whereNotNull('ad_id'),
            'done' => $query->where('status', 'done'),
            default => $query->where('status', '!=', 'done'),
        };
        if (self::isPhoneList($request) && $request->boolean('unread')) {
            $query->phoneUnseen();
        }
        $seller = (string) $request->query('seller');
        if (self::isPhoneList($request) && $seller !== '') {
            // The salesperson of a phone number is the one person in the page's sales group.
            $salespeople = Page::salespeople();
            $seller === 'none'
                ? $query->whereNotIn('page_id', $salespeople->keys())
                : $query->whereIn('page_id', $salespeople->where('id', (int) $seller)->keys());
        }
        if (in_array($request->query('label'), Conversation::LABELS, true)) {
            $query->whereJsonContains('labels', $request->query('label'));
        }
        if ($search = trim((string) $request->query('q'))) {
            $query->where(fn ($q) => $q
                ->where('customer_name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('last_message_text', 'like', "%{$search}%"));
        }

        return $query;
    }

    public function messages(Request $request, Conversation $conversation)
    {
        $messages = $conversation->messages()
            ->with('user:id,name')
            ->when($request->filled('after'), fn ($q) => $q->where('id', '>', $request->integer('after')))
            ->orderBy('id')
            ->limit(500)
            ->get();

        return response()->json([
            'conversation' => $conversation->load('page')->toListArray(),
            'messages' => $messages->map->toApiArray(),
            'counts' => [
                'total' => $conversation->messages()->count(),
                'ai' => $conversation->messages()->where('sender_type', 'ai')->where('status', 'sent')->count(),
            ],
        ]);
    }

    public function read(Conversation $conversation)
    {
        $conversation->update(['unread_count' => 0]
            + ($conversation->phone_at && ! $conversation->phone_seen_at ? ['phone_seen_at' => now()] : []));

        return response()->json(['ok' => true]);
    }

    public function reply(Request $request, Conversation $conversation, ReplySender $sender)
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:6000']]);

        $message = $sender->send($conversation->load('page'), $data['text'], 'agent', $request->user()->id);
        $this->humanReplied($conversation, $message);

        return response()->json(['message' => $message->load('user:id,name')->toApiArray()]);
    }

    /** Products (with photos) that can be sent in this conversation. */
    public function products(Conversation $conversation)
    {
        $products = Product::forPage($conversation->page_id)
            ->where('active', true)
            ->with(['media', 'pages'])
            ->orderBy('name')
            ->get();

        return response()->json(['products' => $products->map->toApiArray()]);
    }

    /** Send one saved product photo/video. */
    public function sendProductMedia(Request $request, Conversation $conversation, ReplySender $sender)
    {
        $data = $request->validate(['media_id' => ['required', 'integer']]);

        $media = ProductMedia::whereKey($data['media_id'])
            ->whereHas('product', fn ($q) => $q->forPage($conversation->page_id))
            ->firstOrFail();

        $message = $sender->sendMedia($conversation->load('page'), $media->type, $media->url(), 'agent', $request->user()->id);
        $this->humanReplied($conversation, $message);

        return response()->json(['message' => $message->load('user:id,name')->toApiArray()]);
    }

    /** Upload a photo/video from the computer and send it. */
    public function upload(Request $request, Conversation $conversation, ReplySender $sender, MediaStore $store)
    {
        $request->validate(['file' => ['required', ...MediaStore::rules()]]);

        $saved = $store->store($request->file('file'), 'chat');
        $url = Storage::disk('media')->url($saved['path']);

        $message = $sender->sendMedia($conversation->load('page'), $saved['type'], $url, 'agent', $request->user()->id);
        $this->humanReplied($conversation, $message);

        return response()->json(['message' => $message->load('user:id,name')->toApiArray()]);
    }

    /** Generate an AI draft without sending it. */
    public function suggest(Conversation $conversation, AiResponder $responder)
    {
        try {
            $result = $responder->reply($conversation->load('page'));
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['text' => AiResponder::clean($result->text)]);
    }

    public function update(Request $request, Conversation $conversation)
    {
        $data = $request->validate([
            'ai_enabled' => ['sometimes', 'boolean'],
            'needs_human' => ['sometimes', 'boolean'],
            'phone_waiting' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:open,done'],
            'labels' => ['sometimes', 'array'],
            'labels.*' => ['string', Rule::in(Conversation::LABELS)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
        if (isset($data['labels'])) {
            $data['labels'] = array_values(array_unique($data['labels']));
        }

        // Called, closed or marked as ordered: the phone number needs no attention any more.
        $labelled = array_diff(array_intersect($data['labels'] ?? [], ['Ordered', 'Delivered']), $conversation->labels ?? []);
        if (($data['phone_waiting'] ?? true) === false || ($data['status'] ?? null) === 'done' || $labelled) {
            $data['phone_at'] = null;
        }
        unset($data['phone_waiting']);

        if (($data['ai_enabled'] ?? false) === true) {
            $data['ai_paused_until'] = null;
        }
        $conversation->update($data);

        return response()->json(['conversation' => $conversation->load('page')->toListArray()]);
    }

    /** A person answered: stop the AI so it doesn't talk over them. */
    private function humanReplied(Conversation $conversation, Message $message): void
    {
        if ($message->status === 'sent') {
            $conversation->update(['needs_human' => false]);
            $conversation->pauseAi((int) Setting::get('ai_pause_hours'));
        }
    }
}
