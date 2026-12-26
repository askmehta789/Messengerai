<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\WebhookLog;
use App\Services\Diagnostics;
use App\Services\MetaGraph;
use App\Services\PageRemover;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class PageController extends Controller
{
    public function index()
    {
        return view('pages', [
            'pages' => Page::withCount(['conversations', 'orders'])->with(['users:id,name', 'group:id,name'])->orderBy('name')->get(),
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
        // Keep the last few attempts: a second tab or a double click must not cancel the first login.
        $states = $this->loginStates($request) + [$state => time()];
        $request->session()->put('meta_oauth_states', array_slice($states, -5, null, true));

        return redirect()->away($graph->loginUrl(route('pages.callback'), $state));
    }

    public function callback(Request $request, MetaGraph $graph)
    {
        $states = $this->loginStates($request);
        $state = $request->query('state');
        if (! is_string($state) || ! isset($states[$state])) {
            return redirect()->route('pages.index')->with('error', 'Facebook login expired. Click Connect pages to try again.');
        }
        unset($states[$state]); // each attempt works once
        $request->session()->put('meta_oauth_states', $states);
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
            ] + $this->instagramFields($ig));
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

        $redirect = redirect()->route('pages.index')->with('status', "Connected {$connected} page(s)"
            .(MetaGraph::instagramEnabled() ? " and {$instagram} Instagram account(s)" : '').'.');

        // Facebook shares only the pages ticked in its dialog and silently reuses the last selection.
        $missing = Page::whereNotIn('page_id', array_column($managed, 'id'))->count();
        if ($missing) {
            $errors[] = "Facebook shared only ".count($managed)." page(s). {$missing} other page(s) in this inbox were not included, so replies may fail on them. "
                .'Click Connect pages, choose “Edit settings” on Facebook (not “Continue”) and tick all your pages. Pages managed by another Facebook account must be connected from that account.';
        }

        return $errors ? $redirect->with('error', implode(' | ', $errors)) : $redirect;
    }

    /** @return array<string, int> Facebook login attempts started in the last hour: state => start time */
    private function loginStates(Request $request): array
    {
        return array_filter((array) $request->session()->get('meta_oauth_states', []), fn ($at) => $at > time() - 3600);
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
        if ($request->has('followups_toggle')) {
            $data['followups_enabled'] = $request->boolean('followups_enabled');
        }
        $page->update($data);

        return back()->with('status', "Saved settings for {$page->name}.");
    }

    /** Re-subscribe the webhook and re-read which Instagram account is linked to the page. */
    public function resubscribe(Page $page, MetaGraph $graph)
    {
        try {
            $graph->subscribePage($page);
            $ig = MetaGraph::instagramEnabled() ? $graph->instagramAccount($page) : null;
            $page->update(['subscribed' => true, 'last_error' => null] + $this->instagramFields($ig));
        } catch (RuntimeException $e) {
            $page->update(['subscribed' => false, 'last_error' => $e->getMessage()]);

            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', match (true) {
            ! MetaGraph::instagramEnabled() => "{$page->name} is receiving messages.",
            (bool) $page->ig_account_id => "{$page->name} and Instagram @{$page->ig_username} are receiving messages.",
            default => "{$page->name} is receiving messages. No Instagram account is linked to this page.",
        });
    }

    public function destroy(Page $page, PageRemover $remover)
    {
        return $this->removed($remover->remove(collect([$page])));
    }

    /** Remove many pages at once. Pages with orders are kept unless deleting orders was ticked. */
    public function bulkDestroy(Request $request, PageRemover $remover)
    {
        $data = $request->validate([
            'pages' => ['required', 'array'],
            'pages.*' => ['integer'],
            'confirm' => ['required', 'in:REMOVE'],
        ], [
            'pages.required' => 'Tick at least one page to remove.',
            'confirm.*' => 'Type REMOVE to confirm.',
        ]);

        return $this->removed($remover->remove(
            Page::whereIn('id', $data['pages'])->get(),
            $request->boolean('delete_orders'),
        ));
    }

    /** @param array{removed: int, kept: list<string>, hidden_products: int} $result */
    private function removed(array $result)
    {
        $redirect = redirect()->route('pages.index');
        if ($result['removed']) {
            $redirect->with('status', "Removed {$result['removed']} page(s)."
                .($result['hidden_products'] ? " {$result['hidden_products']} product(s) that belonged only to them are now hidden." : ''));
        }
        if ($result['kept']) {
            $redirect->with('error', 'Kept '.count($result['kept']).' page(s) that have orders: '.implode(', ', $result['kept'])
                .'. To remove them too, select them and tick “Also delete their orders”.');
        }

        return $redirect;
    }

    /** Instagram columns to save; nothing while Instagram is off, so a saved link is not wiped. */
    private function instagramFields(?array $ig): array
    {
        return MetaGraph::instagramEnabled() ? [
            'ig_account_id' => $ig['id'] ?? null,
            'ig_username' => $ig['username'] ?? null,
            'ig_picture_url' => $ig['picture'] ?? null,
        ] : [];
    }
}
