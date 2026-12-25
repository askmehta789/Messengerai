<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Page;
use App\Models\WebhookLog;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Checks, step by step, whether Meta can deliver messages to this inbox, and says
 * how to fix each problem. Reads the live setup from the Graph API.
 */
class Diagnostics
{
    public const OK = 'ok';

    public const FAIL = 'fail';

    public const WARN = 'warn';

    /** @var list<array{group: string, status: string, label: string, detail: ?string, fix: ?string}> */
    private array $checks = [];

    public function __construct(private MetaGraph $graph) {}

    /** @return list<array{group: string, status: string, label: string, detail: ?string, fix: ?string}> */
    public function run(): array
    {
        $this->checks = [];
        $this->server();
        $appReady = $this->config();
        if ($appReady) {
            $this->appWebhooks();
        }
        $this->pages();
        $this->traffic();

        return $this->checks;
    }

    private function add(string $group, string $status, string $label, ?string $detail = null, ?string $fix = null): void
    {
        $this->checks[] = compact('group', 'status', 'label', 'detail', 'fix');
    }

    private function server(): void
    {
        $url = route('webhook.receive');
        $https = str_starts_with($url, 'https://');
        $local = (bool) preg_match('#^https?://(localhost|127\.0\.0\.1|\[::1\])#', $url);

        $this->add('Server', $https && ! $local ? self::OK : self::FAIL, 'Webhook URL is public and uses https', $url,
            $local ? 'This copy runs on your computer; Meta cannot reach localhost. Check the live site (https://inbox.yourdomain.com/pages/diagnostics).'
                : ($https ? null : 'Set APP_URL=https://… in .env, run php artisan config:cache, and turn on SSL in cPanel.'));
    }

    private function config(): bool
    {
        $id = (string) config('services.meta.app_id');
        $secret = (string) config('services.meta.app_secret');
        $verify = (string) config('services.meta.verify_token');

        $this->add('Meta app', $id && $secret ? self::OK : self::FAIL, 'META_APP_ID and META_APP_SECRET are set',
            $id ? "App ID {$id}" : null,
            $id && $secret ? null : 'Copy them from developers.facebook.com → your app → App settings → Basic into .env, then run php artisan config:cache.');
        $this->add('Meta app', $verify ? self::OK : self::FAIL, 'META_VERIFY_TOKEN is set', null,
            $verify ? null : 'Add any long secret text as META_VERIFY_TOKEN in .env and type the same text in the Meta webhook settings.');

        return $id !== '' && $secret !== '';
    }

    private function appWebhooks(): void
    {
        try {
            $subs = collect($this->graph->appSubscriptions())->keyBy('object');
        } catch (RuntimeException $e) {
            $this->add('Meta app', self::FAIL, 'Can read the app\'s webhook settings', $e->getMessage(),
                str_starts_with($e->getMessage(), 'Could not reach Meta')
                    ? 'The server cannot connect to graph.facebook.com (network, firewall or SSL certificates). Ask your hosting support to allow outgoing HTTPS to graph.facebook.com.'
                    : 'Usually a wrong META_APP_SECRET. Copy it again from App settings → Basic (click Show), save .env and run php artisan config:cache.');

            return;
        }
        $this->add('Meta app', self::OK, 'App ID and secret are accepted by Meta');

        $ourUrl = route('webhook.receive');
        foreach ([
            'page' => ['Messenger', MetaGraph::pageWebhookFields(), MetaGraph::commentsEnabled() ? ['messages', 'feed'] : ['messages']],
            'instagram' => ['Instagram', MetaGraph::instagramWebhookFields(), MetaGraph::commentsEnabled() ? ['messages', 'comments'] : ['messages']],
        ] as $object => [$name, $wanted, $required]) {
            if ($object === 'instagram' && ! MetaGraph::instagramEnabled()) {
                continue;
            }
            $sub = $subs->get($object);
            if (! $sub) {
                $this->add('Webhooks', self::FAIL, "{$name}: webhook object “".ucfirst($object).'” is set up', 'Not subscribed.',
                    "Meta dashboard → Webhooks (or Messenger/Instagram settings) → choose the object “".ucfirst($object)."”, Subscribe with callback URL {$ourUrl} and your verify token, then subscribe to: ".implode(', ', $wanted).'.');

                continue;
            }

            $sameUrl = rtrim((string) $sub['callback_url'], '/') === rtrim($ourUrl, '/');
            $this->add('Webhooks', $sameUrl ? self::OK : self::FAIL, "{$name}: callback URL points to this inbox", $sub['callback_url'],
                $sameUrl ? null : "Edit the “".ucfirst($object)."” subscription and set the callback URL to {$ourUrl}.");

            $missing = array_values(array_diff($required, $sub['fields']));
            $optional = array_values(array_diff($wanted, $required, $sub['fields']));
            $this->add('Webhooks', $missing ? self::FAIL : ($optional ? self::WARN : self::OK), "{$name}: webhook fields are subscribed",
                'Subscribed: '.($sub['fields'] ? implode(', ', $sub['fields']) : 'none'),
                $missing || $optional ? 'In the “'.ucfirst($object).'” webhook, click Subscribe next to: '.implode(', ', array_merge($missing, $optional)).'.' : null);
        }
    }

    private function pages(): void
    {
        $pages = Page::orderBy('name')->get();
        if ($pages->isEmpty()) {
            $this->add('Pages', self::FAIL, 'At least one Facebook Page is connected', null, 'Pages → Connect pages.');

            return;
        }

        // All pages are checked in parallel; problems are listed by page name, so the
        // report stays short even with dozens of pages.
        $appId = (string) config('services.meta.app_id');
        $statuses = $this->graph->pageStatuses($pages);
        $total = $pages->count();

        $unreachable = [];
        $badToken = [];
        $notSubscribed = [];
        $noComments = [];
        $linked = [];
        $notSaved = [];
        $igUnreadable = [];
        foreach ($pages as $page) {
            $status = $statuses[$page->id] ?? null;
            $subs = $status['subscriptions'] ?? new RuntimeException('no response');
            if ($subs instanceof RuntimeException) {
                if (str_starts_with($subs->getMessage(), 'Could not reach Meta')) {
                    $unreachable[$page->name] = $subs->getMessage();
                } else {
                    $badToken[$page->name] = $subs->getMessage();
                }

                continue;
            }
            $ours = collect($subs)->firstWhere('id', $appId);
            if (! $ours) {
                $notSubscribed[] = $page->name;
            } elseif (! in_array('feed', $ours['fields'], true)) {
                $noComments[] = $page->name;
            }

            $ig = $status['instagram'];
            if ($ig instanceof RuntimeException) {
                $igUnreadable[$page->name] = $ig->getMessage();
            } elseif ($ig) {
                $linked[] = $page->name.' → @'.($ig['username'] ?? $ig['id']);
                if ($page->ig_account_id !== $ig['id']) {
                    $notSaved[] = $page->name.' (@'.($ig['username'] ?? $ig['id']).')';
                }
            }
        }

        if ($unreachable) {
            $this->add('Pages', self::FAIL, 'The server can reach Meta', self::list($unreachable),
                'The server cannot connect to graph.facebook.com (network, firewall or SSL certificates). Ask your hosting support to allow outgoing HTTPS to graph.facebook.com.');
        }
        $this->add('Pages', $badToken ? self::FAIL : self::OK, 'Page access tokens work',
            $badToken ? count($badToken)." of {$total} pages fail: ".self::list($badToken) : "All {$total} pages",
            $badToken ? 'The token expired or the permission was removed. Pages → Connect pages again (log in as an admin of these pages).' : null);
        $this->add('Pages', $notSubscribed ? self::FAIL : self::OK, 'This app is subscribed to every page',
            $notSubscribed ? count($notSubscribed).' not subscribed: '.implode(', ', $notSubscribed) : 'All pages with a working token',
            $notSubscribed ? 'Click ↻ Re-subscribe on these pages in Pages.' : null);

        if (MetaGraph::commentsEnabled()) {
            $this->add('Comments', $noComments ? self::FAIL : self::OK, 'Pages send their comments',
                $noComments ? count($noComments).' do not: '.implode(', ', $noComments) : 'All subscribed pages with a working token',
                $noComments ? 'Connect pages again and allow the comment permissions, or click ↻ Re-subscribe on these pages.' : null);
            $this->readComments($pages->reject(fn (Page $p) => isset($badToken[$p->name]) || isset($unreachable[$p->name])));
        } else {
            $this->add('Comments', self::WARN, 'Comments are turned off', 'Messages are not affected.', 'See “Connect comments” at the bottom of the Pages screen.');
        }

        if (! MetaGraph::instagramEnabled()) {
            $this->add('Instagram', self::WARN, 'Instagram is turned off', 'Messenger is not affected.',
                'To use Instagram: add instagram_basic and instagram_manage_messages to your Meta app, set META_INSTAGRAM=true in .env, run php artisan config:cache, then Connect pages again.');

            return;
        }

        if ($igUnreadable && ! $linked) {
            $this->add('Instagram', self::WARN, 'Instagram accounts can be read', count($igUnreadable).' pages: '.self::list($igUnreadable, 3),
                'Connect pages again and allow the Instagram permissions (instagram_basic, instagram_manage_messages).');
        }
        $this->add('Instagram', $linked ? self::OK : self::WARN, 'At least one page has an Instagram account linked',
            $linked ? implode(', ', $linked) : 'None found on the '.($total - count($badToken) - count($unreachable) - count($igUnreadable))." of {$total} pages that could be checked.",
            $linked ? null : 'Link the Instagram Business/Creator account to its Facebook Page (Business Suite → Settings → Instagram accounts), then ↻ Re-subscribe that page.');
        if ($notSaved) {
            $this->add('Instagram', self::FAIL, 'Linked Instagram accounts are saved in the inbox', implode(', ', $notSaved),
                'Click ↻ Re-subscribe on these pages in Pages (or Connect pages again) to save them.');
        }
        if ($linked) {
            $this->add('Instagram', self::WARN, 'Instagram “Allow access to messages” is on', 'Meta does not report this setting; check it in the Instagram app.',
                'Instagram app → Settings → Messages and story replies → Message controls → Connected tools → Allow access to messages.');
        }
    }

    /**
     * Read the latest comments of one page, preferably the one that got a comment last.
     * Meta also wants to see pages_read_user_content used before an App Review.
     *
     * @param  Collection<int, Page>  $pages  pages with a working token
     */
    private function readComments(Collection $pages): void
    {
        $recent = Comment::where('channel', 'facebook')->where('direction', 'in')->whereIn('page_id', $pages->pluck('id'))->latest('id')->value('page_id');
        $page = $pages->firstWhere('id', $recent) ?? $pages->first();
        if (! $page) {
            return;
        }

        try {
            $read = $this->graph->readableComments($page);
            $this->add('Comments', self::OK, 'Comments can be read from Meta',
                "{$page->name}: {$read['comments']} comments on the latest {$read['posts']} posts");
        } catch (RuntimeException $e) {
            $this->add('Comments', self::FAIL, 'Comments can be read from Meta', "{$page->name}: {$e->getMessage()}",
                'The permission pages_read_user_content may be missing. Connect pages again, keep every page ticked, and allow the comment permissions.');
        }
    }

    /** "Page A (reason), Page B (reason) and 3 more". */
    private static function list(array $errorsByName, int $max = 5): string
    {
        $items = [];
        foreach (array_slice($errorsByName, 0, $max, true) as $name => $error) {
            $items[] = "{$name} ({$error})";
        }
        $more = count($errorsByName) - count($items);

        return implode(', ', $items).($more > 0 ? " and {$more} more" : '');
    }

    private function traffic(): void
    {
        $last = WebhookLog::whereIn('result', ['processed', 'ignored', 'error'])->latest('id')->first();
        $this->add('Activity', $last ? self::OK : self::WARN, 'Meta has sent at least one webhook',
            $last ? 'Last one '.$last->created_at->diffForHumans().' ('.($last->object ?? '?').', '.$last->result.')' : 'Nothing received yet.',
            $last ? null : 'Send a test message from another account. In Development mode Meta only delivers messages from people who have a role on the app (App roles → Roles), so use an admin/tester account, or finish App Review.');

        $badSig = WebhookLog::where('result', 'invalid_signature')->where('created_at', '>=', now()->subDay())->count();
        if ($badSig) {
            $this->add('Activity', self::FAIL, 'Webhooks pass the signature check', "{$badSig} rejected in the last 24 hours",
                'META_APP_SECRET in .env does not match the app sending the webhooks. Copy the secret again (App settings → Basic) and run php artisan config:cache.');
        }

        $ignored = WebhookLog::where('result', 'ignored')->where('created_at', '>=', now()->subDay())->latest('id')->first();
        if ($ignored) {
            $ids = collect($ignored->entries ?? [])->pluck('id')->filter()->implode(', ');
            $this->add('Activity', self::WARN, 'Every webhook belongs to a connected page or Instagram account',
                "Last ignored: {$ignored->object} for id {$ids}",
                $ignored->object === 'instagram'
                    ? 'This Instagram account id is not saved on any page. Click ↻ Re-subscribe on the page it is linked to.'
                    : 'This Facebook Page is not connected. Connect it in Pages.');
        }

        $errors = WebhookLog::where('result', 'error')->where('created_at', '>=', now()->subDay())->latest('id')->first();
        if ($errors) {
            $this->add('Activity', self::FAIL, 'Webhooks are processed without errors', $errors->detail,
                'See storage/logs/laravel.log for details, or send me this error.');
        }
    }
}
