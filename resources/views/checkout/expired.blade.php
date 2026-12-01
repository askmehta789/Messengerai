@extends('layouts.app')
@section('title', 'Link expired')
@section('body-class', 'checkout-page')

@section('content')
<div class="checkout-wrap">
    <div class="card checkout-card checkout-result">
        <div class="empty-art">⏱</div>
        <h1>This link has expired</h1>
        <p class="muted">Please message {{ $link->page->name }} on Messenger and ask for a new checkout link.</p>
    </div>
</div>
@endsection
