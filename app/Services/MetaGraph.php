<?php

namespace App\Services;

use App\Models\Page;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin wrapper around the Facebook Graph API: Messenger Platform, plus Instagram
 * Messaging for Instagram professional accounts linked to the connected Pages.
 */
class MetaGraph
{
    /** Permissions requested when connecting pages. */
    public const SCOPES = [
        'pages_show_list',
        'pages_messaging',
        'pages_manage_metadata',
        'pages_read_engagement',
        'business_management',
    ];

    /** Extra permissions, requested only when services.meta.instagram is on. */
    public const INSTAGRAM_SCOPES = [
        'instagram_basic',
        'instagram_manage_messages',
    ];

    /** Fields to subscribe to under the "Instagram" webhook object in the Meta app dashboard. */
    public const INSTAGRAM_WEBHOOK_FIELDS = [
        'messages',
        'messaging_postbacks',
        'messaging_referral',
        'messaging_seen',
    ];

    /** Instagram rejects text messages longer than 1000 bytes (UTF-8). */
    public const MAX_TEXT_INSTAGRAM_BYTES = 1000;

    /** Extra permissions for comments, requested only when services.meta.comments is on. */
    public const COMMENT_SCOPES = [
        'pages_read_user_content',
        'pages_manage_engagement',
    ];

    public const INSTAGRAM_COMMENT_SCOPES = [
        'instagram_manage_comments',
    ];

    /** Webhook fields each connected page is subscribed to for messages; see pageWebhookFields(). */
    public const WEBHOOK_FIELDS = [
        'messages',
        'messaging_postbacks',
        'messaging_referrals',
        'message_echoes',
        'message_reads',
    ];

    /** Messenger rejects text messages longer than this. */
    public const MAX_TEXT = 2000;

    private function http(): PendingRequest
    {
        $version = config('services.meta.graph_version');

        return Http::baseUrl("https://graph.facebook.com/{$version}/")
            ->acceptJson()
            ->timeout(20);
    }

    public static function instagramEnabled(): bool
    {
        return (bool) config('services.meta.instagram');
    }

    public static function commentsEnabled(): bool
    {
        return (bool) config('services.meta.comments');
    }

    /** @return list<string> */
    public static function scopes(): array
    {
        return [
            ...self::SCOPES,
            ...(self::instagramEnabled() ? self::INSTAGRAM_SCOPES : []),
            ...(self::commentsEnabled() ? self::COMMENT_SCOPES : []),
            ...(self::commentsEnabled() && self::instagramEnabled() ? self::INSTAGRAM_COMMENT_SCOPES : []),
        ];
    }

    /** @return list<string> */
    public static function pageWebhookFields(): array
    {
        return self::commentsEnabled() ? [...self::WEBHOOK_FIELDS, 'feed'] : self::WEBHOOK_FIELDS;
    }

    /** @return list<string> */
    public static function instagramWebhookFields(): array
    {
        return self::commentsEnabled() ? [...self::INSTAGRAM_WEBHOOK_FIELDS, 'comments'] : self::INSTAGRAM_WEBHOOK_FIELDS;
    }

    public function loginUrl(string $redirectUri, string $state): string
    {
        $version = config('services.meta.graph_version');

        return "https://www.facebook.com/{$version}/dialog/oauth?".http_build_query([
            'client_id' => config('services.meta.app_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'scope' => implode(',', self::scopes()),
            'response_type' => 'code',
        ]);
    }

    /** Exchange the OAuth code for a long-lived user token. */
    public function userTokenFromCode(string $code, string $redirectUri): string
    {
        $short = $this->call('get', 'oauth/access_token', [
            'client_id' => config('services.meta.app_id'),
            'client_secret' => config('services.meta.app_secret'),
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ])['access_token'];

        // Page tokens fetched with a long-lived user token never expire.
        return $this->call('get', 'oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('services.meta.app_id'),
            'client_secret' => config('services.meta.app_secret'),
            'fb_exchange_token' => $short,
        ])['access_token'];
    }

    /** @return list<array{id: string, name: string, access_token: string, picture: ?string, instagram: ?array{id: string, username: ?string, picture: ?string}}> */
    public function managedPages(string $userToken): array
    {
        $pages = [];
        $params = [
            'fields' => 'id,name,access_token,picture{url}'
                .(self::instagramEnabled() ? ',instagram_business_account{id,username,profile_picture_url}' : ''),
            'limit' => 100,
            'access_token' => $userToken,
        ];
        $url = 'me/accounts';

        do {
            $res = $this->call('get', $url, $params);
            foreach ($res['data'] ?? [] as $p) {
                if (empty($p['access_token'])) {
                    continue;
                }
                $pages[] = [
                    'id' => (string) $p['id'],
                    'name' => $p['name'],
                    'access_token' => $p['access_token'],
                    'picture' => $p['picture']['data']['url'] ?? null,
                    'instagram' => self::instagramFrom($p),
                ];
            }
            $after = $res['paging']['cursors']['after'] ?? null;
            $hasNext = isset($res['paging']['next']);
            $params['after'] = $after;
        } while ($hasNext && $after);

        return $pages;
    }

    /** Subscribe our app to the page's messaging (and comment) webhooks. */
    public function subscribePage(Page $page): void
    {
        $this->call('post', "{$page->page_id}/subscribed_apps", [
            'subscribed_fields' => implode(',', self::pageWebhookFields()),
            'access_token' => $page->access_token,
        ]);
    }

    /**
     * The app-level webhook subscriptions (objects, fields, callback URL) set in the Meta dashboard.
     *
     * @return list<array{object: string, callback_url: ?string, active: bool, fields: list<string>}>
     */
    public function appSubscriptions(): array
    {
        $appId = (string) config('services.meta.app_id');
        $res = $this->call('get', "{$appId}/subscriptions", [
            'access_token' => $appId.'|'.config('services.meta.app_secret'),
        ]);

        return array_map(fn (array $s) => [
            'object' => (string) ($s['object'] ?? ''),
            'callback_url' => $s['callback_url'] ?? null,
            'active' => (bool) ($s['active'] ?? false),
            'fields' => array_values(array_map(fn ($f) => is_array($f) ? (string) ($f['name'] ?? '') : (string) $f, $s['fields'] ?? [])),
        ], $res['data'] ?? []);
    }

    /**
     * For many pages at once (in parallel): the apps subscribed to each page's webhooks
     * and its linked Instagram account. A failed lookup is returned as a RuntimeException.
     *
     * @param  iterable<Page>  $pages
     * @return array<int, array{subscriptions: list<array{id: string, name: ?string, fields: list<string>}>|RuntimeException, instagram: array{id: string, username: ?string, picture: ?string}|null|RuntimeException}>
     */
    public function pageStatuses(iterable $pages, int $concurrency = 10): array
    {
        $version = config('services.meta.graph_version');
        $base = "https://graph.facebook.com/{$version}/";
        $result = [];

        foreach (collect($pages)->chunk($concurrency) as $chunk) {
            $responses = Http::pool(function (Pool $pool) use ($chunk, $base) {
                foreach ($chunk as $page) {
                    $pool->as("s{$page->id}")->acceptJson()->timeout(15)
                        ->get($base.$page->page_id.'/subscribed_apps', ['access_token' => $page->access_token]);
                    if (! self::instagramEnabled()) {
                        continue;
                    }
                    $pool->as("i{$page->id}")->acceptJson()->timeout(15)
                        ->get($base.$page->page_id, [
                            'fields' => 'instagram_business_account{id,username,profile_picture_url}',
                            'access_token' => $page->access_token,
                        ]);
                }
            });

            foreach ($chunk as $page) {
                $subs = self::poolResult($responses["s{$page->id}"] ?? null);
                $ig = self::instagramEnabled() ? self::poolResult($responses["i{$page->id}"] ?? null) : [];
                $result[$page->id] = [
                    'subscriptions' => $subs instanceof RuntimeException ? $subs : array_map(fn (array $a) => [
                        'id' => (string) ($a['id'] ?? ''),
                        'name' => $a['name'] ?? null,
                        'fields' => array_values($a['subscribed_fields'] ?? []),
                    ], $subs['data'] ?? []),
                    'instagram' => $ig instanceof RuntimeException ? $ig : self::instagramFrom($ig),
                ];
            }
        }

        return $result;
    }

    /**
     * Stop webhooks for many pages at once (in parallel). Failures are ignored: the
     * token may already be invalid, and webhooks of unknown pages are ignored anyway.
     *
     * @param  iterable<Page>  $pages
     */
    public function unsubscribePages(iterable $pages, int $concurrency = 10): void
    {
        $base = 'https://graph.facebook.com/'.config('services.meta.graph_version').'/';
        foreach (collect($pages)->chunk($concurrency) as $chunk) {
            Http::pool(function (Pool $pool) use ($chunk, $base) {
                foreach ($chunk as $page) {
                    $pool->acceptJson()->timeout(10)->delete(
                        $base.$page->page_id.'/subscribed_apps?'.http_build_query(['access_token' => $page->access_token])
                    );
                }
            });
        }
    }

    /** Body of a pooled response, or the error as a RuntimeException. */
    private static function poolResult(mixed $response): array|RuntimeException
    {
        if (! $response instanceof Response) {
            $detail = $response instanceof \Throwable ? $response->getMessage() : 'no response';

            return new RuntimeException('Could not reach Meta: '.$detail);
        }
        if ($response->failed()) {
            return new RuntimeException('Meta API error: '.($response->json('error.message') ?? $response->body()));
        }

        return $response->json() ?? [];
    }

    /**
     * The Instagram professional account linked to a Page, or null when none is linked.
     *
     * @return array{id: string, username: ?string, picture: ?string}|null
     */
    public function instagramAccount(Page $page): ?array
    {
        return self::instagramFrom($this->call('get', $page->page_id, [
            'fields' => 'instagram_business_account{id,username,profile_picture_url}',
            'access_token' => $page->access_token,
        ]));
    }

    /** @return array{id: string, username: ?string, picture: ?string}|null */
    private static function instagramFrom(array $page): ?array
    {
        $ig = $page['instagram_business_account'] ?? null;
        if (empty($ig['id'])) {
            return null;
        }

        return [
            'id' => (string) $ig['id'],
            'username' => $ig['username'] ?? null,
            'picture' => $ig['profile_picture_url'] ?? null,
        ];
    }

    /** @return array{name: ?string, pic: ?string} */
    public function customerProfile(Page $page, string $psid, string $channel = 'messenger'): array
    {
        try {
            $res = $this->call('get', $psid, [
                'fields' => $channel === 'instagram' ? 'name,username,profile_pic' : 'first_name,last_name,name,profile_pic',
                'access_token' => $page->access_token,
            ]);
        } catch (RuntimeException) {
            $res = [];
        }

        $name = $res['name'] ?? trim(($res['first_name'] ?? '').' '.($res['last_name'] ?? ''));
        if ($name === '' && ! empty($res['username'])) {
            $name = '@'.$res['username'];
        }
        if ($name === '' && $channel === 'messenger') {
            $name = $this->nameFromConversation($page, $psid);
        }

        return ['name' => $name ?: null, 'pic' => $res['profile_pic'] ?? null];
    }

    /**
     * The profile lookup needs Meta's "Business Asset User Profile Access" feature. The page's own
     * conversation list also has the customer's name, and only needs the messaging permissions.
     */
    private function nameFromConversation(Page $page, string $psid): ?string
    {
        try {
            $res = $this->call('get', $page->page_id.'/conversations', [
                'platform' => 'messenger',
                'user_id' => $psid,
                'fields' => 'participants',
                'access_token' => $page->access_token,
            ]);
        } catch (RuntimeException) {
            return null;
        }

        return self::participantNames($res)[$psid] ?? null;
    }

    /**
     * Customer names from the page's newest Messenger conversations, 100 per request.
     *
     * @return array<array-key, string> customer id => name
     */
    public function conversationNames(Page $page, int $maxRequests = 5): array
    {
        $names = [];
        $after = null;
        for ($i = 0; $i < $maxRequests; $i++) {
            $res = $this->call('get', $page->page_id.'/conversations', array_filter([
                'platform' => 'messenger',
                'fields' => 'participants',
                'limit' => 100,
                'after' => $after,
                'access_token' => $page->access_token,
            ]));
            $names += self::participantNames($res);
            $after = isset($res['paging']['next']) ? ($res['paging']['cursors']['after'] ?? null) : null;
            if (! $after) {
                break;
            }
        }

        return $names;
    }

    /** @return array<array-key, string> participant id => name */
    private static function participantNames(array $conversations): array
    {
        $names = [];
        foreach ($conversations['data'] ?? [] as $conversation) {
            foreach ($conversation['participants']['data'] ?? [] as $person) {
                $name = trim((string) ($person['name'] ?? ''));
                if (! empty($person['id']) && $name !== '') {
                    $names[(string) $person['id']] = $name;
                }
            }
        }

        return $names;
    }

    /**
     * Send a text reply. Long texts are split into several messages.
     * Messenger and Instagram use the same endpoint with the Page token.
     *
     * @return list<string> message ids
     */
    public function sendText(Page $page, string $psid, string $text, string $channel = 'messenger'): array
    {
        $parts = $channel === 'instagram'
            ? self::chunk($text, self::MAX_TEXT, self::MAX_TEXT_INSTAGRAM_BYTES)
            : self::chunk($text);

        $ids = [];
        foreach ($parts as $part) {
            $res = $this->call('post', 'me/messages', $this->envelope($psid, ['text' => $part], $channel), $page->access_token);
            $ids[] = $res['message_id'] ?? null;
        }

        return array_values(array_filter($ids));
    }

    /**
     * Send an image/video/file. Meta downloads it from the URL, so the URL must be public (https).
     *
     * @return string|null message id
     */
    public function sendAttachment(Page $page, string $psid, string $type, string $url, string $channel = 'messenger'): ?string
    {
        $allowed = $channel === 'instagram' ? ['image', 'video', 'audio'] : ['image', 'video', 'audio', 'file'];
        $payload = ['url' => $url];
        if ($channel !== 'instagram') {
            $payload['is_reusable'] = true; // Messenger only
        }

        $res = $this->call('post', 'me/messages', $this->envelope($psid, ['attachment' => [
            'type' => in_array($type, $allowed, true) ? $type : 'image',
            'payload' => $payload,
        ]], $channel), $page->access_token);

        return $res['message_id'] ?? null;
    }

    private function envelope(string $psid, array $message, string $channel): array
    {
        $body = ['recipient' => ['id' => $psid], 'message' => $message];
        if ($channel !== 'instagram') {
            $body['messaging_type'] = 'RESPONSE';
        }

        return $body;
    }

    /** Reply publicly to a comment. Returns the id of the new comment. */
    public function replyToComment(Page $page, string $commentId, string $text, string $channel): ?string
    {
        $edge = $channel === 'instagram' ? 'replies' : 'comments';

        return $this->call('post', "{$commentId}/{$edge}", ['message' => $text], $page->access_token)['id'] ?? null;
    }

    /**
     * Send the one private message Meta allows per comment (within 7 days).
     *
     * @return array{recipient_id: ?string, message_id: ?string}
     */
    public function privateReply(Page $page, string $commentId, string $text, string $channel): array
    {
        $sender = $channel === 'instagram' ? $page->ig_account_id : $page->page_id;
        $res = $this->call('post', "{$sender}/messages", [
            'recipient' => ['comment_id' => $commentId],
            'message' => ['text' => $text],
        ], $page->access_token);

        return [
            'recipient_id' => isset($res['recipient_id']) ? (string) $res['recipient_id'] : null,
            'message_id' => $res['message_id'] ?? null,
        ];
    }

    public function hideComment(Page $page, string $commentId, bool $hide, string $channel): void
    {
        $this->call('post', $commentId, [$channel === 'instagram' ? 'hide' : 'is_hidden' => $hide], $page->access_token);
    }

    public function deleteComment(Page $page, string $commentId): void
    {
        $this->call('delete', $commentId, ['access_token' => $page->access_token]);
    }

    /**
     * How many posts, and comments on them, Meta lets us read on a Page. Read only.
     *
     * @return array{posts: int, comments: int}
     */
    public function readableComments(Page $page): array
    {
        $posts = $this->call('get', "{$page->page_id}/feed", [
            'fields' => 'id,comments.limit(5){id,message,from}',
            'limit' => 10,
            'access_token' => $page->access_token,
        ])['data'] ?? [];

        return ['posts' => count($posts), 'comments' => array_sum(array_map(fn ($p) => count($p['comments']['data'] ?? []), $posts))];
    }

    /**
     * Text, link and picture of a post. Empty values when Meta does not allow reading it.
     *
     * @return array{message: ?string, permalink: ?string, picture_url: ?string}
     */
    public function post(Page $page, string $postId, string $channel): array
    {
        try {
            $res = $this->call('get', $postId, [
                'fields' => $channel === 'instagram'
                    ? 'caption,permalink,media_type,media_url,thumbnail_url'
                    : 'message,permalink_url,full_picture',
                'access_token' => $page->access_token,
            ]);
        } catch (RuntimeException) {
            return ['message' => null, 'permalink' => null, 'picture_url' => null];
        }

        return $channel === 'instagram' ? [
            'message' => $res['caption'] ?? null,
            'permalink' => $res['permalink'] ?? null,
            'picture_url' => $res['thumbnail_url'] ?? (($res['media_type'] ?? '') === 'VIDEO' ? null : ($res['media_url'] ?? null)),
        ] : [
            'message' => $res['message'] ?? null,
            'permalink' => $res['permalink_url'] ?? null,
            'picture_url' => $res['full_picture'] ?? null,
        ];
    }

    /** Show "typing..." to the customer. Failures are ignored. */
    public function typing(Page $page, string $psid, bool $on = true): void
    {
        try {
            $this->call('post', 'me/messages', [
                'recipient' => ['id' => $psid],
                'sender_action' => $on ? 'typing_on' : 'typing_off',
            ], $page->access_token);
        } catch (RuntimeException) {
            // cosmetic only
        }
    }

    /**
     * Split text into messages of at most $maxChars characters and, when given,
     * $maxBytes UTF-8 bytes (Devanagari letters take 3 bytes each). Splits at a
     * line break or space when one is close to the limit.
     *
     * @return list<string>
     */
    public static function chunk(string $text, int $maxChars = self::MAX_TEXT, ?int $maxBytes = null): array
    {
        $text = trim($text);
        $fits = fn (string $s) => mb_strlen($s) <= $maxChars && ($maxBytes === null || strlen($s) <= $maxBytes);
        if ($fits($text)) {
            return [$text];
        }

        $parts = [];
        while (! $fits($text)) {
            $limit = $maxChars;
            while (! $fits(mb_substr($text, 0, $limit))) {
                $limit--;
            }
            $slice = mb_substr($text, 0, $limit);
            $cut = max(mb_strrpos($slice, "\n") ?: 0, mb_strrpos($slice, ' ') ?: 0);
            if ($cut < $limit / 2) {
                $cut = $limit;
            }
            $parts[] = trim(mb_substr($text, 0, $cut));
            $text = trim(mb_substr($text, $cut));
        }
        if ($text !== '') {
            $parts[] = $text;
        }

        return $parts;
    }

    /** Verify the X-Hub-Signature-256 header Meta sends with every webhook. */
    public static function validSignature(string $payload, ?string $header): bool
    {
        $secret = (string) config('services.meta.app_secret');
        if ($secret === '' || ! $header || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $payload, $secret), $header);
    }

    private function call(string $method, string $path, array $data = [], ?string $token = null): array
    {
        $req = $this->http();
        if ($token) {
            $req = $req->withQueryParameters(['access_token' => $token]);
        }

        try {
            $res = match ($method) {
                'get' => $req->get($path, $data),
                'delete' => $req->delete($path.'?'.http_build_query($data)),
                default => $token ? $req->asJson()->post($path, $data) : $req->asForm()->post($path, $data),
            };
        } catch (ConnectionException $e) {
            // Network/SSL/timeout: report it like any other Meta error so callers handle it.
            throw new RuntimeException('Could not reach Meta: '.$e->getMessage(), 0, $e);
        }

        if ($res->failed()) {
            $message = $res->json('error.message') ?? $res->body();
            throw new MetaApiException("Meta API error: {$message}", array_filter([
                'code' => $res->json('error.code'),
                'subcode' => $res->json('error.error_subcode'),
                'type' => $res->json('error.type'),
                'user_message' => $res->json('error.error_user_msg'),
                'trace' => $res->json('error.fbtrace_id'),
                'http' => $res->status(),
            ], fn ($v) => $v !== null));
        }

        return $res->json() ?? [];
    }
}
