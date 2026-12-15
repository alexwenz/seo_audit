<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text;

final class Tokenizer
{
    /**
     * Zerlegt Text in Wörter: kleingeschrieben, Unicode-Buchstaben, Ziffern
     * und Bindestrich; jedes Wort enthält mindestens einen Buchstaben.
     *
     * @return list<string>
     */
    public static function words(string $s): array
    {
        if (preg_match_all('/[\p{L}\p{N}-]+/u', mb_strtolower($s, 'UTF-8'), $m) === false) {
            return [];
        }
        $words = [];
        foreach ($m[0] as $w) {
            $w = trim($w, '-');
            if ($w !== '' && preg_match('/\p{L}/u', $w) === 1) {
                $words[] = $w;
            }
        }

        return $words;
    }
}
