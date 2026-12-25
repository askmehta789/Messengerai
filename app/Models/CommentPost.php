<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Facebook or Instagram post that received comments. */
class CommentPost extends Model
{
    protected $fillable = ['page_id', 'post_id', 'message', 'permalink', 'picture_url'];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
