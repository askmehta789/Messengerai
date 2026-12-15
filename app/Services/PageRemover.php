<?php

namespace App\Services;

use App\Models\Page;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Removes connected pages. Deleting a page also deletes its conversations, messages
 * and orders (database cascade), so pages with orders are kept unless asked otherwise.
 */
class PageRemover
{
    public function __construct(private MetaGraph $graph) {}

    /**
     * @param  Collection<int, Page>  $pages
     * @return array{removed: int, kept: list<string>, hidden_products: int}
     */
    public function remove(Collection $pages, bool $deleteOrders = false): array
    {
        $kept = collect();
        if (! $deleteOrders) {
            $withOrders = Page::whereIn('id', $pages->pluck('id'))->has('orders')->pluck('id');
            [$kept, $pages] = $pages->partition(fn (Page $p) => $withOrders->contains($p->id));
        }

        $hidden = 0;
        if ($pages->isNotEmpty()) {
            $this->graph->unsubscribePages($pages);
            $ids = $pages->pluck('id')->all();

            $hidden = DB::transaction(function () use ($ids) {
                // A product without pages counts as shared with every page, so one that
                // belonged only to removed pages is hidden instead of offered everywhere.
                $orphans = Product::whereHas('pages', fn ($q) => $q->whereIn('pages.id', $ids))
                    ->whereDoesntHave('pages', fn ($q) => $q->whereNotIn('pages.id', $ids))
                    ->where('active', true)
                    ->pluck('id');
                Product::whereIn('id', $orphans)->update(['active' => false]);
                Page::whereIn('id', $ids)->delete();

                return $orphans->count();
            });
        }

        return [
            'removed' => $pages->count(),
            'kept' => $kept->pluck('name')->values()->all(),
            'hidden_products' => $hidden,
        ];
    }
}
