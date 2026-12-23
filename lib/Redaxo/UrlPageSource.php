<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_addon;
use rex_sql;
use rex_yrewrite;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\Value;
use Throwable;
use Url\Profile;

/**
 * Seiten des url-Addons (Datensatz-URLs). Gelesen wird die Tabelle
 * rex_url_generator_url direkt; ihre Zeilen-IDs sind nicht stabil, der
 * Schlüssel einer Seite ist (Profil, Datensatz, Sprache).
 */
final class UrlPageSource
{
    public static function available(): bool
    {
        return rex_addon::get('url')->isAvailable() && class_exists(Profile::class);
    }

    /**
     * @return list<PageRef>|null null, wenn die Quelle nicht gelesen werden konnte (url-Addon fehlt, Tabelle nicht lesbar):
     *                            dann ist nichts über die Seiten bekannt, und nichts darf deswegen gelöscht werden
     */
    public static function all(): ?array
    {
        if (!self::available()) {
            return null;
        }
        try {
            $rows = rex_sql::factory()->getArray(
                'SELECT profile_id, data_id, clang_id, url, is_structure, is_user_path, seo FROM ' . rex::getTable('url_generator_url')
                . ' ORDER BY profile_id, data_id, clang_id, id',
            );
        } catch (Throwable) {
            return null;
        }
        $out = [];
        foreach (UrlPages::fromRows($rows) as $page) {
            $out[] = new PageRef(PageRef::TYPE_URL, $page['id'], $page['clang'], $page['title'], $page['profile']);
        }

        return $out;
    }

    /**
     * Wo eine Datensatz-Seite liegt; null, wenn es sie nicht (mehr) gibt oder das url-Addon fehlt.
     *
     * - origin: Origin laut yrewrite-Domain des Hosts, sonst Schema der Server-Adresse (öffentliche Adresse, nicht das Abrufziel)
     * - host: Host (mit Port) der url-Zeile
     * - path: absoluter Pfad
     * - profileArticleId / tableName: Profil-Artikel und Tabelle des Profils
     * - inSitemap: Sitemap-Flag der Zeile
     *
     * @return array{origin: string, host: string, path: string, profileArticleId: int, tableName: string, inSitemap: bool}|null
     */
    public static function locate(PageRef $ref): ?array
    {
        if ($ref->type !== PageRef::TYPE_URL || !self::available()) {
            return null;
        }
        try {
            $profile = Profile::get($ref->profile);
            $rows = rex_sql::factory()->getArray(
                'SELECT url, sitemap FROM ' . rex::getTable('url_generator_url')
                . ' WHERE profile_id = ? AND data_id = ? AND clang_id = ? AND is_structure = 0 AND is_user_path = 0 ORDER BY id LIMIT 1',
                [$ref->profile, $ref->id, $ref->clang],
            );
        } catch (Throwable) {
            return null;
        }
        if ($profile === null || $rows === []) {
            return null;
        }
        $parts = UrlPages::split((string) $rows[0]['url']);
        if ($parts === null) {
            return null;
        }
        $origin = OriginPolicy::normalize(self::scheme($parts['host']) . '://' . $parts['host']);
        if ($origin === null) {
            return null;
        }

        return [
            'origin' => $origin,
            'host' => $parts['host'],
            'path' => $parts['path'],
            'profileArticleId' => Value::int($profile->getArticleId()),
            'tableName' => Value::string($profile->getTableName()),
            'inSitemap' => (int) ($rows[0]['sitemap'] ?? 0) === 1,
        ];
    }

    /**
     * Hosts vieler Datensatz-Seiten, siehe addresses().
     *
     * @param list<PageRef> $refs
     * @return array<string, string> Schlüssel der Seite => Host (mit Port)
     */
    public static function hosts(array $refs): array
    {
        return array_map(static fn (array $address): string => $address['host'], self::addresses($refs));
    }

    /**
     * Host und Pfad vieler Datensatz-Seiten mit einer Abfrage je Profil, Sprache und 200 Seiten. Wie bei locate()
     * fehlen Seiten, die es nicht (mehr) gibt.
     *
     * @param list<PageRef> $refs
     * @return array<string, array{host: string, path: string}> Schlüssel der Seite => Host (mit Port) und Pfad
     */
    public static function addresses(array $refs): array
    {
        if ($refs === [] || !self::available()) {
            return [];
        }
        $groups = [];
        foreach ($refs as $ref) {
            $groups[$ref->profile][$ref->clang][$ref->id] = $ref->key();
        }
        $out = [];
        try {
            foreach ($groups as $profile => $clangs) {
                if (Profile::get($profile) === null) {
                    continue;
                }
                foreach ($clangs as $clang => $keys) {
                    foreach (array_chunk(array_keys($keys), 200) as $ids) {
                        $seen = [];
                        foreach (rex_sql::factory()->getArray(
                            'SELECT data_id, url FROM ' . rex::getTable('url_generator_url')
                            . ' WHERE profile_id = ? AND data_id IN (' . implode(',', $ids) . ') AND clang_id = ? AND is_structure = 0 AND is_user_path = 0 ORDER BY id',
                            [$profile, $clang],
                        ) as $row) {
                            $id = (int) $row['data_id'];
                            if (isset($seen[$id])) {
                                continue;
                            }
                            $seen[$id] = true;
                            $parts = UrlPages::split((string) $row['url']);
                            if ($parts !== null && OriginPolicy::normalize('https://' . $parts['host']) !== null) {
                                $out[$keys[$id]] = $parts;
                            }
                        }
                    }
                }
            }
        } catch (Throwable) {
            return $out;
        }

        return $out;
    }

    /** Gibt es das Profil? Ohne url-Addon (oder bei Lesefehler) gilt es als vorhanden: dann ist nichts bekannt. */
    public static function profileExists(int $profile): bool
    {
        if (!self::available()) {
            return true;
        }
        try {
            return Profile::get($profile) !== null;
        } catch (Throwable) {
            return true;
        }
    }

    /** Profil-Artikel eines Profils; 0, wenn es das Profil nicht gibt. */
    public static function profileArticleId(int $profile): int
    {
        if (!self::available()) {
            return 0;
        }
        try {
            return Value::int(Profile::get($profile)?->getArticleId());
        } catch (Throwable) {
            return 0;
        }
    }

    /** Schlichter YForm-Tabellenname eines Profils; leer, wenn es das Profil nicht gibt. */
    public static function profileTableName(int $profile): string
    {
        if (!self::available()) {
            return '';
        }
        try {
            return Value::string(Profile::get($profile)?->getTableName());
        } catch (Throwable) {
            return '';
        }
    }

    /** Namensraum eines Profils (Anzeigename für Redakteure); leer, wenn es das Profil nicht gibt. */
    public static function profileNamespace(int $profile): string
    {
        if (!self::available()) {
            return '';
        }
        try {
            return Value::string(Profile::get($profile)?->getNamespace());
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Darf der Nutzer die YForm-Tabelle ansehen ($edit = false) bzw. bearbeiten ($edit = true)?
     * Dieselbe Prüfung wie im YForm-Tabellenmanager: rex_yform_manager_table::isGranted()
     * (Admins immer, sonst die Rechte „yform_manager_table_view“ bzw. „…_edit“).
     */
    public static function tableGranted(string $tableName, bool $edit): bool
    {
        $user = rex::getUser();
        if ($user === null || $tableName === '') {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        if (!class_exists(\rex_yform_manager_table::class)) {
            return false;
        }
        try {
            $table = \rex_yform_manager_table::get($tableName);

            return $table !== null && $table->isGranted($edit ? 'EDIT' : 'VIEW', $user);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Profile einer Tabelle (schlichter Tabellenname, ohne DB-Präfix).
     *
     * @return list<array{id: int, clang: ?int}>
     */
    public static function profilesOfTable(string $tableName): array
    {
        if (!self::available() || $tableName === '') {
            return [];
        }
        $out = [];
        foreach (Profile::getByTableName($tableName) as $profile) {
            $clang = $profile->getArticleClangId();
            $out[] = ['id' => Value::int($profile->getId()), 'clang' => $clang === null ? null : Value::int($clang)];
        }

        return $out;
    }

    /** Schema des Hosts: aus der yrewrite-Domain mit gleichem Host, sonst das der Server-Adresse. */
    private static function scheme(string $authority): string
    {
        if (rex_addon::get('yrewrite')->isAvailable()) {
            foreach (rex_yrewrite::getDomains() as $name => $domain) {
                if ($name === 'default') {
                    continue;
                }
                $p = parse_url((string) $domain->getUrl());
                if (!is_array($p) || !isset($p['host'], $p['scheme'])) {
                    continue;
                }
                $own = strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '');
                if ($own === $authority) {
                    return strtolower($p['scheme']);
                }
            }
        }
        $scheme = parse_url((string) rex::getServer(), PHP_URL_SCHEME);

        return is_string($scheme) && $scheme !== '' ? strtolower($scheme) : 'https';
    }
}
