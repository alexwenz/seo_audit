<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

use rex;
use rex_addon;
use rex_clang;
use rex_sql;
use rex_sql_table;

/** Seiten, die YCom nur für Angemeldete freigibt (Artikelfeld ycom_auth_type = 1). */
final class YcomAreas
{
    /** @return array{categories: list<int>, singles: int} */
    public static function find(): array
    {
        if (!rex_addon::get('ycom')->isAvailable() || !rex_sql_table::get(rex::getTable('article'))->hasColumn('ycom_auth_type')) {
            return ['categories' => [], 'singles' => 0];
        }
        $rows = rex_sql::factory()->getArray(
            'SELECT id, path, startarticle FROM ' . rex::getTable('article') . ' WHERE clang_id = ? AND ycom_auth_type = 1 ORDER BY id',
            [rex_clang::getStartId()],
        );

        return Rules::protectedAreas(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'path' => (string) $row['path'],
            'isCategory' => (int) $row['startarticle'] === 1,
        ], $rows));
    }
}
