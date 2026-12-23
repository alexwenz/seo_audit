<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/**
 * Andere Seiten als Fundstelle eines Findings, etwa die mit demselben Titel. Gespeichert werden Schlüssel:
 * Pfad und Link entstehen erst bei der Anzeige und stimmen damit auch nach einem Umzug der Seite.
 */
final class OtherPages
{
    /** Teilen sich tausend Seiten einen Titel, stünden sonst in jedem Ergebnis alle anderen. */
    public const LIMIT = 10;

    /**
     * Namen als Klartext, falls sich die Seiten später nicht mehr finden lassen.
     *
     * @param list<PageRef> $pages
     */
    public static function names(array $pages): string
    {
        $names = array_map(static fn (PageRef $p): string => $p->label, array_slice($pages, 0, self::LIMIT));

        return implode(', ', $names) . (count($pages) > self::LIMIT ? ', …' : '');
    }

    /**
     * @param list<PageRef> $pages
     * @return list<string>
     */
    public static function keys(array $pages): array
    {
        return array_map(static fn (PageRef $p): string => $p->key(), array_slice($pages, 0, self::LIMIT));
    }
}
