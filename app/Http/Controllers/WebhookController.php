<?php

namespace App\Http\Controllers;

use App\Models\WebhookLog;
use App\Services\MessengerWebhook;
use App\Services\MetaGraph;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    /** Meta calls this once when you save the webhook URL in the app dashboard. */
    public function verify(Request $request)
    {
        $token = (string) config('services.meta.verify_token');

        if ($request->query('hub_mode') === 'subscribe'
            && $token !== ''
            && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            WebhookLog::record(null, 'verified', [], 'Meta verified the callback URL.');

            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        if ($request->query('hub_mode') === 'subscribe') {
            WebhookLog::record(null, 'verify_failed', [], $token === ''
                ? 'META_VERIFY_TOKEN is empty in .env (or run php artisan config:cache).'
                : 'The verify token typed in the Meta dashboard does not match META_VERIFY_TOKEN.');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, MessengerWebhook $webhook)
    {
        $raw = $request->getContent();
        $payload = json_decode($raw, true, 512, JSON_BIGINT_AS_STRING) ?? [];
        $object = is_string($payload['object'] ?? null) ? $payload['object'] : null;

        if (! MetaGraph::validSignature($raw, $request->header('X-Hub-Signature-256'))) {
            Log::warning('Rejected webhook with invalid signature');
            WebhookLog::record($object, 'invalid_signature', [], $request->header('X-Hub-Signature-256')
                ? 'The signature does not match META_APP_SECRET.'
                : 'No signature header: the request did not come from Meta.');

            return response('Invalid signature', 403);
        }

        try {
            $summary = $webhook->handle($payload);
            $matched = collect($summary)->contains(fn ($e) => $e['page'] !== null);
            // The page feed also reports every like, share and post, and customers read messages
            // all the time: acknowledge those without
            // logging, or they would push the useful entries out of the log.
            $events = collect($summary)->pluck('events')->flatten();
            if ($events->isNotEmpty() && $events->every(fn ($e) => in_array($e, ['change:feed', 'read'], true))) {
                return response('EVENT_RECEIVED', 200);
            }
            WebhookLog::record($object, $matched ? 'processed' : 'ignored', $summary,
                $matched ? null : ($summary === [] ? 'Not a Page or Instagram messaging event.' : 'No connected page matches this account id.'));
        } catch (\Throwable $e) {
            // Always acknowledge, otherwise Meta keeps retrying and may disable the webhook.
            Log::error('Webhook processing failed', ['error' => $e->getMessage()]);
            WebhookLog::record($object, 'error', [], $e->getMessage());
        }

        return response('EVENT_RECEIVED', 200);
    }
}
