<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Services\MetaGraph;
use Illuminate\Console\Command;
use RuntimeException;

/** Applies a changed list of webhook fields to pages that are already connected. */
class ResubscribePages extends Command
{
    protected $signature = 'pages:resubscribe';

    protected $description = 'Subscribe every connected page to the current webhook fields';

    public function handle(MetaGraph $graph): int
    {
        $done = 0;
        foreach (Page::where('subscribed', true)->orderBy('id')->get() as $page) {
            try {
                $graph->subscribePage($page);
                $done++;
            } catch (RuntimeException $e) {
                // Meta keeps the page's previous subscription, so messages still arrive.
                $this->warn("{$page->name}: {$e->getMessage()}");
            }
        }
        $this->info("Updated {$done} page(s).");

        return self::SUCCESS;
    }
}
