<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\AltText;

use rex;
use rex_sql;

/** Welche Spalten rex_media hat; einmal je Request abgefragt. */
final class MediaColumns
{
    /** @var array<string, true>|null */
    private static ?array $columns = null;

    public static function has(string $column): bool
    {
        if (self::$columns === null) {
            self::$columns = [];
            foreach (rex_sql::showColumns(rex::getTable('media')) as $col) {
                self::$columns[(string) $col['name']] = true;
            }
        }

        return isset(self::$columns[$column]);
    }
}
