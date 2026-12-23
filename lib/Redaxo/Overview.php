<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_article;
use rex_category;
use rex_clang;
use rex_sql;
use rex_user;
use SeoAudit\Core\PageRef;

/**
 * Daten für Übersicht, Seiten und Aufgaben: gespeicherte Ergebnisse, beschränkt auf Seiten,
 * für die der Nutzer Kategorie- und Sprachrecht hat, mit Filter und Sortierung.
 *
 * @phpstan-type Row array{key: string, type: string, profile: int, source: ?string, id: int, clang: int, path: string, url: string, lang: string, keyword: string, lights: array{seo: string, readability: string, geo: string}, score: ?int, areas: array{seo: ?int, readability: ?int, geo: ?int}, gain: ?int, top: ?array{checkId: string, messageKey: string, count: int, impact: int}, openCount: int, current: bool, legacy: bool, checkedAt: string, status: list<string>, state: string, reason: string, mentions: list<int>, linked: list<int>, keywordsVersion: string}
 */
final class Overview
{
    /** Zwischen den Teilen eines Seitenpfads */
    public const PATH_SEPARATOR = ' › ';
    public const COLUMNS = ['page', 'lang', 'keyword', 'seo', 'readability', 'geo', 'score', 'checked', 'lever'];
    private const RANK = ['red' => 0, 'yellow' => 1, 'green' => 2, 'grey' => 3];

    /**
     * @param array{category: int, clang: int, red: bool, hideOffline: bool, sort: string, dir: string, type?: string} $query type: '' (alle), 'article' oder 'url'
     * @return list<Row>
     */
    public static function rows(array $query): array
    {
        $user = rex::getUser();

        return $user === null ? [] : self::collect($query, $user);
    }

    /**
     * Wie rows(), aber ohne Rechteprüfung: nur für Abrufe, die selbst angemeldet sind (Addon „api“ mit Token).
     *
     * @param array{category: int, clang: int, red: bool, hideOffline: bool, sort: string, dir: string, type?: string, id?: int, profile?: int} $query
     * @return list<Row>
     */
    public static function allRows(array $query): array
    {
        return self::collect($query, null);
    }

    /**
     * @param array{category: int, clang: int, red: bool, hideOffline: bool, sort: string, dir: string, type?: string, id?: int, profile?: int} $query id und profile: nur diese Seite bzw. dieses url-Profil
     * @param ?rex_user $user null: ohne Einschränkung
     * @return list<Row>
     */
    private static function collect(array $query, ?rex_user $user): array
    {
        $structure = $user?->getComplexPerm('structure');
        $clangPerm = $user?->getComplexPerm('clang');
        // Fehlt ein Rechteobjekt, ist die Seite gesperrt.
        $mayClang = static fn (int $clang): bool => $user === null || ($clangPerm !== null && $clangPerm->hasPerm($clang));
        $mayCategory = static fn (int $category): bool => $user === null || ($structure !== null && $structure->hasCategoryPerm($category));

        $typeFilter = (string) ($query['type'] ?? '');
        // Schon in der Abfrage eingrenzen: Der Stand jeder geladenen Seite kostet weitere Abfragen.
        $where = [];
        $params = [];
        foreach (['type' => $typeFilter, 'clang_id' => max(0, $query['clang']), 'ref_id' => $query['id'] ?? 0, 'profile_id' => $query['profile'] ?? 0] as $column => $value) {
            if ($value !== '' && $value !== 0) {
                $where[] = $column . ' = ?';
                $params[] = $value;
            }
        }

        $stored = rex_sql::factory()->getArray(
            'SELECT type, profile_id, title, ref_id, clang_id, state, state_reason, light_seo, light_readability, light_geo, score, focus_keyword, checked_at, queued, fingerprint, mentions, linked_articles, keywords_version, score_version, score_seo, score_readability, score_geo, gain, top_check, top_message_key, top_count, top_impact, open_count FROM '
            . rex::getTable('seo_audit_page') . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : ''),
            $params,
        );
        // Namen der url-Seiten laut url-Addon; null, wenn es nicht lesbar ist (dann gibt es keine url-Zeilen).
        $urlLabels = null;
        foreach ($stored as $row) {
            if ($row['type'] === PageRef::TYPE_URL) {
                $all = UrlPageSource::all();
                if ($all !== null) {
                    $urlLabels = [];
                    foreach ($all as $ref) {
                        $urlLabels[$ref->key()] = $ref->label;
                    }
                }
                break;
            }
        }
        // Stand der Seiten gesammelt holen: einzeln wären es zwei Abfragen je Artikel und fünf je url-Seite.
        $articleIds = [];
        $urlRefs = [];
        foreach ($stored as $row) {
            if ($row['type'] === PageRef::TYPE_ARTICLE) {
                $articleIds[(int) $row['clang_id']][] = (int) $row['ref_id'];
            } elseif ($row['type'] === PageRef::TYPE_URL) {
                $urlRefs[] = new PageRef(PageRef::TYPE_URL, (int) $row['ref_id'], (int) $row['clang_id'], '', (int) $row['profile_id']);
            }
        }
        $urlFingerprints = $urlLabels !== null ? Fingerprint::forUrls($urlRefs) : [];
        $fingerprints = [];
        foreach ($articleIds as $clang => $ids) {
            if ($mayClang($clang)) {
                $fingerprints[$clang] = Fingerprint::forArticles($ids, $clang);
            }
        }
        $urlRight = [];
        $urlOffline = [];
        $rows = [];
        foreach ($stored as $row) {
            $type = (string) $row['type'];
            $id = (int) $row['ref_id'];
            $clang = (int) $row['clang_id'];
            $profile = (int) $row['profile_id'];
            if (!$mayClang($clang)) {
                continue;
            }
            $ref = new PageRef($type, $id, $clang, '', $profile);
            $known = true;
            $source = null;
            $offline = false;
            if ($type === PageRef::TYPE_ARTICLE) {
                $article = rex_article::get($id, $clang);
                if ($article === null || !$mayCategory($article->getCategoryId())) {
                    continue;
                }
                if ($query['category'] > 0 && !in_array($query['category'], self::ancestors($article), true)) {
                    continue;
                }
                $offline = !$article->isOnline();
                $path = self::path($article);
            } elseif ($type === PageRef::TYPE_URL && $urlLabels !== null) {
                $urlRight[$profile] ??= $user === null || PageRefRequest::mayView($ref);
                if (!$urlRight[$profile]) {
                    continue;
                }
                if ($query['category'] > 0) {
                    // Kategorie der Seite ist die des Profil-Artikels.
                    $profileArticle = rex_article::get(UrlPageSource::profileArticleId($profile), $clang);
                    if ($profileArticle === null || !in_array($query['category'], self::ancestors($profileArticle), true)) {
                        continue;
                    }
                }
                // Eine Datensatz-Seite ist nur öffentlich, wenn der Artikel des Profils online ist.
                $offline = $urlOffline[$profile . ':' . $clang] ??= !ContextFactory::isOnlinePage($ref);
                $known = isset($urlLabels[$ref->key()]);
                $path = $urlLabels[$ref->key()] ?? (trim((string) $row['title']) !== '' ? trim((string) $row['title']) : '#' . $id);
                $source = UrlPageSource::profileNamespace($profile);
            } else {
                continue;
            }
            if ($query['hideOffline'] && $offline) {
                continue;
            }
            $ref = new PageRef($type, $id, $clang, $path, $profile);

            // Eine url-Seite, die das url-Addon nicht mehr kennt, zählt als nicht erreichbar, auch wenn ihr letzter Stand ok war.
            $state = $known ? (string) $row['state'] : 'unreachable';
            $lights = [
                'seo' => $state === 'ok' ? self::light((string) $row['light_seo']) : 'grey',
                'readability' => $state === 'ok' ? self::light((string) $row['light_readability']) : 'grey',
                'geo' => $state === 'ok' ? self::light((string) $row['light_geo']) : 'grey',
            ];
            if ($query['red'] && !in_array('red', $lights, true)) {
                continue;
            }

            // Bereichszahlen, Gewinn und Hebel gibt es nur aus der aktuellen Rechnung (Spec 7.3).
            $current = PageRepository::isCurrent($row);
            $fresh = $current && $state === 'ok';
            $areas = [
                'seo' => $fresh ? self::number($row['score_seo']) : null,
                'readability' => $fresh ? self::number($row['score_readability']) : null,
                'geo' => $fresh ? self::number($row['score_geo']) : null,
            ];
            $topImpact = $fresh ? self::number($row['top_impact']) : null;
            $top = $topImpact !== null && (string) $row['top_check'] !== '' ? [
                'checkId' => (string) $row['top_check'],
                'messageKey' => (string) $row['top_message_key'],
                'count' => (int) $row['top_count'],
                'impact' => $topImpact,
            ] : null;

            $status = [];
            if ($offline) {
                $status[] = 'offline';
            }
            if (!$known) {
                $status[] = 'url_missing';
            } elseif ($state === 'redirect') {
                $status[] = 'redirect';
            } elseif ($state !== 'ok') {
                $status[] = 'unchecked';
            }
            if ($known && ((int) $row['queued'] === 1 || !$current
                || (string) $row['fingerprint'] !== ($type === PageRef::TYPE_ARTICLE ? $fingerprints[$clang][$id] : $urlFingerprints[$ref->key()]))) {
                // Nie geprüft (noch ohne Zeitpunkt) ist etwas anderes als veraltet.
                $status[] = trim((string) ($row['checked_at'] ?? '')) === '' ? 'never_checked' : 'stale';
            }

            $rows[] = [
                'key' => $ref->key(),
                'type' => $type,
                'profile' => $profile,
                'source' => $source,
                'id' => $id,
                'clang' => $clang,
                'path' => $path,
                // Sprungziel ist die Detailseite; sie führt weiter zur Bearbeitung.
                'url' => PageRefRequest::detailUrl($ref),
                'lang' => (string) (rex_clang::get($clang)?->getName() ?? (string) $clang),
                'keyword' => (string) $row['focus_keyword'],
                'lights' => $lights,
                'score' => $state === 'ok' && $row['score'] !== null ? (int) $row['score'] : null,
                'areas' => $areas,
                'gain' => $fresh ? self::number($row['gain']) : null,
                'top' => $top,
                'openCount' => $fresh ? (int) $row['open_count'] : 0,
                'current' => $current,
                // Geprüft, aber nach alter Bewertung (nie geprüfte Zeilen zählen nicht).
                'legacy' => PageRepository::isLegacy($row),
                'checkedAt' => (string) ($row['checked_at'] ?? ''),
                'status' => $status,
                // Für die Abdeckung der Keywords (Coverage)
                'state' => $state,
                // Warum es kein Ergebnis gibt (state_reason); leer bei geprüften Seiten
                'reason' => $state === 'ok' ? '' : ($known ? (string) $row['state_reason'] : 'seo_audit_unreachable_url_missing'),
                'mentions' => self::ids((string) ($row['mentions'] ?? '')),
                'linked' => self::ids((string) ($row['linked_articles'] ?? '')),
                'keywordsVersion' => (string) $row['keywords_version'],
            ];
        }

        return self::sort($rows, $query['sort'], $query['dir']);
    }

    /** Gibt es überhaupt gespeicherte Ergebnisse? Billiger als alle Zeilen zu lesen. */
    public static function hasResults(): bool
    {
        // Ohne url-Addon sind gespeicherte url-Zeilen nicht sichtbar und zählen nicht.
        return UrlPageSource::available()
            ? rex_sql::factory()->getArray('SELECT 1 FROM ' . rex::getTable('seo_audit_page') . ' LIMIT 1') !== []
            : rex_sql::factory()->getArray('SELECT 1 FROM ' . rex::getTable('seo_audit_page') . ' WHERE type != ? LIMIT 1', [PageRef::TYPE_URL]) !== [];
    }

    /** Gibt es gespeicherte url-Seiten? Nur dann gibt es den Filter „Seitentyp“. */
    public static function hasUrlPages(): bool
    {
        return UrlPageSource::available() && rex_sql::factory()->getArray('SELECT 1 FROM ' . rex::getTable('seo_audit_page') . ' WHERE type = ? LIMIT 1', [PageRef::TYPE_URL]) !== [];
    }

    /** Sieht der Nutzer nur einen Teil der Website, weil ihm Kategorien oder Sprachen fehlen? */
    public static function limited(): bool
    {
        $user = rex::requireUser();

        return !$user->isAdmin() && !($user->getComplexPerm('structure')->hasAll() && $user->getComplexPerm('clang')->hasAll());
    }

    /**
     * Liegt für mindestens eine Seite ein Ergebnis vor? Vorgemerkte Seiten stehen auch auf ok, haben aber noch keins.
     *
     * @param list<Row> $rows
     */
    public static function anyChecked(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($row['state'] === 'ok' && $row['checkedAt'] !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Fehlende Werte (kein Score, keine Bereichszahl, kein Hebel, kein Keyword, nie geprüft) stehen immer
     * zuletzt, in welche Richtung auch sortiert wird.
     *
     * @param list<Row> $rows
     * @return list<Row>
     */
    public static function sort(array $rows, string $column, string $dir): array
    {
        $sign = $dir === 'desc' ? -1 : 1;
        usort($rows, static function (array $a, array $b) use ($column, $sign): int {
            [$na, $va] = self::sortKey($a, $column);
            [$nb, $vb] = self::sortKey($b, $column);
            if ($na !== $nb) {
                return $na <=> $nb;
            }
            $cmp = ($va <=> $vb) * $sign;

            // Der Schlüssel zuletzt: Gleichnamige Seiten behalten so beim Blättern ihre Reihenfolge.
            return ($cmp !== 0 ? $cmp : strcmp($a['path'], $b['path'])) ?: strcmp($a['key'], $b['key']);
        });

        return $rows;
    }

    /**
     * @param Row $row
     * @return array{int, int|string} erst 1 für Zeilen ohne Wert (sie stehen immer am Ende), dann der Wert
     */
    private static function sortKey(array $row, string $column): array
    {
        return match ($column) {
            'page' => [0, mb_strtolower($row['path'])],
            'lang' => [0, mb_strtolower($row['lang'])],
            'keyword' => [$row['keyword'] === '' ? 1 : 0, mb_strtolower($row['keyword'])],
            'seo', 'readability', 'geo' => [$row['areas'][$column] === null ? 1 : 0, $row['areas'][$column] ?? 0],
            'lever' => [$row['top'] === null ? 1 : 0, $row['top']['impact'] ?? 0],
            'checked' => [$row['checkedAt'] === '' ? 1 : 0, $row['checkedAt']],
            default => [$row['score'] === null ? 1 : 0, $row['score'] ?? 0],
        };
    }

    /**
     * Kategorien, auf die der Nutzer Recht hat, eingerückt in Baumreihenfolge.
     *
     * @return list<array{id: int, label: string}>
     */
    public static function categories(): array
    {
        $perm = rex::getUser()?->getComplexPerm('structure');
        $out = [];
        $walk = static function (array $cats, int $depth) use (&$walk, &$out, $perm): void {
            foreach ($cats as $cat) {
                /** @var rex_category $cat */
                if ($perm !== null && $perm->hasCategoryPerm($cat->getId())) {
                    $out[] = ['id' => $cat->getId(), 'label' => str_repeat('– ', $depth) . $cat->getName()];
                }
                $walk($cat->getChildren(false), $depth + 1);
            }
        };
        $walk(rex_category::getRootCategories(false), 0);

        return $out;
    }

    /** Kategoriepfad samt Artikelname: „Eltern › Kind › Name“ */
    public static function path(rex_article $article): string
    {
        $names = [];
        foreach ($article->getParentTree() as $cat) {
            $names[] = $cat->getName();
        }
        // Bei einer Startartikel-Seite ist die Kategorie selbst schon der letzte Eintrag.
        if (!$article->isStartArticle()) {
            $names[] = (string) $article->getName();
        }

        return implode(self::PATH_SEPARATOR, $names);
    }

    /** @return list<int> Kategorien, in denen der Artikel liegt, samt allen darüber */
    public static function ancestors(rex_article $article): array
    {
        $ids = [$article->getCategoryId()];
        foreach (preg_split('/\D+/', (string) $article->getPath(), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $id) {
            $ids[] = (int) $id;
        }

        return $ids;
    }

    /** @return list<int> */
    private static function ids(string $json): array
    {
        $decoded = json_decode($json, true);

        return is_array($decoded) ? array_values(array_map('intval', array_filter($decoded, 'is_numeric'))) : [];
    }

    private static function number(string|int|float|bool|null $value): ?int
    {
        return $value === null || $value === '' ? null : max(0, min(100, (int) $value));
    }

    private static function light(string $value): string
    {
        return isset(self::RANK[$value]) ? $value : 'grey';
    }
}
