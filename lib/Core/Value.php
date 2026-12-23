<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/**
 * Gibt Werten, deren Typ niemand zusichert (Einstellungen, JSON, Extension Points, Optionen der Konsole),
 * einen festen Typ. Was nicht passt, wird leer: Aus einem Array wird nie der Text „Array“ und nie die Zahl 1.
 */
final class Value
{
    public static function string(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    /** Wie string(), aber ein fehlender oder unpassender Wert bleibt als null erkennbar. */
    public static function stringOrNull(mixed $value): ?string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : null;
    }

    public static function int(mixed $value): int
    {
        return is_scalar($value) ? (int) $value : 0;
    }

    public static function float(mixed $value): float
    {
        return is_scalar($value) ? (float) $value : 0.0;
    }
}
