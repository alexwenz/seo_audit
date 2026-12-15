<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text;

/**
 * Heuristische Passiverkennung. Liefert nur einen Hinweis, keine Grammatikprüfung.
 *
 * DE: Form von "werden" plus ein Wort, das wie ein Partizip II aussieht.
 * "wird" + Infinitiv (Futur, "Es wird regnen") enthält kein Partizip-II-Muster
 * und gilt deshalb nicht als Passiv. Außer den drei Mustern der Spezifikation
 * (ge-, -iert, be/ver/er/...-t) werden trennbare Vorsilben mit ge erkannt
 * ("eingenommen", "angepasst"), sonst fehlten die häufigsten Passivsätze.
 * Falsch-Positive vermeiden: Kandidaten müssen klein geschrieben sein (außer am
 * Satzanfang), Wörter auf -heit/-keit/-schaft/-ung/-nis/-tum und eine Stoppliste
 * häufiger ge-/be-/er-/ver-Infinitive und Adjektive zählen nicht. Grenzen: Futur
 * mit Partizip-ähnlichem Infinitiv oder Adjektiv außerhalb der Liste wird noch
 * als Passiv gemeldet; Hinweis, kein Urteil.
 * EN: Form von "be" und innerhalb der nächsten drei Wörter ein Wort auf -ed
 * oder ein häufiges unregelmäßiges Partizip. Häufige Zustandsadjektive auf -ed
 * ("interested", "tired") zählen nicht.
 */
final class PassiveDetector
{
    private const WERDEN = ['werde', 'wirst', 'wird', 'werden', 'werdet', 'wurde', 'wurdest', 'wurden', 'wurdet', 'worden'];
    private const BE = ['am', 'is', 'are', 'was', 'were', 'be', 'been', 'being'];
    private const IRREGULAR_EN = [
        'done', 'made', 'given', 'taken', 'seen', 'known', 'written', 'shown', 'found', 'built', 'sent',
        'held', 'kept', 'left', 'paid', 'sold', 'told', 'brought', 'bought', 'thought', 'taught', 'caught',
    ];
    /** Häufige Adjektive auf -ed nach "be" ("He is interested"): Zustand, kein Passiv. */
    private const ADJECTIVES_ED_EN = [
        'interested', 'tired', 'excited', 'bored', 'worried', 'pleased', 'concerned', 'married', 'surprised',
        'scared', 'satisfied', 'disappointed', 'confused', 'delighted', 'amazed', 'annoyed', 'frightened',
        'embarrassed', 'relieved', 'experienced', 'qualified', 'skilled', 'talented', 'aged',
    ];
    private const SEPARABLE = 'an|auf|aus|ab|bei|ein|mit|nach|vor|zu|her|hin|weg|zurück|fest|dar|um|durch|über|unter';
    private const NOT_PARTICIPLE_DE = [
        'gehen', 'geben', 'gelten', 'gewinnen', 'genießen', 'geschehen', 'gehören', 'gelingen', 'gefallen',
        'gestalten', 'gewähren', 'gewöhnen', 'gebrauchen', 'genügen', 'gestehen', 'bereit', 'bekannt',
        'beliebt', 'bereits', 'berufstätig', 'erst', 'ernst', 'verfügbar', 'verantwortlich',
    ];
    private const NOUN_SUFFIXES_DE = ['heit', 'keit', 'schaft', 'ung', 'nis', 'tum'];
    private const PREFIXES_DE = ['be', 'ver', 'er', 'ent', 'zer', 'emp', 'miss', 'über', 'unter'];

    public static function isPassive(string $sentence, string $language): bool
    {
        $clean = TextNormalizer::clean($sentence);
        $words = Tokenizer::words($clean);

        return match (strtolower(substr($language, 0, 2))) {
            'de' => self::german($words, $clean),
            'en' => self::english($words),
            default => false,
        };
    }

    /**
     * @param list<string> $words
     */
    private static function german(array $words, string $original): bool
    {
        if (array_intersect($words, self::WERDEN) === []) {
            return false;
        }
        // Originalschreibung: Partizipien sind klein geschrieben, Substantive nicht.
        preg_match_all('/[\p{L}\p{N}-]+/u', $original, $m);
        foreach ($m[0] as $i => $raw) {
            $w = mb_strtolower(trim($raw, '-'), 'UTF-8');
            if ($i > 0 && $raw !== $w && mb_substr($raw, 0, 1, 'UTF-8') !== mb_substr($w, 0, 1, 'UTF-8')) {
                continue;
            }
            if (!in_array($w, self::WERDEN, true) && !in_array($w, self::NOT_PARTICIPLE_DE, true)
                && !self::isNounLike($w) && self::isParticiple($w)) {
                return true;
            }
        }

        return false;
    }

    private static function isNounLike(string $w): bool
    {
        foreach (self::NOUN_SUFFIXES_DE as $suffix) {
            if (str_ends_with($w, $suffix)) {
                return true;
            }
        }

        return false;
    }

    private static function isParticiple(string $w): bool
    {
        $len = mb_strlen($w, 'UTF-8');
        $endsTOrEn = str_ends_with($w, 't') || str_ends_with($w, 'en');

        if ($len >= 5 && $endsTOrEn && str_starts_with($w, 'ge')) {
            return true;
        }
        if (str_ends_with($w, 'iert')) {
            return true;
        }
        if ($len >= 6 && str_ends_with($w, 't')) {
            foreach (self::PREFIXES_DE as $p) {
                if (str_starts_with($w, $p)) {
                    return true;
                }
            }
        }

        return $endsTOrEn && preg_match('/^(?:' . self::SEPARABLE . ')ge.{4,}$/u', $w) === 1;
    }

    /**
     * @param list<string> $words
     */
    private static function english(array $words): bool
    {
        foreach ($words as $i => $w) {
            if (!in_array($w, self::BE, true)) {
                continue;
            }
            foreach (array_slice($words, $i + 1, 3) as $next) {
                if (in_array($next, self::IRREGULAR_EN, true)
                    || (mb_strlen($next, 'UTF-8') >= 4 && str_ends_with($next, 'ed')
                        && !in_array($next, self::ADJECTIVES_ED_EN, true))) {
                    return true;
                }
            }
        }

        return false;
    }
}
