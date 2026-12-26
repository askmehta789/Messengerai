<nav class="train-tabs" aria-label="What to train">
    <a @class(['chip', 'active' => request()->routeIs('training')]) href="{{ route('training') }}">💬 Replies</a>
    <a @class(['chip', 'active' => request()->routeIs('training.followups')]) href="{{ route('training.followups') }}">🔔 Follow-ups</a>
</nav>
