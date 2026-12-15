<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_sql;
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
        $parts = [
            'url' => (string) $rows[0]['url'],
            'seo' => (string) $rows[0]['seo'],
            'article' => self::forArticle(UrlPageSource::profileArticleId($profile), $clang),
        ];
        $updated = self::datasetUpdatedate($profile, $dataId);
        if ($updated !== null) {
            $parts['dataset'] = $updated;
        }

        return sha1((string) json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * updatedate des Datensatzes, wenn die YForm-Tabelle die Spalte hat. Änderungen über Frontend, REST oder Import
     * lösen keinen Backend-YForm-EP aus; ohne Spalte bleibt es beim Stand der url-Zeile.
     */
    private static function datasetUpdatedate(int $profile, int $dataId): ?string
    {
        $table = UrlPageSource::profileTableName($profile);
        if ($table === '' || preg_match('/^\w+$/', $table) !== 1) {
            return null;
        }
        try {
            $sql = rex_sql::factory();
            if ($sql->getArray('SHOW COLUMNS FROM `' . $table . '` LIKE ?', ['updatedate']) === []) {
                return null;
            }
            $rows = $sql->getArray('SELECT updatedate FROM `' . $table . '` WHERE id = ? LIMIT 1', [$dataId]);
        } catch (Throwable) {
            return null;
        }

        return $rows === [] ? null : (string) $rows[0]['updatedate'];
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
        $article = $rows[0];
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

        $slices = $sql->getArray(
            'SELECT MAX(updatedate) AS changed, COUNT(*) AS count FROM ' . rex::getTable('article_slice')
            . ' WHERE article_id = ? AND clang_id = ? AND revision = 0',
            [$id, $clang],
        );
        $parts['slices_changed'] = (string) ($slices[0]['changed'] ?? '');
        $parts['slices_count'] = (string) ($slices[0]['count'] ?? '0');

        return sha1((string) json_encode($parts, JSON_UNESCAPED_UNICODE));
    }
}
