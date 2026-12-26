<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** Simple key/value store for app settings. Keys listed in ENCRYPTED are stored encrypted. */
class Setting extends Model
{
    public const ENCRYPTED = ['ai_api_key'];

    public const DEFAULTS = [
        'ai_provider' => 'openai',
        'ai_model' => '',
        'ai_base_url' => '',
        'ai_api_key' => '',
        'ai_instructions' => '',
        'ai_reply_delay' => '4',
        'ai_pause_hours' => '12',
        'ai_handoff_message' => 'Thank you! Our team member will reply to you shortly.',
        'quick_replies' => "Namaste! How can we help you?\n"
            ."Please share your phone number and full address to place the order.\n"
            .'Thank you for your order! It will be delivered in 2-4 days.',
        'ai_master_enabled' => '1',
        'ai_schedule_enabled' => '0',
        'ai_schedule_days' => '0,1,2,3,4,5,6',
        'ai_schedule_start' => '00:00',
        'ai_schedule_end' => '23:59',
        'followup_enabled' => '0',
        'followup_after_minutes' => '60',
        'followup_message' => "Hi! Just checking in \u{1F60A} let us know if you still have questions or want to place your order.",
        'followup_instructions' => '',
        'checkout_form_enabled' => '0',
        'comments_ai_enabled' => '0',
        'comments_private_reply' => '1',
        'comments_private_notice' => "\u{1F4E9} Please check your inbox.",
        'comments_ai_instructions' => '',
    ];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    private static ?array $cache = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        self::$cache ??= self::query()->pluck('value', 'key')->all();
        $value = self::$cache[$key] ?? null;

        if ($value !== null && $value !== '' && in_array($key, self::ENCRYPTED, true)) {
            $value = Crypt::decryptString($value);
        }

        return ($value === null || $value === '') ? ($default ?? self::DEFAULTS[$key] ?? null) : $value;
    }

    public static function put(string $key, ?string $value): void
    {
        $stored = ($value !== null && $value !== '' && in_array($key, self::ENCRYPTED, true))
            ? Crypt::encryptString($value)
            : $value;

        self::query()->updateOrCreate(['key' => $key], ['value' => $stored]);
        self::$cache = null;
    }

    public static function flushCache(): void
    {
        self::$cache = null;
    }

    /** Whether the configured auto-reply schedule allows the AI to answer right now. */
    public static function aiScheduleAllowsNow(): bool
    {
        if (self::get('ai_schedule_enabled') !== '1') {
            return true;
        }

        $days = array_filter(explode(',', (string) self::get('ai_schedule_days')), fn ($d) => $d !== '');
        if ($days !== [] && ! in_array((string) now()->dayOfWeek, $days, true)) {
            return false;
        }

        $time = now()->format('H:i');
        $start = (string) self::get('ai_schedule_start', '00:00');
        $end = (string) self::get('ai_schedule_end', '23:59');

        return $start <= $end
            ? ($time >= $start && $time <= $end)
            : ($time >= $start || $time <= $end); // overnight window, e.g. 22:00-06:00
    }
}
