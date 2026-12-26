<?php

namespace App\Services;

/**
 * Recognises when a customer gave more than a phone number: a name or a delivery address, in
 * Nepali script or Latin letters. It is a guess from words, so it only decides which list of the
 * inbox a chat is shown in; no chat is ever hidden because of it.
 */
class OrderDetails
{
    /** Districts and larger towns, as customers write them. */
    private const PLACES = 'achham|arghakhanchi|argakhachi|baglung|baitadi|bajhang|bajura|banepa|banke|bardiya|bardibas|bhairahawa|bhaktapur|bhojpur|bidur|biratnagar|biratchowk|birgunj|birtamod|birtamode|butwal|buddhanagar|chitwan|chitawan|dadeldhura|dailekh|damak|damauli|dang|darchula|dhading|dhangadhi|dhangadi|dhankuta|dhanusa|dhanusha|dharan|dhulikhel|dolakha|dolpa|doti|gaighat|ghorahi|gorkha|gulmi|hetauda|hetaunda|humla|ilam|inaruwa|itahari|jajarkot|janakpur|jhapa|jumla|kailali|kalaiya|kalanki|kalikot|kanchanpur|kapilvastu|kapilbastu|kaski|kathmandu|katmandu|ktm|kavre|kawasoti|khotang|kirtipur|koteshwor|lahan|lalitpur|lamahi|lamjung|mahendranagar|mahottari|makwanpur|makawanpur|malangwa|manang|morang|mugu|mustang|myagdi|narayangadh|narayanghat|nawalparasi|nawalpur|nepalgunj|nuwakot|okhaldhunga|palpa|palungtar|panchthar|parbat|parsa|patan|pokhara|pyuthan|rajbiraj|ramechhap|ramechap|rasuwa|ratnanagar|rautahat|rolpa|rukum|rupandehi|salyan|sankhuwasabha|saptari|sapatari|sarlahi|sindhuli|sindhupalchok|sindhupalchowk|siraha|solukhumbu|sunsari|surkhet|syangja|sanja|tanahun|tanahu|taplejung|tehrathum|terhathum|tikapur|tokha|banasthali|tulsipur|udayapur|urlabari|waling'
        .'|अछाम|अर्घाखाँची|बाग्लुङ|बैतडी|बझाङ|बाजुरा|बनेपा|बाँके|बर्दिया|भैरहवा|भक्तपुर|भोजपुर|विराटनगर|बिराटनगर|वीरगञ्ज|बिरगंज|विरगंज|बिर्तामोड|बुटवल|चितवन|डडेल्धुरा|दैलेख|दमक|दमौली|दाङ|दाङ्ग|दार्चुला|धादिङ|धनगढी|धनकुटा|धनुषा|धरान|धुलिखेल|दोलखा|डोल्पा|डोटी|घोराही|गोरखा|गोर्खा|गुल्मी|हेटौंडा|हेटौडा|हुम्ला|इलाम|इटहरी|जाजरकोट|जनकपुर|झापा|जुम्ला|कैलाली|कलंकी|कालिकोट|कञ्चनपुर|कंचनपुर|कपिलवस्तु|कास्की|काठमाडौं|काठमाडौ|काठमान्डौ|काठमाण्डौ|काठमाडाैँ|काभ्रे|कावासोती|खोटाङ|कीर्तिपुर|लहान|ललितपुर|लमजुङ|महोत्तरी|मकवानपुर|मनाङ|मोरङ|मोरंग|मुगु|मुस्ताङ|म्याग्दी|नारायणगढ|नवलपरासी|नेपालगञ्ज|नेपालगंज|नुवाकोट|ओखलढुङ्गा|पाल्पा|पाँचथर|पर्वत|पर्सा|पाटन|पोखरा|प्युठान|राजविराज|रामेछाप|रसुवा|रौतहट|रोल्पा|रुकुम|रुपन्देही|सल्यान|संखुवासभा|सप्तरी|सर्लाही|सिन्धुली|सिन्धुपाल्चोक|सिराहा|सोलुखुम्बु|सुनसरी|सुर्खेत|स्याङ्जा|स्याङजा|तनहुँ|तनहु|ताप्लेजुङ|तेह्रथुम|तुलसीपुर|टोखा|उदयपुर';

    /** Words of an address. */
    private const ADDRESS = 'thegana|thagana|thekana|address|adress|addres|addrs|gaupalika|gaunpalika|nagarpalika|municipality|jilla|zilla|district|chowk|tole|woda no|wada no|ward no|ward number|ward'
        .'|ठेगाना|ठेगान|गाउँपालिका|गाउपालिका|नगरपालिका|न\.पा|गा\.पा|जिल्ला|वडा|वार्ड|टोल|चोक';

    /** Endings of place names (Bhaktinagar, Thatipokhari, …पुर), at the end of a word. */
    private const ENDINGS = 'nagar|gunj|ganj|palika|bazar|bazaar|pokhari|chaur|chowk|chok|besi|besisahar|pur'
        .'|नगर|गञ्ज|गंज|पालिका|बजार|पोखरी|चौर|चोक|बेसी|पुर';

    /** A question about delivery to a place is not an address yet. */
    private const QUESTION = 'kati|kasari|kasto|kaha|kahan|kun|kina|k ho|ke ho|huncha|hunchha|hunxa|hunx|milcha|milchha|milxa|painchha|paincha|painxa|paunchha|paune|aaucha|aauchha|auxa|kate|delivery|dilivery|delevery|price|rate|cost|how|where|what|when|which|can'
        .'|कति|कसरी|कस्तो|कहाँ|कहा|काहा|कुन|किन|के|हुन्छ|मिल्छ|पाइन्छ|पाईन्छ|आउँछ|डेलिभरी|डेलिभरि|मूल्य|मुल्य';

    /** Words written around a number that say nothing about who or where the customer is. */
    private const FILLER = 'mero|mera|my|phone|fone|phon|ph|mobile|mobail|mob|number|numbar|nambar|namber|num|no|nu|n|contact|call|kol|cal|gara|garnu|garnus|garnuhos|garnuhola|garnuhosh|garnuna|garnu na|gardinu|gardinus|gara|garne|gar|whatsapp|whatapp|watsapp|viber|imo|esewa|ma|mo|la|lai|ko|ra|hai|hajur|hajurko|sir|dai|didi|bhai|bahini|mam|madam|bro|sis|please|plz|pls|yo|yes|ho|hello|hlo|hi|ok|okay|this|is|me|and|order|chha|cha|xa|chahiyo|chaiyo|chaina|pathaunu|pathaunus|pathaidinu|pathaidinus|send|ota|wota|wata|piece|pieces|pcs|pc|set|one|two|combo|offer|bata|kura|sanga|namaste|thik|tha|hunchha|now|today|aile|bhayo|vayo|full|name|naam|nam|thank|you|se|ye|hai|thanks|the|to|i|want|buy|rs|npr|malai|pani|tomorrow|saturday|sunday|monday|tuesday|wednesday|thursday|friday|bholi|voli|yasma|yesma|bhanus|vhanus|vannus|coll|garnnus'
        .'|मेरो|मोबाइल|मोबाईल|मोवाइल|फोन|नम्बर|नंबर|नम्वर|नम्बार|नं|न|कल|गर्नु|गर्नुस|गर्नुस्|गर्नुहोस|गर्नुहोस्|गर्नुहोला|गर्नुहोसु|गर्नु|गरनु|गरनुस|गर|गर्ने|गर्न|गरि|गरी|हजुर|हजुरको|सर|दाइ|दाई|दिदी|भाइ|भाई|मेडम|यो|हो|मा|म|है|ल|लाई|को|र|अर्डर|अडर|चाहियो|चाहिन्छ|पठाउनु|पठाउनुस|पठाउनुहोस्|पठाइदिनु|पठाइदिनुस|कृपया|सम्पर्क|सम्पर्क|ह्वाट्सएप|नमस्ते|वटा|ओटा|सेट|ठिक|ठीक|छ|नाम|पूरा|पुरा|कुरा|संग|सँग|बाट|हुन्छ|धन्यवाद|मलाई|मलाइ|पनि|भोलि|भोली|चाहिएको|चाईयका|दुई|दुइ|एक|पिस|दुइपिस|यसमा';

    /** What may follow a word: a Nepali case ending, then no further letters. */
    private const END = '(?:ma|maa|ko|bata|dekhi|tira|sadar|मा|को|बाट|देखि|तिर)?(?![\p{L}\p{M}])';

    /** Whether this customer message gives a name or an address. */
    public static function in(?string $text): bool
    {
        $text = trim((string) preg_replace('~https?://\S+~iu', ' ', PhoneNumber::latinDigits((string) $text)));
        if ($text === '' || mb_strlen($text) > 600 || ! preg_match('/\p{L}/u', $text)) {
            return false;
        }

        $hasPhone = PhoneNumber::find($text) !== null;
        $asks = str_contains($text, '?') || self::matches('(?<![\p{L}\p{M}])(?:'.self::QUESTION.')'.self::END, $text);

        if (self::matches('(?<![\p{L}\p{M}])(?:'.self::PLACES.'|'.self::ADDRESS.')'.self::END, $text)
            || self::matches('[\p{L}\p{M}]{2,}(?:'.self::ENDINGS.')'.self::END, $text)) {
            return $hasPhone || ! $asks;
        }

        // "Ram Shrestha 98…": a name next to the number.
        return $hasPhone && ! $asks && self::otherWords($text) >= 2;
    }

    private static function otherWords(string $text): int
    {
        preg_match_all('/[\p{L}\p{M}]{2,}/u', mb_strtolower($text), $m);

        return count(array_diff($m[0], explode('|', self::FILLER)));
    }

    private static function matches(string $pattern, string $text): bool
    {
        return preg_match('/'.$pattern.'/iu', $text) === 1;
    }
}
