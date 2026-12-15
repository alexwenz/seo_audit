<?php

declare(strict_types=1);

namespace SeoAudit\Core\Html;

/**
 * Markierung eines Slices im HTML des Prüfabrufs: je ein HTML-Kommentar vor
 * und nach der Ausgabe des Slices. Besucher bekommen sie nie zu sehen; das
 * entscheidet der Code, der sie ausgibt (SeoAudit\Redaxo\SliceMarkers).
 */
final class SliceMarker
{
    private const PREFIX = 'seo-audit:slice:';

    public static function start(int $slice): string
    {
        return '<!--' . self::PREFIX . $slice . '-->';
    }

    public static function end(int $slice): string
    {
        return '<!--/' . self::PREFIX . $slice . '-->';
    }

    /**
     * Liest den Inhalt eines Kommentars (ohne `<!--` und `-->`).
     *
     * @return array{slice: int, end: bool}|null null, wenn es keine Markierung ist
     */
    public static function parse(string $commentData): ?array
    {
        if (1 !== preg_match('~^(/?)' . preg_quote(self::PREFIX, '~') . '([1-9][0-9]{0,9})\z~', trim($commentData), $m)) {
            return null;
        }

        return ['slice' => (int) $m[2], 'end' => '/' === $m[1]];
    }
}
