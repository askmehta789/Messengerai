@extends('layouts.app')
@section('title', 'Confirm your order')
@section('body-class', 'checkout-page')

@section('content')
<div class="checkout-wrap">
    <form method="post" action="{{ route('checkout.store', $link->token) }}" class="card checkout-card">
        @csrf
        <img src="{{ asset('images/logo-mark.png') }}" class="checkout-logo" alt="{{ $link->page->name }}">
        <h1>Confirm your order</h1>
        <p class="muted">{{ $link->page->name }} needs your delivery details to confirm this order.</p>

        @if ($items->isNotEmpty())
        <div class="checkout-items">
            @foreach ($items as $item)
                <div class="checkout-item">
                    <span>{{ $item['name'] }} &times; {{ $item['qty'] }}</span>
                    <span>{{ \App\Models\Order::money($item['unit_price'] * $item['qty']) }}</span>
                </div>
            @endforeach
        </div>
        @endif

        <label>Full name
            <input name="name" required autofocus value="{{ old('name') }}" placeholder="Your full name">
        </label>
        <label>Phone number
            <input name="phone" required inputmode="tel" value="{{ old('phone') }}" placeholder="98XXXXXXXX">
        </label>
        <label>Delivery address
            <textarea name="address" rows="2" required placeholder="Tole, ward, landmark">{{ old('address') }}</textarea>
        </label>
        <label>City
            <input name="city" value="{{ old('city') }}" placeholder="Kathmandu">
        </label>

        @error('name')<p class="error">{{ $message }}</p>@enderror
        @error('phone')<p class="error">{{ $message }}</p>@enderror
        @error('address')<p class="error">{{ $message }}</p>@enderror

        <button class="btn btn-primary btn-block" style="margin-top:8px">Confirm order</button>
        <p class="muted checkout-note">Payment: {{ \App\Models\Order::PAYMENT_METHODS[$link->payment_method] ?? $link->payment_method }}</p>
    </form>
</div>
@endsection
