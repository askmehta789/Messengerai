<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Product;
use Illuminate\Support\Collection;

/** Sends saved product photos and videos into a chat. */
class ProductPhotos
{
    private const PER_PRODUCT = 3;

    public function __construct(private ReplySender $sender) {}

    /**
     * @param  list<int>  $productIds
     * @param  'photo'|'video'|null  $kind  only this kind; null sends both
     * @return int how many Meta accepted
     */
    public function send(Conversation $conversation, array $productIds, ?string $kind = null): int
    {
        $sent = 0;
        foreach ($this->products($conversation)->whereIn('id', $productIds) as $product) {
            foreach (self::ofKind($product, $kind)->take(self::PER_PRODUCT) as $media) {
                $sent += $this->sender->sendMedia($conversation, $media->type, $media->url(), 'ai')->status === 'sent' ? 1 : 0;
            }
        }

        return $sent;
    }

    /** The one product of this page that has such media; null when there is none or a choice to make. */
    public function only(Conversation $conversation, string $kind): ?int
    {
        // A page with several products: the customer may mean one without photos.
        $products = $this->products($conversation);

        return $products->count() === 1 && self::ofKind($products->first(), $kind)->isNotEmpty() ? $products->first()->id : null;
    }

    private function products(Conversation $conversation): Collection
    {
        return Product::forPage($conversation->page_id)->where('active', true)->with('media')->orderBy('id')->get();
    }

    private static function ofKind(Product $product, ?string $kind): Collection
    {
        return match ($kind) {
            'photo' => $product->media->where('type', 'image'),
            'video' => $product->media->where('type', 'video'),
            default => $product->media,
        };
    }
}
