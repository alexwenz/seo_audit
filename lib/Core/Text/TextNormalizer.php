<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text;

/**
 * Vereinheitlicht Text für alle Prüfungen.
 */
final class TextNormalizer
{
    /**
     * Für Rohstrings: Entities decodieren, dann wie clean().
     */
    public static function normalize(string $s): string
    {
        return self::clean(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Für bereits decodierten Text (DOM-Text, Attributwerte): weiche
     * Trennzeichen (U+00AD) entfernen, geschützten Bindestrich (U+2011) zu "-"
     * und geschütztes Leerzeichen (U+00A0) zu Leerzeichen machen, Whitespace
     * zusammenfassen, trimmen. Keine Entity-Decodierung.
     */
    public static function clean(string $s): string
    {
        $s = str_replace("\u{00AD}", '', $s);
        $s = str_replace(["\u{2011}", "\u{00A0}"], ['-', ' '], $s);
        $collapsed = preg_replace('/\s+/u', ' ', $s);

        return trim($collapsed ?? $s);
    }
}
