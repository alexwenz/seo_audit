<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_sql;
use SeoAudit\Core\PageRef;
use Throwable;

/**
 * Übernahme der Fokus-Keywords aus dem Addon seocheckup (Spalte seocu_keyword
 * in rex_article und, falls vorhanden, rex_url_generator_url). Vorhandene
 * Keywords werden nie überschrieben. plan() ist rein und ohne REDAXO testbar.
 */
final class SeocheckupImport
{
    private const COLUMN = 'seocu_keyword';

    /**
     * @param list<array{ref: PageRef, keyword: string}> $candidates
     * @param array<string, string> $existingByKey PageRef::key() => aktuelles Fokus-Keyword
     *
     * @return array{import: list<array{ref: PageRef, keyword: string}>, skippedExisting: int, skippedEmpty: int}
     */
    public static function plan(array $candidates, array $existingByKey): array
    {
        $import = [];
        $skippedExisting = 0;
        $skippedEmpty = 0;
        foreach ($candidates as $candidate) {
            $keyword = trim((string) preg_replace('/\s+/u', ' ', $candidate['keyword']));
            if ($keyword === '') {
                ++$skippedEmpty;
            } elseif (trim($existingByKey[$candidate['ref']->key()] ?? '') !== '') {
                ++$skippedExisting;
            } else {
                $import[] = ['ref' => $candidate['ref'], 'keyword' => $keyword];
            }
        }

        return ['import' => $import, 'skippedExisting' => $skippedExisting, 'skippedEmpty' => $skippedEmpty];
    }

    /** Gibt es die Spalte seocu_keyword in rex_article? Dann bietet die Einrichtung die Übernahme an. */
    public static function available(): bool
    {
        return self::hasColumn(rex::getTable('article'));
    }

    /** @return array{count: int, dropped: int} Keywords, die run() jetzt übernähme, und solche ohne bekannte Seite im url-Addon */
    public static function pending(): array
    {
        $raw = self::rawCandidates();
        if ($raw === []) {
            return ['count' => 0, 'dropped' => 0];
        }
        $filtered = self::keepKnownUrls($raw, self::knownUrlKeys());
        $existing = [];
        $rows = rex_sql::factory()->getArray(
            'SELECT type, profile_id, ref_id, clang_id, focus_keyword FROM ' . rex::getTable('seo_audit_page') . " WHERE focus_keyword <> ''",
        );
        foreach ($rows as $row) {
            $ref = new PageRef((string) $row['type'], (int) $row['ref_id'], (int) $row['clang_id'], '', (int) $row['profile_id']);
            $existing[$ref->key()] = (string) $row['focus_keyword'];
        }

        return ['count' => count(self::plan($filtered['kept'], $existing)['import']), 'dropped' => $filtered['dropped']];
    }

    /** @return list<array{ref: PageRef, keyword: string}> */
    private static function rawCandidates(): array
    {
        $rows = [];
        $notEmpty = self::COLUMN . ' IS NOT NULL AND TRIM(' . self::COLUMN . ") <> ''";
        if (self::hasColumn(rex::getTable('article'))) {
            $found = rex_sql::factory()->getArray(
                'SELECT id, clang_id, name, ' . self::COLUMN . ' AS kw FROM ' . rex::getTable('article') . ' WHERE ' . $notEmpty . ' ORDER BY id, clang_id',
            );
            foreach ($found as $row) {
                $rows[] = [
                    'ref' => new PageRef(PageRef::TYPE_ARTICLE, (int) $row['id'], (int) $row['clang_id'], (string) $row['name']),
                    'keyword' => (string) $row['kw'],
                    'root' => true,
                    'rowId' => 0,
                ];
            }
        }
        // url-Zeilen: seocheckup schreibt auch an Struktur- und Unterpfad-Zeilen, und die Zeilen-ID ist nicht stabil.
        // Darum alle Zeilen lesen und je (Profil, Datensatz, Sprache) eine Seite daraus machen (pickPerPage).
        if (UrlPageSource::available() && self::hasColumn(rex::getTable('url_generator_url'))) {
            $found = rex_sql::factory()->getArray(
                'SELECT id, profile_id, data_id, clang_id, is_structure, is_user_path, ' . self::COLUMN . ' AS kw FROM ' . rex::getTable('url_generator_url')
                . ' WHERE ' . $notEmpty . ' ORDER BY id',
            );
            foreach ($found as $row) {
                $rows[] = [
                    'ref' => new PageRef(PageRef::TYPE_URL, (int) $row['data_id'], (int) $row['clang_id'], '', (int) $row['profile_id']),
                    'keyword' => (string) $row['kw'],
                    'root' => (int) $row['is_structure'] === 0 && (int) $row['is_user_path'] === 0,
                    'rowId' => (int) $row['id'],
                ];
            }
        }

        return self::pickPerPage($rows);
    }

    /**
     * url-Kandidaten ohne Wurzelzeile (Profil, Datensatz, Sprache) im url-Addon bleiben draußen: Sie würden mit Keyword angelegt
     * und nie aufgeräumt. Ist die Seitenliste unbekannt (null), fällt keiner der url-Kandidaten hinein.
     *
     * @param list<array{ref: PageRef, keyword: string}> $candidates
     * @param list<string>|null $knownKeys PageRef::key() aller url-Seiten laut url-Addon
     *
     * @return array{kept: list<array{ref: PageRef, keyword: string}>, dropped: int}
     */
    public static function keepKnownUrls(array $candidates, ?array $knownKeys): array
    {
        $kept = [];
        $dropped = 0;
        $known = array_fill_keys($knownKeys ?? [], true);
        foreach ($candidates as $candidate) {
            if ($candidate['ref']->type === PageRef::TYPE_URL && !isset($known[$candidate['ref']->key()])) {
                ++$dropped;
                continue;
            }
            $kept[] = $candidate;
        }

        return ['kept' => $kept, 'dropped' => $dropped];
    }

    /** @return list<string>|null */
    private static function knownUrlKeys(): ?array
    {
        $all = UrlPageSource::all();
        if ($all === null) {
            return null;
        }

        return array_map(static fn (PageRef $ref): string => $ref->key(), $all);
    }


    /**
     * Eine Seite, ein Keyword: Die Wurzelzeile gewinnt, sonst das erste nicht leere Keyword nach Zeilen-ID.
     * Zeilen ohne Keyword zählen nicht. Die Reihenfolge der Seiten bleibt die der ersten Fundstelle.
     *
     * @param list<array{ref: PageRef, keyword: string, root: bool, rowId: int}> $rows
     *
     * @return list<array{ref: PageRef, keyword: string}>
     */
    public static function pickPerPage(array $rows): array
    {
        $best = [];
        foreach ($rows as $row) {
            if (trim($row['keyword']) === '') {
                continue;
            }
            $key = $row['ref']->key();
            $cur = $best[$key] ?? null;
            if ($cur === null
                || ($row['root'] && !$cur['root'])
                || ($row['root'] === $cur['root'] && $row['rowId'] < $cur['rowId'])) {
                $best[$key] = $row;
            }
        }

        return array_values(array_map(static fn (array $r): array => ['ref' => $r['ref'], 'keyword' => $r['keyword']], $best));
    }

    /** @return array{imported: int, skippedExisting: int, skippedEmpty: int, skippedUnknownUrl: int} */
    public static function run(): array
    {
        $repo = new PageRepository();
        $filtered = self::keepKnownUrls(self::rawCandidates(), self::knownUrlKeys());
        $candidates = $filtered['kept'];
        $rows = [];
        $existing = [];
        foreach ($candidates as $candidate) {
            $key = $candidate['ref']->key();
            $rows[$key] = $repo->find($candidate['ref']);
            $existing[$key] = (string) ($rows[$key]['focus_keyword'] ?? '');
        }
        $plan = self::plan($candidates, $existing);
        foreach ($plan['import'] as $item) {
            $repo->setKeyword($item['ref'], $item['keyword'], PageRepository::synonyms($rows[$item['ref']->key()]));
            $repo->enqueue($item['ref']);
        }

        return ['imported' => count($plan['import']), 'skippedExisting' => $plan['skippedExisting'], 'skippedEmpty' => $plan['skippedEmpty'], 'skippedUnknownUrl' => $filtered['dropped']];
    }

    private static function hasColumn(string $table): bool
    {
        try {
            // $table kommt aus rex::getTable(), keine Nutzereingabe.
            return rex_sql::factory()->getArray('SHOW COLUMNS FROM `' . $table . '` LIKE ?', [self::COLUMN]) !== [];
        } catch (Throwable) {
            return false;
        }
    }
}
