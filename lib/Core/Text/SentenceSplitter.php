<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text;

/**
 * Zerlegt Text in Sätze.
 *
 * Getrennt wird an . ! ? … mit folgendem Leerzeichen und Großbuchstaben,
 * Ziffer oder Anführungszeichen. Nach einem Punkt wird nicht getrennt bei
 * Abkürzungen (feste Liste), Initialen (ein Buchstabe + Punkt, das deckt auch
 * "z. B." und "d. h." ab), Datumsanfängen wie "28.11." und Ordinalzahlen vor
 * einem Monatsnamen ("28. November"). Zahl-Punkt-Zahl ("3.5") hat kein
 * Leerzeichen nach dem Punkt und wird nie als Grenze erkannt. Eine 1- bis
 * 2-stellige Zahl mit Punkt ("3. Tag", "1. Platz") trennt nie; ebenso ein
 * kleingeschriebenes Wort bis 5 Buchstaben vor einer Ziffer ("max. 4").
 *
 * Bekannte Grenzen: Satz endet auf Einzelbuchstaben ("Vitamin D. Dann") oder
 * Abkürzung ("usw. Außerdem", "S. Das") wird nicht getrennt; ein Satz, der auf
 * eine 1-2-stellige Zahl endet ("Es waren 28. Dann kam er."), ebenso nicht.
 * Zeilenumbrüche werden durch clean() zu Leerzeichen, Aufrufer zerlegen
 * deshalb blockweise (je Absatz, Listenpunkt, Überschrift).
 */
final class SentenceSplitter
{
    private const ABBREVIATIONS = [
        'de' => [
            'z.b.', 'd.h.', 'u.a.', 'bzw.', 'ca.', 'dr.', 'prof.', 'nr.', 'inkl.', 'usw.', 'etc.', 'vgl.',
            'ggf.', 'evtl.', 'bspw.', 'mio.', 'mrd.', 'abb.', 'tab.', 's.', 'st.',
            'max.', 'min.', 'mind.', 'art.', 'abs.', 'lit.', 'med.', 'tel.', 'hr.', 'fr.', 'frl.', 'zzgl.',
            'exkl.', 'str.', 'kap.', 'std.', 'tsd.', 'jh.', 'gem.', 'ggü.', 'o.ä.', 'u.ä.', 'sog.', 'z.t.',
            'v.a.', 'i.d.r.', 'bzgl.', 'zzt.', 'tägl.', 'wöchentl.', 'mg.',
        ],
        'en' => ['e.g.', 'i.e.', 'etc.', 'dr.', 'mr.', 'mrs.', 'ms.', 'prof.', 'no.', 'vs.', 'approx.', 'incl.', 'fig.', 'cf.'],
    ];

    /**
     * @return list<string>
     */
    public static function split(string $text, string $language): array
    {
        $text = TextNormalizer::clean($text);
        if ($text === '') {
            return [];
        }

        $code = strtolower(substr($language, 0, 2));
        $abbr = self::ABBREVIATIONS[$code] ?? array_merge(...array_values(self::ABBREVIATIONS));

        $found = preg_match_all(
            '/([.!?…])\s+(?=[\p{Lu}\p{N}"„“”»«])/u',
            $text,
            $matches,
            PREG_OFFSET_CAPTURE | PREG_SET_ORDER
        );

        $sentences = [];
        $start = 0;
        foreach ($found ? $matches : [] as $m) {
            $terminator = $m[1][0];
            $end = $m[0][1] + strlen($terminator);
            $next = $m[0][1] + strlen($m[0][0]);
            $soFar = substr($text, $start, $end - $start);
            if ($terminator === '.' && self::isNoBoundary($soFar, substr($text, $next), $abbr)) {
                continue;
            }
            $sentences[] = $soFar;
            $start = $next;
        }
        $rest = trim(substr($text, $start));
        if ($rest !== '') {
            $sentences[] = $rest;
        }

        return $sentences;
    }

    /**
     * @param list<string> $abbr
     */
    private static function isNoBoundary(string $sentenceSoFar, string $following, array $abbr): bool
    {
        $pos = strrpos($sentenceSoFar, ' ');
        $token = $pos === false ? $sentenceSoFar : substr($sentenceSoFar, $pos + 1);
        $token = ltrim($token, "([{\"„“”»«'");
        $lower = mb_strtolower($token, 'UTF-8');

        if (in_array($lower, $abbr, true)) {
            return true;
        }
        // Initiale oder einzelner Buchstabe ("J.", "z.", "B."), auch Teil von "z. B."
        if (preg_match('/^\p{L}\.$/u', $token) === 1) {
            return true;
        }
        // Datum ohne Jahr: "28.11."
        if (preg_match('/^\d{1,2}\.\d{1,2}\.$/', $token) === 1) {
            return true;
        }
        // Ordinalzahl ("3. Tag", "1. Platz", "28. November"): nie trennen
        if (preg_match('/^\d{1,2}\.$/', $token) === 1) {
            return true;
        }
        // Kurzes kleingeschriebenes Wort mit Punkt vor einer Zahl ("max. 4", "Tel. 0123")
        if (preg_match('/^\p{Ll}{1,5}\.$/u', $token) === 1 && preg_match('/^\d/', $following) === 1) {
            return true;
        }

        return false;
    }
}
