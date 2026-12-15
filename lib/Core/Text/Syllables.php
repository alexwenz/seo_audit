<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text;

/**
 * Schätzt die Silbenzahl eines Wortes über Vokalgruppen (Heuristik).
 *
 * DE: Innerhalb einer Vokalfolge zählen ei, ie, au, eu, äu, aa, ee, oo als
 * eine Silbe, jeder andere Vokal für sich ("Frauen" = au + e = 2).
 * EN: Vokalgruppen, stummes e am Wortende abgezogen (nicht bei "le").
 */
final class Syllables
{
    private const DIPHTHONGS_DE = ['ei', 'ie', 'au', 'eu', 'äu', 'aa', 'ee', 'oo'];

    public static function count(string $word, string $language): int
    {
        $word = mb_strtolower(trim($word), 'UTF-8');
        $chars = mb_str_split($word, 1, 'UTF-8');
        if ($chars === []) {
            return 1;
        }

        $isDe = strtolower(substr($language, 0, 2)) === 'de';
        $vowels = $isDe ? ['a', 'e', 'i', 'o', 'u', 'y', 'ä', 'ö', 'ü'] : ['a', 'e', 'i', 'o', 'u', 'y'];

        $count = 0;
        $n = count($chars);
        $i = 0;
        while ($i < $n) {
            if (!in_array($chars[$i], $vowels, true)) {
                $i++;
                continue;
            }
            $count++;
            if ($isDe) {
                // Vokalfolge von links: Diphthong zusammen, sonst jeder Vokal einzeln.
                $i += ($i + 1 < $n && in_array($chars[$i] . $chars[$i + 1], self::DIPHTHONGS_DE, true)) ? 2 : 1;
            } else {
                while ($i < $n && in_array($chars[$i], $vowels, true)) {
                    $i++;
                }
            }
        }

        if (!$isDe && $count > 1 && $n >= 2 && $chars[$n - 1] === 'e'
            && $chars[$n - 2] !== 'l' && !in_array($chars[$n - 2], $vowels, true)) {
            $count--;
        }

        return max(1, $count);
    }
}
