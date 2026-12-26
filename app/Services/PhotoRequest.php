<?php

namespace App\Services;

/** Recognises a customer asking to see the product, in English, Roman Nepali or Nepali. */
class PhotoRequest
{
    private const PHOTO = 'ph?h?o+to+s?|fh?oto+s?|phtos?|pictures?|images?|फ(?:ो|ाे)ट(?:ो|ा|ाे)|त[सश]्[बव][िी]र';

    private const VIDEO = 'v[ie]d[ei]+os?|भ[िी]ड[िी]य(?:ो|ाे)';

    /** Asking verbs: send, show, let me see, give, want. "Dekhaeko" (was shown) is not one of them. */
    private const ASK = 'pa?tha\w*|patu\b|send\w*|dekha(?:u|i|na)\w*|her(?:u|a|n|au)\w*|hal(?:nu|di)\w*|d[ie]nu\w*|show|see|share|need|want|chah?i\w*|'
        .'पठा|देखाउ|देखाइ|हेर|हाल|दिनु|दिनोस|चाहि';

    /** @return 'photo'|'video'|null */
    public static function in(?string $text): ?string
    {
        $text = mb_strtolower(trim((string) $text));
        // "Same as in the photo" talks about a picture, it does not ask for one.
        if ($text === '' || mb_strlen($text) > 200 || preg_match('/jast[oa]|जस्त|\bsame\b|\blike in\b/u', $text)) {
            return null;
        }

        $words = count(preg_split('/\s+/u', $text));
        $asks = preg_match('/(?<!\pL)(?:'.self::ASK.')/u', $text) === 1;
        if (preg_match('/(?<!\pL)(?:'.self::VIDEO.')/u', $text)) {
            return $asks || $words <= 2 ? 'video' : null;
        }
        if (preg_match('/(?<!\pL)(?:'.self::PHOTO.')/u', $text)) {
            return $asks || $words <= 3 ? 'photo' : null;
        }
        // "Pic" mostly means pieces ("2 pic"), so it needs an asking verb and no number.
        if ($asks && preg_match('/(?<!\pL)pics?(?!\pL)/u', $text)) {
            return preg_match('/(?:\p{Nd}|\b(?:one|two|ek|dui)|ota|wota|ota|वटा|ओटा)\s*pics?(?!\pL)/u', $text) ? null : 'photo';
        }

        // "Herum na", "dekhaunu na": show me.
        return $words <= 3 && preg_match('/^(?:(?:hajur|sir|mam|हजुर)\s+)?(?:her[ua]+m|dekhau\w*|dekhai\w*|हेर[ौूुँंा]*म?|देखाउ\S*|देखाइ\S*)(?:\s+(?:na|ta|la|hai|न|त|है))?[\s.?!]*$/u', $text)
            ? 'photo' : null;
    }
}
