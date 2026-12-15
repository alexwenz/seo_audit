<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text;

/** Kürzt Fließtext zu Entwürfen für Meta-Angaben. Multibyte-sicher, ohne Abhängigkeiten. */
final class Excerpt
{
    /** Ein Satzende vor dieser Zeichenzahl gilt als zu früh: ein winziger erster Satz ist kein guter Entwurf. */
    private const MIN_SENTENCE_END = 70;

    /**
     * Entwurf für eine Meta-Description aus einem Absatz: Leerraum vereinheitlicht, höchstens $max Zeichen.
     * Gekürzt wird am letzten Satzende (ohne „…“), sonst an der Wortgrenze (mit „…“).
     * Liefert null, wenn der Text oder das Ergebnis kürzer als $min Zeichen ist oder der Absatz mit „:“ endet.
     */
    public static function description(string $text, int $max = 155, int $min = 50, string $language = 'de'): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $length = mb_strlen($text);
        if ($length < $min) {
            return null;
        }
        if ($length <= $max) {
            // Ein Absatz, der mit Doppelpunkt endet, kündigt etwas an (Listeneinleitung): kein Entwurf.
            return str_ends_with($text, ':') ? null : $text;
        }

        $sentences = self::wholeSentences($text, $max, $language);
        if ($sentences !== null && mb_strlen($sentences) >= min(self::MIN_SENTENCE_END, $max)) {
            return $sentences;
        }

        $head = mb_substr($text, 0, $max - 1);
        if (mb_substr($text, $max - 1, 1) !== ' ') {
            $space = mb_strrpos($head, ' ');
            if ($space !== false && $space > 0) {
                $head = mb_substr($head, 0, $space);
            }
        }
        // Unicode-sicher: rtrim() mit dem Gedankenstrich in der Zeichenliste schneidet Bytes und zerstört z.B. kyrillische Wortenden.
        $head = preg_replace('/[\s,;:\x{2013}\x{2014}-]+$/u', '', $head) ?? $head;
        if (mb_strlen($head) < $min) {
            return null;
        }

        return $head . '…';
    }

    /** Längste Folge ganzer Sätze (nach SentenceSplitter, kennt Abkürzungen) innerhalb von $max Zeichen, sonst null. */
    private static function wholeSentences(string $text, int $max, string $language): ?string
    {
        $out = '';
        foreach (SentenceSplitter::split($text, $language) as $sentence) {
            $next = $out === '' ? $sentence : $out . ' ' . $sentence;
            if (mb_strlen($next) > $max) {
                break;
            }
            $out = $next;
        }

        return $out === '' ? null : $out;
    }
}
