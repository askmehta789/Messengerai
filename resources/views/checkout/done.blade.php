@extends('layouts.app')
@section('title', 'Order confirmed')
@section('body-class', 'checkout-page')

@section('content')
<div class="checkout-wrap">
    <div class="card checkout-card checkout-result">
        <div class="empty-art">✅</div>
        <h1>Thank you, {{ $link->customer_name }}!</h1>
        <p class="muted">Your order has been confirmed. We've sent the details to your Messenger chat &mdash; you can close this page now.</p>
    </div>
</div>
@endsection
