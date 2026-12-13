<?php

namespace App\Services;

use App\Models\Page;
use App\Models\WebhookLog;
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
            'page' => ['Messenger', MetaGraph::WEBHOOK_FIELDS, ['messages']],
            'instagram' => ['Instagram', MetaGraph::INSTAGRAM_WEBHOOK_FIELDS, ['messages']],
        ] as $object => [$name, $wanted, $required]) {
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
            $this->add('Webhooks', $missing ? self::FAIL : ($optional ? self::WARN : self::OK), "{$name}: message fields are subscribed",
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

        $appId = (string) config('services.meta.app_id');
        foreach ($pages as $page) {
            try {
                $apps = collect($this->graph->pageSubscriptions($page));
            } catch (RuntimeException $e) {
                $network = str_starts_with($e->getMessage(), 'Could not reach Meta');
                $this->add($page->name, self::FAIL, $network ? 'The server can reach Meta' : 'Page access token works', $e->getMessage(),
                    $network
                        ? 'The server cannot connect to graph.facebook.com (network, firewall or SSL certificates). Ask your hosting support to allow outgoing HTTPS to graph.facebook.com.'
                        : 'The token expired or the permission was removed. Pages → Connect pages again (log in as a page admin).');

                continue;
            }
            $ours = $apps->firstWhere('id', $appId);
            $this->add($page->name, $ours ? self::OK : self::FAIL, 'This app is subscribed to the page',
                $ours ? 'Fields: '.implode(', ', $ours['fields']) : 'Subscribed apps: '.($apps->pluck('name')->filter()->implode(', ') ?: 'none'),
                $ours ? null : 'Click ↻ Re-subscribe on this page in Pages.');

            $this->instagram($page);
        }
    }

    private function instagram(Page $page): void
    {
        try {
            $ig = $this->graph->instagramAccount($page);
        } catch (RuntimeException $e) {
            $this->add($page->name, self::WARN, 'Instagram account can be read', $e->getMessage(),
                'Connect pages again and allow the Instagram permissions (instagram_basic, instagram_manage_messages).');

            return;
        }

        if (! $ig) {
            $this->add($page->name, self::WARN, 'Instagram account is linked to this page', 'None linked.',
                'Link the Instagram Business/Creator account to this Facebook Page (Business Suite → Settings → Instagram accounts), then ↻ Re-subscribe.');

            return;
        }

        $stored = $page->ig_account_id === $ig['id'];
        $this->add($page->name, $stored ? self::OK : self::FAIL, 'Instagram account is linked and saved',
            '@'.($ig['username'] ?? $ig['id']).($stored ? '' : ' is linked on Facebook but not saved here'),
            $stored ? null : 'Click ↻ Re-subscribe on this page in Pages to save it.');
        $this->add($page->name, self::WARN, 'Instagram “Allow access to messages” is on', 'Meta does not report this setting; check it in the Instagram app.',
            'Instagram app → Settings → Messages and story replies → Message controls → Connected tools → Allow access to messages.');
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
