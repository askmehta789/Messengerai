<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class CheckoutLink extends Model
{
    protected $fillable = [
        'token', 'conversation_id', 'page_id', 'items', 'payment_method', 'status',
        'order_id', 'customer_name', 'phone', 'address', 'city', 'submitted_at', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'submitted_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected $attributes = [
        'status' => 'pending',
        'payment_method' => 'cod',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** The stored {product, qty} items resolved against today's products, for display. */
    public function resolvedItems(): Collection
    {
        $products = Product::whereIn('id', collect($this->items)->pluck('product'))->get()->keyBy('id');

        return collect($this->items)
            ->map(function (array $row) use ($products) {
                $product = $products->get((int) ($row['product'] ?? 0));

                return $product ? [
                    'name' => $product->name,
                    'unit_price' => $product->unitPrice(),
                    'qty' => max(1, (int) ($row['qty'] ?? 1)),
                ] : null;
            })
            ->filter()
            ->values();
    }
}
