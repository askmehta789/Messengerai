<?php

namespace App\Services;

/** Finds phone numbers in what customers write, in Latin or Nepali digits. */
class PhoneNumber
{
    /** The Nepali mobile number in a text, or another number when the text is nothing else. */
    public static function find(?string $text): ?string
    {
        // Links contain long ids that look like numbers.
        $text = preg_replace('~https?://\S+~iu', ' ', self::latinDigits((string) $text)) ?? '';

        if (preg_match('/(?<!\d)(?:\+?977[\s.-]?)?(9[678]\d(?:[\s.-]?\d){7})(?!\d)/', $text, $m)) {
            return preg_replace('/\D/', '', $m[1]);
        }

        return self::isOnlyNumber($text) ? substr(preg_replace('/\D/', '', $text), 0, 20) : null;
    }

    /** Whether the text is just a phone number, without any words. */
    public static function isOnlyNumber(?string $text): bool
    {
        $text = self::latinDigits((string) $text);

        return ! preg_match('/\p{L}/u', $text) && preg_match_all('/\d/', $text) >= 9;
    }

    private static function latinDigits(string $text): string
    {
        return strtr($text, array_combine(['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'], range('0', '9')));
    }
}
