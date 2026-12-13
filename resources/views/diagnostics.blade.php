@extends('layouts.app')
@section('title', 'Diagnostics')

@php
    use App\Services\Diagnostics;
    $all = $checks->flatten(1);
    $failed = $all->where('status', Diagnostics::FAIL)->count();
    $warned = $all->where('status', Diagnostics::WARN)->count();
    $icons = [Diagnostics::OK => '✓', Diagnostics::FAIL => '✕', Diagnostics::WARN => '!'];
    $results = [
        'processed' => ['Delivered', 'tag-ok'],
        'ignored' => ['Ignored', 'tag-muted'],
        'invalid_signature' => ['Rejected: bad signature', 'tag-human'],
        'error' => ['Error', 'tag-human'],
        'verified' => ['URL verified', 'tag-ok'],
        'verify_failed' => ['Verify token wrong', 'tag-human'],
    ];
@endphp

@section('content')
<main class="container">
    <div class="page-head">
        <div>
            <a href="{{ route('pages.index') }}" class="muted">← Pages</a>
            <h1>Why aren't messages arriving?</h1>
            <p class="muted">These checks read your live setup from Meta. Fix the first red item, then click <strong>Check again</strong>.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('pages.diagnostics') }}">↻ Check again</a>
    </div>

    <div @class(['card', 'diag-summary', 'diag-fail' => $failed, 'diag-warn' => ! $failed && $warned, 'diag-ok' => ! $failed && ! $warned])>
        @if ($failed)
            <strong>{{ $failed }} {{ Str::plural('problem', $failed) }} found.</strong> Messages can't reach the inbox until {{ $failed > 1 ? 'they are' : 'it is' }} fixed.
        @elseif ($warned)
            <strong>No blocking problems.</strong> Check the {{ $warned }} {{ Str::plural('item', $warned) }} marked “!”. If messages still don't arrive, see “Still nothing?” below.
        @else
            <strong>Everything checks out.</strong> Send a test message and watch “Recent webhooks” below.
        @endif
    </div>

    @foreach ($checks as $group => $items)
        <section class="card diag-group">
            <h2>{{ $group }}</h2>
            <ul class="diag-list">
                @foreach ($items as $check)
                    <li class="diag-item s-{{ $check['status'] }}">
                        <span class="diag-icon" aria-label="{{ $check['status'] }}">{{ $icons[$check['status']] }}</span>
                        <div>
                            <strong>{{ $check['label'] }}</strong>
                            @if ($check['detail'])<div class="muted small diag-detail">{{ $check['detail'] }}</div>@endif
                            @if ($check['fix'] && $check['status'] !== Diagnostics::OK)<div class="diag-fix">👉 {{ $check['fix'] }}</div>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    <section class="card">
        <h2>Recent webhooks <small class="muted">what Meta actually sent to this inbox (newest first)</small></h2>
        @if ($logs->isEmpty())
            <p class="muted">Nothing received yet. Send a message to your Page or Instagram account from another account, wait a few seconds, then click <strong>Check again</strong>.</p>
        @else
            <div class="table-scroll">
            <table class="table">
                <thead><tr><th>When</th><th>Type</th><th>Result</th><th>Account → page</th><th>Events</th></tr></thead>
                <tbody>
                @foreach ($logs as $log)
                    @php [$label, $class] = $results[$log->result] ?? [$log->result, 'tag-muted']; @endphp
                    <tr>
                        <td class="small" title="{{ $log->created_at }}">{{ $log->created_at->diffForHumans() }}</td>
                        <td class="small">{{ ['page' => 'Messenger', 'instagram' => 'Instagram'][$log->object] ?? ($log->object ?? '–') }}</td>
                        <td><span class="tag {{ $class }}">{{ $label }}</span>
                            @if ($log->detail)<div class="muted small">{{ $log->detail }}</div>@endif
                        </td>
                        <td class="small">
                            @foreach ($log->entries ?? [] as $entry)
                                <div>{{ $entry['id'] }} → {!! $entry['page'] ? e($entry['page']) : '<span class="error">not connected</span>' !!}</div>
                            @endforeach
                        </td>
                        <td class="small">
                            @foreach ($log->entries ?? [] as $entry)
                                <div>{{ implode(', ', $entry['events'] ?? []) ?: '–' }}</div>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </section>

    <section class="card setup">
        <h2>Still nothing?</h2>
        <ol>
            <li><strong>Development mode:</strong> until App Review is approved, Meta only delivers messages <em>sent by people who have a role on your Meta app</em>. Add the Facebook account you test with under developers.facebook.com → your app → <strong>App roles → Roles</strong> (it must accept the invite). For Instagram, the Facebook account that owns the sending Instagram account needs the role. Messages from other people are not delivered and never appear in “Recent webhooks”.</li>
            <li><strong>Test with a different account</strong> from the page/Instagram account itself. Messages you send to yourself are not delivered.</li>
            <li><strong>Instagram:</strong> “Allow access to messages” must be on in the Instagram app (Settings → Messages and story replies → Message controls → Connected tools).</li>
            <li><strong>Meta's own test:</strong> in the Meta dashboard webhook settings, click <strong>Test</strong> next to the “messages” field. A row should appear above within a few seconds (it shows as “Ignored”, because the test uses a fake page id). If no row appears, the callback URL or SSL is the problem.</li>
            <li>If you changed <code>.env</code>, run <code>php artisan config:cache</code> on the server.</li>
        </ol>
    </section>
</main>
@endsection
