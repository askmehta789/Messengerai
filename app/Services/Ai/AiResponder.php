<?php

namespace App\Services\Ai;

use App\Models\AiTrainingExample;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\Setting;
use RuntimeException;
use Throwable;

/** Builds the prompt for a conversation and asks the configured AI provider for a reply. */
class AiResponder
{
    /** The AI ends its reply with this marker when a human should take over. */
    public const HANDOFF = '[HANDOFF]';

    /** The AI answers with this when a follow-up would not help. */
    public const NO_FOLLOWUP = '[NO_FOLLOWUP]';

    /** How many recent messages are sent to the AI. */
    private const HISTORY = 20;

    /** How many learned training examples are sent to the AI. */
    private const TRAINING_EXAMPLES = 25;

    /** How many judged follow-ups are sent to the AI. */
    private const FOLLOWUP_EXAMPLES = 15;

    public const PROVIDERS = [
        'openai' => 'OpenAI (ChatGPT)',
        'gemini' => 'Google Gemini',
        'anthropic' => 'Anthropic Claude',
        'openai_compatible' => 'OpenAI-compatible (DeepSeek, Groq, OpenRouter, ...)',
    ];

    /** Suggested models per provider, shown in the settings form. */
    public const MODEL_SUGGESTIONS = [
        'openai' => ['gpt-5-mini', 'gpt-5-nano', 'gpt-5'],
        'gemini' => ['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-2.5-pro'],
        'anthropic' => ['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5'],
        'openai_compatible' => ['deepseek-chat'],
    ];

    public static function configured(): bool
    {
        return Setting::get('ai_api_key') !== '' && Setting::get('ai_api_key') !== null;
    }

    public static function provider(): AiProvider
    {
        $key = (string) Setting::get('ai_api_key');
        if ($key === '') {
            throw new RuntimeException('No AI API key configured. Add one in Settings.');
        }

        $provider = Setting::get('ai_provider');
        $model = Setting::get('ai_model') ?: self::MODEL_SUGGESTIONS[$provider][0] ?? '';

        return match ($provider) {
            'gemini' => new GeminiProvider($key, $model),
            'anthropic' => new AnthropicProvider($key, $model),
            'openai_compatible' => new OpenAiProvider(
                $key,
                $model,
                Setting::get('ai_base_url') ?: throw new RuntimeException('Base URL is required for OpenAI-compatible providers.'),
                'openai_compatible',
            ),
            default => new OpenAiProvider($key, $model),
        };
    }

    public function reply(Conversation $conversation, ?AiProvider $provider = null): AiResult
    {
        $messages = $this->history($conversation);
        if ($messages === []) {
            throw new RuntimeException('Nothing to reply to: the last message is not from the customer.');
        }

        return $this->ask($conversation, $messages, $provider);
    }

    /** Ask the AI, and once more if it mixed Latin letters into Nepali words ("हajur"). */
    private function ask(Conversation $conversation, array $messages, ?AiProvider $provider): AiResult
    {
        $provider ??= self::provider();
        $system = $this->systemPrompt($conversation);
        $context = $this->contextPrompt($conversation);

        $result = $provider->reply($system, $context, $messages);
        if ($result->refused || ! self::mixesScripts(self::clean($result->text))) {
            return $result;
        }

        try {
            $again = $provider->reply($system, $context, [
                ...$messages,
                ['role' => 'assistant', 'content' => $result->text],
                ['role' => 'user', 'content' => '(Automatic note, not written by the customer: your message mixes Latin and Devanagari letters inside one word. '
                    .'Write exactly the same message again with every word in one script only, and keep all [..] markers unchanged. Answer with the message only.)'],
            ]);
        } catch (Throwable) {
            return $result; // A small spelling mistake is better than no answer.
        }

        // Never lose an order, photo or handoff marker for the sake of spelling.
        return ! $again->refused && self::clean($again->text) !== '' && ! self::mixesScripts(self::clean($again->text))
            && self::markers($again->text) === self::markers($result->text) ? $again : $result;
    }

    /**
     * Whether Latin letters stand inside a Devanagari word. A Nepali ending on an English word
     * ("Kitको") is normal and does not count.
     */
    public static function mixesScripts(string $text): bool
    {
        return preg_match('/[\x{0900}-\x{0963}\x{0971}-\x{097F}][a-z]|[a-z][\x{0900}-\x{0903}\x{093A}-\x{093C}\x{093E}-\x{094F}\x{0955}-\x{0957}\x{0962}\x{0963}]/iu', $text) === 1;
    }

    /** @return list<string> the special [..] markers in a reply, with their content */
    private static function markers(string $text): array
    {
        preg_match_all('/\[(?:HANDOFF|NO_FOLLOWUP|SEND_MEDIA:\s*\d+\s*|(?:ORDER|CHECKOUT_FORM):\s*\{.*\}\s*)\]/s', $text, $m);

        return $m[0];
    }

    /**
     * One follow-up for a customer who read our last message but did not answer.
     * Null when the AI judges that none is needed.
     *
     * @param  Message|null  $before  write it as if this message had not been sent yet (Train AI)
     */
    public function followUp(Conversation $conversation, ?AiProvider $provider = null, ?Message $before = null): ?AiResult
    {
        $messages = $this->history($conversation, false, $before);
        if ($messages === [] || end($messages)['role'] !== 'assistant') {
            return null;
        }

        $skip = self::NO_FOLLOWUP;
        $wish = trim((string) Setting::get('followup_message'));
        // A phone number, photo or emoji says nothing about the customer's language.
        $wrote = $conversation->messages()->where('direction', 'in')
            ->when($before, fn ($q) => $q->where('id', '<', $before->id))->latest('id')->limit(self::HISTORY)->pluck('text')
            ->contains(fn ($text) => preg_match('/\p{L}/u', (string) $text) === 1);
        $language = $wrote
            ? 'the language and script the customer used'
            : 'the language and script of your own last message, because the customer has not written any words yet';
        $taught = $this->followupTraining($conversation->page_id);
        $messages[] = ['role' => 'user', 'content' => <<<TEXT
            (Automatic note, not written by the customer: the customer read your last message but has not answered.
            Write one short, friendly follow-up of 1-2 sentences in {$language}.
            Refer to what they asked about and make it easy to answer, for example with one simple question.
            Do not repeat your last message, do not pressure them, do not say that you can see they read it, and use none of the special [..] markers.
            Example from the business, for the tone only (do not copy its words or its language): "{$wish}"{$taught}
            If a follow-up would be unwelcome or pointless, because the customer said no, said goodbye, complained, already ordered, or only thanked you, answer with exactly {$skip})
            TEXT];

        $result = $this->ask($conversation, $messages, $provider);

        return $result->refused || str_contains($result->text, $skip) || str_contains($result->text, self::HANDOFF)
            || self::clean($result->text) === '' ? null : $result;
    }

    /** The team's rules for follow-ups and the follow-ups it judged; empty when there are none. */
    public function followupTraining(?int $pageId): string
    {
        $rules = trim((string) Setting::get('followup_instructions'));
        $text = $rules === '' ? '' : "\nRules of the business for follow-ups (they override everything above in this note):\n{$rules}";

        $examples = AiTrainingExample::followups()->forPage($pageId)
            ->latest('updated_at')->latest('id')->limit(self::FOLLOWUP_EXAMPLES)->get()->reverse()->values();
        if ($examples->isEmpty()) {
            return $text;
        }

        return $text."\nWhat the business taught you about earlier follow-ups to other customers. Learn the style and when to stay silent; "
            ."never use the names, products, prices or places in them:\n"
            .$examples->map(fn ($e, $i) => ($i + 1).". Customer: \"{$e->customer_message}\" We: \"{$e->our_message}\""
                .($e->wrong_answer ? "\n   Wrong follow-up: \"{$e->wrong_answer}\"" : '')
                ."\n   Right: ".($e->correct_answer === self::NO_FOLLOWUP ? 'no follow-up, answer '.self::NO_FOLLOWUP : "\"{$e->correct_answer}\""))
                ->implode("\n");
    }

    /** Stable part of the prompt: rules plus the business and page knowledge. */
    public function systemPrompt(Conversation $conversation): string
    {
        $page = $conversation->page;
        $business = trim((string) Setting::get('ai_instructions'));
        $pageInfo = trim((string) $page->ai_instructions);
        $handoff = self::HANDOFF;
        $catalog = $this->catalog($conversation);
        $learned = $this->trainingExamplesPrompt($page->id);
        $orderInstructions = Setting::get('checkout_form_enabled') === '1'
            ? '- Taking orders: find out what the customer wants to buy (which products, quantities) and the payment method if the business offers a choice. Once that is clear and the customer has confirmed they want to order, do NOT ask them to type their name, phone number or address in chat. Instead thank them and add this at the very end of your message, on one line, using product numbers from the product list:'."\n"
                .'  [CHECKOUT_FORM: {"payment": "cod", "items": [{"product": 12, "qty": 1}]}]'."\n"
                .'  This sends the customer a secure link to a form where they fill in their own delivery details, and their order is confirmed automatically once they submit it. payment is one of: cod, esewa, khalti, bank. Add this marker only once per order, only after the customer has clearly confirmed they want to buy, and never for products that are not in the list.'
            : '- Taking orders: when the customer wants to buy, collect their full name, phone number and full delivery address (and payment method if the business offers a choice). Ask only for what is still missing. When you have all of it and the customer has confirmed, thank them and add this at the very end of your message, on one line, using product numbers from the product list:'."\n"
                .'  [ORDER: {"name": "Ram Shrestha", "phone": "98XXXXXXXX", "address": "Baneshwor, Kathmandu", "city": "Kathmandu", "payment": "cod", "items": [{"product": 12, "qty": 1}]}]'."\n"
                .'  payment is one of: cod, esewa, khalti, bank. Add the ORDER line only once per order, never before the customer confirms, and never for products that are not in the list.';

        return <<<PROMPT
        You are the customer support assistant for the business "{$page->name}", replying to customers who message it on Facebook Messenger or Instagram Direct.

        How to reply:
        - Write like a friendly, helpful shop assistant in a chat app: short, natural messages (usually 1-3 sentences). No markdown, no headings, no bullet symbols like "*" or "#".
        - Reply in the same language and script the customer uses. If they write Nepali in Roman letters (e.g. "kati ho?"), reply in Romanized Nepali; if they write in Devanagari, reply in Devanagari; if English, reply in English. Never mix Latin and Devanagari letters inside one word: write "हजुर" or "hajur".
        - Use only the business information below for prices, offers, stock, delivery and policies. Never invent prices, discounts, phone numbers or promises.
        - If the customer asks something the information below does not answer, asks to talk to a person, wants to complain, or is placing a complicated order, reply politely that a team member will help them, and put {$handoff} at the very end of your message.
        - When the customer shows buying interest, guide them to the next step described in the business information (for example asking for their phone number or address).
        - When the customer asks to see a product (photo, picture, video, "photo pathaunus", "dekhaunus") and that product has photos in the product list, add [SEND_MEDIA:<product number>] at the end of your message, for example [SEND_MEDIA:12]. Its photos are then sent automatically, so do not say you cannot send photos. Use at most two of these per reply. Also add it when the customer says yes after you offered a photo, and whenever you write that you are sending one. "Pic" with a number ("2 pic", "1 pic chahiyo") means pieces, not pictures.
        {$orderInstructions}

        Business information and rules:
        {$business}

        Information specific to this page:
        {$pageInfo}

        Products:
        {$catalog}

        Examples of how you were corrected before (follow these exactly whenever a similar question comes up; they override the general rules above):
        {$learned}
        PROMPT;
    }

    /** Human-corrected examples for this page, formatted as a few-shot block. */
    public function trainingExamplesPrompt(?int $pageId): string
    {
        $examples = AiTrainingExample::replies()->forPage($pageId)
            ->latest('id')
            ->limit(self::TRAINING_EXAMPLES)
            ->get()
            ->reverse()
            ->values();

        if ($examples->isEmpty()) {
            return '(none yet)';
        }

        return $examples->map(fn ($e, $i) => ($i + 1).". Customer: \"{$e->customer_message}\"\n   Correct reply: \"{$e->correct_answer}\"")
            ->implode("\n\n");
    }

    /** Active products of this page (and shared ones), one line each. Shared-only when there is no page. */
    public function catalog(Conversation $conversation): string
    {
        $query = Product::where('active', true)->with('media');
        $query = $conversation->page_id === null
            ? $query->doesntHave('pages')
            : $query->forPage($conversation->page_id);

        $lines = $query->orderBy('name')->limit(200)->get()->map->catalogLine();

        return $lines->isEmpty() ? '(no products saved)' : $lines->implode("\n");
    }

    /** The order the AI wrote in an [ORDER: {...}] marker, if any. */
    public static function orderRequest(string $text): ?array
    {
        if (! preg_match('/\[ORDER:\s*(\{.*\})\s*\]/s', $text, $m)) {
            return null;
        }
        $data = json_decode($m[1], true);

        return is_array($data) ? $data : null;
    }

    /** The items/payment the AI wrote in a [CHECKOUT_FORM: {...}] marker, if any. */
    public static function checkoutFormRequest(string $text): ?array
    {
        if (! preg_match('/\[CHECKOUT_FORM:\s*(\{.*\})\s*\]/s', $text, $m)) {
            return null;
        }
        $data = json_decode($m[1], true);

        return is_array($data) ? $data : null;
    }

    /**
     * Product ids the AI asked to send media for.
     *
     * @return list<int>
     */
    public static function mediaRequests(string $text): array
    {
        preg_match_all('/\[SEND_MEDIA:\s*(\d+)\s*\]/i', $text, $m);

        return array_slice(array_values(array_unique(array_map('intval', $m[1]))), 0, 2);
    }

    /** Volatile part of the prompt that changes per conversation. */
    public function contextPrompt(Conversation $conversation): string
    {
        $lines = ['Current conversation:'];
        $lines[] = '- Channel: '.($conversation->isInstagram()
            ? 'Instagram Direct (to Instagram account @'.($conversation->page->ig_username ?: 'unknown').')'
            : 'Facebook Messenger');
        $lines[] = '- Customer name: '.($conversation->customer_name ?: 'unknown');
        if ($conversation->ad_title || $conversation->ad_id) {
            $lines[] = '- The customer started this chat by replying to an ad: '
                .($conversation->ad_title ?: 'ad id '.$conversation->ad_id);
        }
        $lines[] = '- Current date and time: '.now()->format('l, j F Y H:i').' ('.config('app.timezone').')';

        return implode("\n", $lines);
    }

    /**
     * Recent messages as alternating user/assistant turns.
     *
     * @return list<array{role: 'user'|'assistant', content: string}>
     */
    public function history(Conversation $conversation, bool $forReply = true, ?Message $before = null): array
    {
        $rows = $conversation->messages()
            ->where('status', 'sent')
            ->when($before, fn ($q) => $q->where('id', '<', $before->id))
            ->latest('id')
            ->limit(self::HISTORY)
            ->get()
            ->reverse();

        // An automatic greeting is not an answer: the customer's message is still waiting for one.
        while ($rows->last()?->sender_type === 'automatic') {
            $rows->pop();
        }

        $turns = [];
        foreach ($rows as $msg) {
            $role = $msg->direction === 'in' ? 'user' : 'assistant';
            $text = trim((string) $msg->text);
            foreach ($msg->attachments ?? [] as $att) {
                $text .= ($text === '' ? '' : "\n").'['.($att['type'] ?? 'file').' attachment]';
            }
            if ($text === '') {
                continue;
            }

            // Merge consecutive messages from the same side ("hi" + "price?").
            $last = array_key_last($turns);
            if ($last !== null && $turns[$last]['role'] === $role) {
                $turns[$last]['content'] .= "\n".$text;
            } else {
                $turns[] = ['role' => $role, 'content' => $text];
            }
        }

        // The conversation sent to the AI must start with the customer, and for a reply also end with them.
        while ($turns !== [] && $turns[0]['role'] === 'assistant') {
            array_shift($turns);
        }
        if ($forReply && $turns !== [] && end($turns)['role'] !== 'user') {
            return [];
        }

        return $turns;
    }

    /** Strip the handoff marker and any stray markdown the model added. */
    public static function clean(string $text): string
    {
        $text = str_replace([self::HANDOFF, 'हajur'], ['', 'हजुर'], $text);
        $text = preg_replace('/\[SEND_MEDIA:\s*\d+\s*\]/i', '', $text);
        $text = preg_replace('/\[ORDER:\s*\{.*\}\s*\]/s', '', $text);
        $text = preg_replace('/\[CHECKOUT_FORM:\s*\{.*\}\s*\]/s', '', $text);
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);

        return trim($text);
    }
}
