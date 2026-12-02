<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A sales team: a set of pages its members can see, with one shared AI on/off switch. */
class Group extends Model
{
    protected $fillable = ['name', 'ai_enabled'];

    protected $attributes = [
        'ai_enabled' => true,
    ];

    protected function casts(): array
    {
        return [
            'ai_enabled' => 'boolean',
        ];
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }
}
