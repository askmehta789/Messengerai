<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\Setting;
use App\Services\Ai\AiResponder;
use Illuminate\Http\Request;

/** The landing page: an at-a-glance overview of today's inbox activity and orders. */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $today = now()->startOfDay();

        $conversations = Conversation::visibleTo($user);
        $messages = Message::whereIn('conversation_id', Conversation::visibleTo($user)->select('id'))
            ->where('created_at', '>=', $today);
        $out = (clone $messages)->where('direction', 'out')->where('status', 'sent');

        $orders = Order::visibleTo($user);
        $ordersToday = (clone $orders)->where('created_at', '>=', $today);
        $salesToday = (clone $ordersToday)->whereIn('status', Order::COUNTED)->sum('total');

        $provider = Setting::get('ai_provider');

        return view('dashboard', [
            'stats' => [
                'today_in' => (clone $messages)->where('direction', 'in')->count(),
                'today_ai' => (clone $out)->where('sender_type', 'ai')->count(),
                'today_team' => (clone $out)->whereIn('sender_type', ['agent', 'business_suite'])->count(),
                'unread' => (clone $conversations)->where('unread_count', '>', 0)->where('status', '!=', 'done')->count(),
                'human' => (clone $conversations)->where('needs_human', true)->count(),
                'orders_today' => (clone $ordersToday)->count(),
                'sales_today' => (float) $salesToday,
                'pending_orders' => (clone $orders)->where('status', 'pending')->count(),
            ],
            'recentOrders' => (clone $orders)->with(['page:id,name', 'user:id,name'])->latest('id')->limit(6)->get(),
            'aiConfigured' => AiResponder::configured() && Setting::get('ai_master_enabled') === '1',
            'aiMasterOff' => AiResponder::configured() && Setting::get('ai_master_enabled') !== '1',
            'aiLabel' => AiResponder::PROVIDERS[$provider] ?? $provider,
            'aiModel' => Setting::get('ai_model') ?: (AiResponder::MODEL_SUGGESTIONS[$provider][0] ?? ''),
        ]);
    }
}
