<div class="example-card" data-id="{{ $example->id }}">
    <div class="example-q">🗨️ {{ $example->customer_message }}</div>
    <div class="example-a">✅ {{ $example->correct_answer }}</div>
    <div class="example-meta">
        <span class="tag scope-tag">{{ $example->page?->name ?? 'All pages' }}</span>
        <button type="button" class="btn btn-ghost btn-sm" data-action="delete-example">Delete</button>
    </div>
</div>
