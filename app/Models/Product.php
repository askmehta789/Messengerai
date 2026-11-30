<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = ['name', 'price', 'description', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** The specific pages this product belongs to. Linked to none at all means "shared with every page". */
    public function pages(): BelongsToMany
    {
        return $this->belongsToMany(Page::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(ProductMedia::class)->orderBy('sort')->orderBy('id');
    }

    /** Products shown for a page: its own plus the ones shared by every page. */
    public function scopeForPage(Builder $query, int $pageId): Builder
    {
        return $query->where(fn ($q) => $q->doesntHave('pages')
            ->orWhereHas('pages', fn ($q2) => $q2->where('pages.id', $pageId)));
    }

    /** Products a user may see: shared ones plus those linked to any of their pages. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->pageIds();

        return $ids === null ? $query : $query->where(fn ($q) => $q->doesntHave('pages')
            ->orWhereHas('pages', fn ($q2) => $q2->whereIn('pages.id', $ids)));
    }

    /** One line per product for the AI prompt. */
    public function catalogLine(): string
    {
        $line = "- [product {$this->id}] {$this->name}";
        if ($this->price) {
            $line .= " | price: {$this->price}";
        }
        if ($this->description) {
            $line .= ' | '.str_replace(["\r", "\n"], ' ', $this->description);
        }
        $count = $this->media->count();
        if ($count) {
            $line .= " | {$count} photo/video(s) available";
        }

        return $line;
    }

    /** Number from the free-text price, e.g. "Rs. 2,499" -> 2499. */
    public function unitPrice(): float
    {
        $clean = str_replace(',', '', (string) $this->price);

        return preg_match('/\d+(?:\.\d+)?/', preg_replace('/^\D*\./', '', $clean) ?? $clean, $m) ? (float) $m[0] : 0.0;
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'page_ids' => $this->pages->pluck('id')->all(),
            'name' => $this->name,
            'price' => $this->price,
            'unit_price' => $this->unitPrice(),
            'description' => $this->description,
            'media' => $this->media->map->toApiArray()->all(),
        ];
    }
}
