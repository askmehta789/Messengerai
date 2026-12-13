<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookLog extends Model
{
    /** How many recent webhooks to keep. */
    public const KEEP = 300;

    public const UPDATED_AT = null;

    protected $fillable = ['object', 'result', 'entries', 'detail'];

    protected function casts(): array
    {
        return ['entries' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(?string $object, string $result, array $entries = [], ?string $detail = null): void
    {
        try {
            static::create(['object' => $object, 'result' => $result, 'entries' => $entries ?: null, 'detail' => $detail]);

            // Trim the history now and then instead of on every request.
            if (random_int(1, 20) === 1) {
                $cutoff = static::query()->orderByDesc('id')->skip(self::KEEP)->value('id');
                if ($cutoff) {
                    static::where('id', '<=', $cutoff)->delete();
                }
            }
        } catch (\Throwable) {
            // Logging must never break webhook handling.
        }
    }
}
