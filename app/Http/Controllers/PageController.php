<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\WebhookLog;
use App\Services\Diagnostics;
use App\Services\MetaGraph;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class PageController extends Controller
{
    public function index()
    {
        return view('pages', [
            'pages' => Page::withCount('conversations')->with(['users:id,name', 'group:id,name'])->orderBy('name')->get(),
            'metaReady' => config('services.meta.app_id') && config('services.meta.app_secret'),
            'webhookUrl' => route('webhook.receive'),
            'callbackUrl' => route('pages.callback'),
            'verifyToken' => config('services.meta.verify_token'),
        ]);
    }

    /** Step-by-step check of why messages may not be arriving, plus recent webhook activity. */
    public function diagnostics(Diagnostics $diagnostics)
    {
        return view('diagnostics', [
            'checks' => collect($diagnostics->run())->groupBy('group'),
            'logs' => WebhookLog::latest('id')->limit(50)->get(),
        ]);
    }

    public function connect(Request $request, MetaGraph $graph)
    {
        if (! config('services.meta.app_id') || ! config('services.meta.app_secret')) {
            return back()->with('error', 'Set META_APP_ID and META_APP_SECRET in the .env file first.');
        }

        $state = Str::random(40);
        $request->session()->put('meta_oauth_state', $state);

        return redirect()->away($graph->loginUrl(route('pages.callback'), $state));
    }

    public function callback(Request $request, MetaGraph $graph)
    {
        $expected = $request->session()->pull('meta_oauth_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('pages.index')->with('error', 'Facebook login expired. Please try again.');
        }
        if ($request->filled('error')) {
            return redirect()->route('pages.index')->with('error', 'Facebook login was cancelled: '.$request->query('error_description', $request->query('error')));
        }

        try {
            $userToken = $graph->userTokenFromCode((string) $request->query('code'), route('pages.callback'));
            $managed = $graph->managedPages($userToken);
        } catch (RuntimeException $e) {
            return redirect()->route('pages.index')->with('error', $e->getMessage());
        }

        if ($managed === []) {
            return redirect()->route('pages.index')->with('error', 'No pages were shared. Make sure you select your pages in the Facebook dialog.');
        }

        $connected = 0;
        $instagram = 0;
        $errors = [];
        foreach ($managed as $p) {
            $ig = $p['instagram'] ?? null;
            $page = Page::updateOrCreate(['page_id' => $p['id']], [
                'name' => $p['name'],
                'access_token' => $p['access_token'],
                'picture_url' => $p['picture'],
                'ig_account_id' => $ig['id'] ?? null,
                'ig_username' => $ig['username'] ?? null,
                'ig_picture_url' => $ig['picture'] ?? null,
            ]);
            $instagram += $ig ? 1 : 0;
            try {
                $graph->subscribePage($page);
                $page->update(['subscribed' => true, 'last_error' => null]);
                $connected++;
            } catch (RuntimeException $e) {
                $page->update(['subscribed' => false, 'last_error' => $e->getMessage()]);
                $errors[] = "{$page->name}: {$e->getMessage()}";
            }
        }

        $redirect = redirect()->route('pages.index')->with('status', "Connected {$connected} page(s) and {$instagram} Instagram account(s).");

        return $errors ? $redirect->with('error', implode(' | ', $errors)) : $redirect;
    }

    public function update(Request $request, Page $page)
    {
        $data = $request->validate([
            'ai_instructions' => ['sometimes', 'nullable', 'string', 'max:30000'],
        ]);
        // The AI switch is a real checkbox now: present only when that form submits,
        // and absent (not "0") when switched off, so it needs its own explicit check.
        if ($request->has('ai_toggle')) {
            $data['ai_enabled'] = $request->boolean('ai_enabled');
        }
        $page->update($data);

        return back()->with('status', "Saved settings for {$page->name}.");
    }

    /** Re-subscribe the webhook and re-read which Instagram account is linked to the page. */
    public function resubscribe(Page $page, MetaGraph $graph)
    {
        try {
            $graph->subscribePage($page);
            $ig = $graph->instagramAccount($page);
            $page->update([
                'subscribed' => true,
                'last_error' => null,
                'ig_account_id' => $ig['id'] ?? null,
                'ig_username' => $ig['username'] ?? null,
                'ig_picture_url' => $ig['picture'] ?? null,
            ]);
        } catch (RuntimeException $e) {
            $page->update(['subscribed' => false, 'last_error' => $e->getMessage()]);

            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $page->ig_account_id
            ? "{$page->name} and Instagram @{$page->ig_username} are receiving messages."
            : "{$page->name} is receiving messages. No Instagram account is linked to this page.");
    }

    public function destroy(Page $page, MetaGraph $graph)
    {
        try {
            $graph->unsubscribePage($page);
        } catch (RuntimeException) {
            // Token may already be invalid; remove locally anyway.
        }
        $page->delete();

        return back()->with('status', "Disconnected {$page->name}.");
    }
}
