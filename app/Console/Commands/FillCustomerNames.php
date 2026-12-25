<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\Page;
use App\Services\MetaGraph;
use Illuminate\Console\Command;
use RuntimeException;

/** Fills in customer names Meta did not give when the chat started. */
class FillCustomerNames extends Command
{
    protected $signature = 'conversations:fill-names {--days=7 : only chats active in this many days} {--seconds=90 : stop starting new pages after this long}';

    protected $description = 'Fill in missing Messenger customer names from each page\'s conversation list';

    public function handle(MetaGraph $graph): int
    {
        $started = microtime(true);
        $nameless = fn () => Conversation::where('channel', 'messenger')
            ->whereNull('customer_name')
            ->where('last_message_at', '>=', now()->subDays((int) $this->option('days')));

        $filled = 0;
        foreach (Page::whereIn('id', $nameless()->select('page_id'))->orderBy('id')->get() as $page) {
            if (microtime(true) - $started > (int) $this->option('seconds')) {
                $this->warn('Out of time; run the command again for the remaining pages.');
                break;
            }

            try {
                $names = $graph->conversationNames($page);
            } catch (RuntimeException $e) {
                $this->warn("{$page->name}: {$e->getMessage()}");

                continue;
            }

            foreach ($nameless()->where('page_id', $page->id)->get(['id', 'psid']) as $conversation) {
                if ($name = $names[$conversation->psid] ?? null) {
                    $filled += Conversation::whereKey($conversation->id)->whereNull('customer_name')
                        ->update(['customer_name' => mb_substr($name, 0, 255)]);
                }
            }
        }

        $this->info("Filled in {$filled} name(s).");

        return self::SUCCESS;
    }
}
