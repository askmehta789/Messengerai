@extends('layouts.app')
@section('title', 'Dashboard')

@php
    use App\Models\Order;
    $isAdmin = auth()->user()->isAdmin();
@endphp

@section('content')
<main class="container container-wide">
    <div class="page-head">
        <div>
            <h1>Dashboard</h1>
            <p class="muted">Today's activity across your inbox and orders.</p>
        </div>
        <{{ $isAdmin ? 'a' : 'span' }} class="ai-pill {{ $aiConfigured ? 'on' : 'off' }}" @if ($isAdmin) href="{{ route('settings') }}" title="Change in AI settings" @endif>
            <span class="pulse"></span>
            @if ($aiConfigured)
                <span><strong>AI on</strong> &middot; {{ $aiModel }}</span>
            @else
                <span><strong>AI off</strong> &middot; {{ $aiMasterOff ? 'turned off in settings' : ($isAdmin ? 'add an API key' : 'ask an admin') }}</span>
            @endif
        </{{ $isAdmin ? 'a' : 'span' }}>
    </div>

    <h2 class="dash-sub">Inbox today</h2>
    <div class="kpis">
        <a class="kpi kpi-link" href="{{ route('inbox') }}">
            <span class="kpi-top"><span class="kpi-label">Messages</span><span class="kpi-icon c-blue">💬</span></span>
            <span class="kpi-num c-blue">{{ number_format($stats['today_in']) }}</span>
            <span class="kpi-sub">from customers today</span>
        </a>
        <div class="kpi">
            <span class="kpi-top"><span class="kpi-label">AI replies</span><span class="kpi-icon c-purple">✨</span></span>
            <span class="kpi-num c-purple">{{ number_format($stats['today_ai']) }}</span>
            <span class="kpi-sub">answered automatically</span>
        </div>
        <div class="kpi">
            <span class="kpi-top"><span class="kpi-label">Team replies</span><span class="kpi-icon c-teal">🎧</span></span>
            <span class="kpi-num c-teal">{{ number_format($stats['today_team']) }}</span>
            <span class="kpi-sub">answered by your team</span>
        </div>
        <a class="kpi kpi-link" href="{{ route('inbox') }}?filter=human">
            <span class="kpi-top"><span class="kpi-label">Need a human</span><span class="kpi-icon c-red">🙋</span></span>
            <span class="kpi-num c-red">{{ number_format($stats['human']) }}</span>
            <span class="kpi-sub">waiting for a reply →</span>
        </a>
        <a class="kpi kpi-link" href="{{ route('inbox') }}?filter=unread">
            <span class="kpi-top"><span class="kpi-label">Unread</span><span class="kpi-icon c-orange">✉️</span></span>
            <span class="kpi-num c-orange">{{ number_format($stats['unread']) }}</span>
            <span class="kpi-sub">open conversations →</span>
        </a>
    </div>

    <h2 class="dash-sub">Orders today</h2>
    <div class="kpis">
        <a class="kpi kpi-link" href="{{ route('orders.index', ['range' => 'today']) }}">
            <span class="kpi-top"><span class="kpi-label">Orders</span><span class="kpi-icon c-blue">🧾</span></span>
            <span class="kpi-num c-blue">{{ number_format($stats['orders_today']) }}</span>
            <span class="kpi-sub">placed today →</span>
        </a>
        <div class="kpi">
            <span class="kpi-top"><span class="kpi-label">Sales</span><span class="kpi-icon c-green">💰</span></span>
            <span class="kpi-num c-green">{{ Order::money($stats['sales_today']) }}</span>
            <span class="kpi-sub">excl. cancelled &amp; returned</span>
        </div>
        <a class="kpi kpi-link" href="{{ route('orders.index', ['status' => 'pending']) }}">
            <span class="kpi-top"><span class="kpi-label">To confirm</span><span class="kpi-icon c-orange">⏳</span></span>
            <span class="kpi-num c-orange">{{ number_format($stats['pending_orders']) }}</span>
            <span class="kpi-sub">pending orders →</span>
        </a>
    </div>

    <div class="dash-grid">
        <section class="card">
            <h2>Recent orders</h2>
            @forelse ($recentOrders as $order)
                <a class="mini-order" href="{{ route('orders.edit', $order) }}">
                    <span>
                        <strong>{{ $order->number }}</strong>
                        <span class="muted">{{ $order->customer_name }}</span>
                        @if ($order->page)
                            <span class="page-chip page-chip-hl" style="--h:{{ crc32($order->page->name) % 360 }}">{{ $order->page->name }}</span>
                        @endif
                    </span>
                    <span class="mini-order-right">
                        <strong>{{ Order::money($order->total) }}</strong>
                        <span class="status-badge s-{{ $order->status }}"><span class="status-dot s-{{ $order->status }}"></span>{{ Order::STATUSES[$order->status] ?? $order->status }}</span>
                    </span>
                </a>
            @empty
                <p class="muted">No orders yet.</p>
            @endforelse
            <a href="{{ route('orders.index') }}" class="small" style="display:inline-block;margin-top:8px">See all orders &rarr;</a>
        </section>

        <section class="card">
            <h2>Quick links</h2>
            <div class="dash-links">
                <a class="dash-link" href="{{ route('inbox') }}"><span class="dash-link-icon">💬</span> Inbox</a>
                <a class="dash-link" href="{{ route('orders.index') }}"><span class="dash-link-icon">🧾</span> Orders</a>
                <a class="dash-link" href="{{ route('products.index') }}"><span class="dash-link-icon">📦</span> Products</a>
                @if ($isAdmin)
                    <a class="dash-link" href="{{ route('groups.index') }}"><span class="dash-link-icon">👥</span> Groups</a>
                    <a class="dash-link" href="{{ route('pages.index') }}"><span class="dash-link-icon">📄</span> Pages</a>
                    <a class="dash-link" href="{{ route('training') }}"><span class="dash-link-icon">🎓</span> Train AI</a>
                @endif
            </div>
        </section>
    </div>
</main>
@endsection
