<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_sql;
use SeoAudit\Core\PageRef;
use Throwable;

/**
 * Stand eines Artikels als Hash. Weicht er vom gespeicherten ab, ist das
 * Prüfergebnis veraltet.
 *
 * Eingang: updatedate, status, template_id, alle yrewrite_*-Felder des
 * Artikels sowie MAX(updatedate) und Anzahl der Live-Slices dieser Sprache.
 * Die Anzahl fängt gelöschte Slices ab, die das Datum nicht verändern.
 *
 * Eine Datensatz-Seite des url-Addons (forUrl) hängt zusätzlich an ihrer
 * url-Zeile (url, seo; lastmod nicht, das url füllt es bei jeder Erzeugung neu) und am Stand ihres Profil-Artikels.
 */
final class Fingerprint
{
    private const CHUNK = 200;

    public static function forUrl(int $profile, int $dataId, int $clang): string
    {
        $rows = rex_sql::factory()->getArray(
            'SELECT url, seo FROM ' . rex::getTable('url_generator_url')
            . ' WHERE profile_id = ? AND data_id = ? AND clang_id = ? AND is_structure = 0 AND is_user_path = 0 ORDER BY id LIMIT 1',
            [$profile, $dataId, $clang],
        );
        if ($rows === []) {
            return sha1('missing|url|' . $profile . '|' . $dataId . '|' . $clang);
        }

        return self::hashUrl(
            $rows[0],
            self::forArticle(UrlPageSource::profileArticleId($profile), $clang),
            self::datasetUpdatedates($profile, [$dataId])[$dataId] ?? null,
        );
    }

    /**
     * Wie forUrl(), aber für viele Seiten: je Profil und Sprache zwei Abfragen pro 200 Seiten statt fünf pro Seite.
     *
     * @param list<PageRef> $refs Seiten des url-Addons
     * @return array<string, string> Schlüssel der Seite => Hash, auch für Seiten ohne url-Zeile
     */
    public static function forUrls(array $refs): array
    {
        $groups = [];
        foreach ($refs as $ref) {
            $groups[$ref->profile][$ref->clang][$ref->id] = $ref->key();
        }
        $out = [];
        foreach ($groups as $profile => $clangs) {
            foreach ($clangs as $clang => $keys) {
                $article = self::forArticle(UrlPageSource::profileArticleId($profile), $clang);
                foreach (array_chunk($keys, self::CHUNK, true) as $chunk) {
                    $ids = array_keys($chunk);
                    $rows = [];
                    foreach (rex_sql::factory()->getArray(
                        'SELECT data_id, url, seo FROM ' . rex::getTable('url_generator_url')
                        . ' WHERE profile_id = ? AND data_id IN (' . implode(',', $ids) . ') AND clang_id = ? AND is_structure = 0 AND is_user_path = 0 ORDER BY id',
                        [$profile, $clang],
                    ) as $row) {
                        // Wie forUrl(): Bei mehreren Zeilen gilt die erste.
                        $rows[(int) $row['data_id']] ??= $row;
                    }
                    $updated = self::datasetUpdatedates($profile, $ids);
                    foreach ($chunk as $id => $key) {
                        $out[$key] = isset($rows[$id])
                            ? self::hashUrl($rows[$id], $article, $updated[$id] ?? null)
                            : sha1('missing|url|' . $profile . '|' . $id . '|' . $clang);
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Jede Änderung hier lässt alle gespeicherten Ergebnisse der url-Seiten als veraltet erscheinen.
     *
     * @param array<string, scalar|null> $row url und seo der url-Zeile
     * @param string $article Stand des Profil-Artikels
     * @param ?string $updated updatedate des Datensatzes, null ohne diese Spalte
     */
    private static function hashUrl(array $row, string $article, ?string $updated): string
    {
        $parts = [
            'url' => (string) $row['url'],
            'seo' => (string) $row['seo'],
            'article' => $article,
        ];
        if ($updated !== null) {
            $parts['dataset'] = $updated;
        }

        return sha1((string) json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * updatedate der Datensätze, wenn die YForm-Tabelle die Spalte hat. Änderungen über Frontend, REST oder Import
     * lösen keinen Backend-YForm-EP aus; ohne Spalte bleibt es beim Stand der url-Zeile.
     *
     * @param non-empty-list<int> $dataIds
     * @return array<int, string> Datensatz => updatedate; leer ohne die Spalte
     */
    private static function datasetUpdatedates(int $profile, array $dataIds): array
    {
        $table = UrlPageSource::profileTableName($profile);
        if ($table === '' || preg_match('/^\w+$/', $table) !== 1) {
            return [];
        }
        $out = [];
        try {
            $sql = rex_sql::factory();
            if ($sql->getArray('SHOW COLUMNS FROM ' . $sql->escapeIdentifier($table) . ' LIKE ?', ['updatedate']) === []) {
                return [];
            }
            foreach ($sql->getArray('SELECT id, updatedate FROM ' . $sql->escapeIdentifier($table) . ' WHERE id IN (' . implode(',', array_map('intval', $dataIds)) . ')') as $row) {
                // Tabellen mit einer Zeile je Sprache (glossar) wiederholen die id: Es gilt die erste.
                $out[(int) $row['id']] ??= (string) $row['updatedate'];
            }
        } catch (Throwable) {
            return [];
        }

        return $out;
    }

    public static function forArticle(int $id, int $clang): string
    {
        $sql = rex_sql::factory();
        $rows = $sql->getArray(
            'SELECT * FROM ' . rex::getTable('article') . ' WHERE id = ? AND clang_id = ? LIMIT 1',
            [$id, $clang],
        );
        if ($rows === []) {
            return sha1('missing|' . $id . '|' . $clang);
        }
        $slices = $sql->getArray(
            'SELECT MAX(updatedate) AS changed, COUNT(*) AS count FROM ' . rex::getTable('article_slice')
            . ' WHERE article_id = ? AND clang_id = ? AND revision = 0',
            [$id, $clang],
        );

        return self::hash($rows[0], $slices[0] ?? []);
    }

    /**
     * Wie forArticle(), aber für viele Artikel einer Sprache mit zwei Abfragen je 200 Artikel.
     *
     * @param list<int> $ids
     * @return array<int, string> ein Hash je ID, auch für Artikel, die es nicht gibt
     */
    public static function forArticles(array $ids, int $clang): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), self::CHUNK) as $chunk) {
            $sql = rex_sql::factory();
            $in = implode(',', array_map('intval', $chunk));
            $slices = [];
            foreach ($sql->getArray(
                'SELECT article_id, MAX(updatedate) AS changed, COUNT(*) AS count FROM ' . rex::getTable('article_slice')
                . ' WHERE article_id IN (' . $in . ') AND clang_id = ? AND revision = 0 GROUP BY article_id',
                [$clang],
            ) as $row) {
                $slices[(int) $row['article_id']] = $row;
            }
            foreach ($sql->getArray('SELECT * FROM ' . rex::getTable('article') . ' WHERE id IN (' . $in . ') AND clang_id = ?', [$clang]) as $row) {
                $out[(int) $row['id']] = self::hash($row, $slices[(int) $row['id']] ?? []);
            }
            foreach ($chunk as $id) {
                $out[$id] ??= sha1('missing|' . $id . '|' . $clang);
            }
        }

        return $out;
    }

    /**
     * Jede Änderung hier lässt alle gespeicherten Ergebnisse als veraltet erscheinen.
     *
     * @param array<string, scalar|null> $article Zeile aus rex_article
     * @param array<string, scalar|null> $slices changed und count der Live-Slices; leer, wenn es keine gibt
     */
    private static function hash(array $article, array $slices): string
    {
        $parts = [
            'updatedate' => (string) $article['updatedate'],
            'status' => (string) $article['status'],
            'template_id' => (string) $article['template_id'],
        ];
        $yrewrite = array_filter($article, static fn (string $key): bool => str_starts_with($key, 'yrewrite_'), ARRAY_FILTER_USE_KEY);
        ksort($yrewrite);
        foreach ($yrewrite as $key => $value) {
            $parts[$key] = (string) $value;
        }

        $parts['slices_changed'] = (string) ($slices['changed'] ?? '');
        $parts['slices_count'] = (string) ($slices['count'] ?? '0');

        return sha1((string) json_encode($parts, JSON_UNESCAPED_UNICODE));
    }
}
