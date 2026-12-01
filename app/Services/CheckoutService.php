<?php

namespace App\Services;

use App\Models\CheckoutLink;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Sends customers a link to a delivery-details form, then turns the submission into an order. */
class CheckoutService
{
    public function __construct(private OrderService $orders, private ReplySender $sender) {}

    /**
     * Create a checkout link from the AI's [CHECKOUT_FORM: {...}] marker.
     * Returns null when the items are invalid, or a link was already sent recently.
     */
    public function createFromAi(Conversation $conversation, array $payload): ?CheckoutLink
    {
        $products = Product::forPage($conversation->page_id)->get()->keyBy('id');
        $items = [];
        foreach ((array) ($payload['items'] ?? []) as $row) {
            $product = $products->get((int) ($row['product'] ?? 0));
            if ($product) {
                $items[] = ['product' => $product->id, 'qty' => max(1, min(100, (int) ($row['qty'] ?? 1)))];
            }
        }
        if ($items === []) {
            return null;
        }

        // Don't spam a new link if the AI repeats the marker for the same order.
        $alreadySent = $conversation->checkoutLinks()
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subHours(2))
            ->exists();
        if ($alreadySent) {
            return null;
        }

        $payment = strtolower((string) ($payload['payment'] ?? 'cod'));

        return CheckoutLink::create([
            'token' => Str::random(40),
            'conversation_id' => $conversation->id,
            'page_id' => $conversation->page_id,
            'items' => $items,
            'payment_method' => array_key_exists($payment, Order::PAYMENT_METHODS) ? $payment : 'cod',
            'expires_at' => now()->addDays(2),
        ]);
    }

    /** @param array{name: string, phone: string, address: string, city?: ?string} $customer */
    public function submit(CheckoutLink $link, array $customer): Order
    {
        $conversation = $link->conversation;
        $items = $link->resolvedItems()->map(fn (array $i) => [
            'product_id' => null,
            'name' => $i['name'],
            'unit_price' => $i['unit_price'],
            'quantity' => $i['qty'],
        ])->all();

        $order = $this->orders->save(new Order(['conversation_id' => $conversation->id, 'source' => 'ai']), [
            'customer_name' => mb_substr(trim($customer['name']), 0, 150),
            'phone' => trim($customer['phone']),
            'address' => mb_substr(trim($customer['address']), 0, 1000),
            'city' => isset($customer['city']) ? mb_substr(trim((string) $customer['city']), 0, 100) : null,
            'payment_method' => $link->payment_method,
            'notes' => 'Customer filled their own delivery details via the checkout form.',
            'items' => $items,
        ], $link->page_id);

        $this->orders->markConversation($conversation, $order->customer_name);

        $link->update([
            'status' => 'submitted',
            'order_id' => $order->id,
            'customer_name' => $order->customer_name,
            'phone' => $order->phone,
            'address' => $order->address,
            'city' => $order->city,
            'submitted_at' => now(),
        ]);

        // The order is already saved at this point; a failed send must not turn
        // into a 500 for the customer or make them think the order didn't go through.
        try {
            $this->sender->send($conversation, $order->confirmationText(), 'ai');
        } catch (Throwable $e) {
            Log::error('Checkout confirmation send failed', ['order' => $order->id, 'error' => $e->getMessage()]);
        }

        return $order;
    }
}
