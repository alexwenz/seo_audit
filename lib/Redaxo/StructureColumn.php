<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_article;
use rex_extension;
use rex_extension_point;
use rex_i18n;
use rex_logger;
use rex_sql;
use rex_url;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\Value;
use Throwable;

/**
 * Spalte „SEO“ in der Strukturverwaltung: je Artikel die Punktzahl, je Kategorie die Zahl der Seiten mit
 * Fehlern oder Hinweisen. Im Fehlerfall fehlt die Spalte, die Seite bleibt unverändert.
 */
final class StructureColumn
{
    private const LIGHTS = ['light_seo', 'light_readability', 'light_geo'];

    /**
     * Extension Point PAGE_STRUCTURE_HEADER: Er kommt nur auf der Strukturseite und kennt Kategorie und Sprache.
     *
     * @param rex_extension_point<string> $ep
     */
    public static function register(rex_extension_point $ep): void
    {
        $category = Value::int($ep->getParam('category_id', 0));
        $clang = Value::int($ep->getParam('clang', 0));
        rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep) use ($category, $clang): string {
            $html = Value::string($ep->getSubject());
            try {
                return self::apply($html, $category, $clang);
            } catch (Throwable $e) {
                rex_logger::logException($e);

                return $html;
            }
        });
    }

    private static function apply(string $html, int $category, int $clang): string
    {
        $ids = StructureTable::ids($html);

        return StructureTable::insert($html, rex_escape(rex_i18n::rawMsg('seo_audit_structure_head')), [
            'category' => $ids['category'] !== [] ? self::categories($ids['category'], $category, $clang) : [],
            'article' => $ids['article'] !== [] ? self::articles($ids['article'], $category, $clang) : [],
        ]);
    }

    /**
     * @param non-empty-list<int> $ids Artikel der Kategorie $category
     * @return array<int, string>
     */
    private static function articles(array $ids, int $category, int $clang): array
    {
        if (!rex::requireUser()->getComplexPerm('structure')->hasCategoryPerm($category)) {
            return [];
        }
        $stored = [];
        foreach (rex_sql::factory()->getArray(
            'SELECT ref_id, state, score, checked_at, queued, fingerprint, score_version FROM ' . rex::getTable('seo_audit_page')
            . ' WHERE type = ? AND profile_id = 0 AND clang_id = ? AND ref_id IN (' . implode(',', $ids) . ')',
            [PageRef::TYPE_ARTICLE, $clang],
        ) as $row) {
            $stored[(int) $row['ref_id']] = $row;
        }
        $fingerprints = Fingerprint::forArticles(array_keys($stored), $clang);

        $cells = [];
        foreach ($ids as $id) {
            $row = $stored[$id] ?? null;
            $url = PageRefRequest::detailUrl(new PageRef(PageRef::TYPE_ARTICLE, $id, $clang, ''));
            $status = match (true) {
                $row === null || trim((string) ($row['checked_at'] ?? '')) === '' => 'never_checked',
                $row['state'] === 'redirect' => 'redirect',
                $row['state'] !== 'ok' || $row['score'] === null => 'unchecked',
                default => null,
            };
            if ($status !== null) {
                $cells[$id] = self::mark(Display::symbol('grey'), self::msg('seo_audit_structure_state', rex_i18n::rawMsg('seo_audit_status_' . $status)), $url);
                continue;
            }
            $score = (int) $row['score'];
            $stale = (int) $row['queued'] === 1 || !PageRepository::isCurrent($row) || (string) $row['fingerprint'] !== $fingerprints[$id];
            $text = self::msg('seo_audit_structure_score', (string) $score);
            $cells[$id] = self::mark(
                Display::ring($score, 16) . '<span aria-hidden="true">' . $score . '</span>',
                $stale ? self::msg('seo_audit_structure_stale', $text) : $text,
                $url,
                $stale,
            );
        }

        return $cells;
    }

    /**
     * Gezählt werden dieselben Seiten, die die Übersicht mit Kategorie, Sprache und „Offline ausblenden“ zeigt.
     *
     * @param non-empty-list<int> $ids Unterkategorien von $category (oder Einstiegspunkte des Nutzers)
     * @return array<int, string>
     */
    private static function categories(array $ids, int $category, int $clang): array
    {
        $perm = rex::requireUser()->getComplexPerm('structure');
        /** @var array<int, CategoryTally> $tallies */
        $tallies = [];
        foreach ($ids as $id) {
            if ($perm->hasCategoryPerm($id)) {
                $tallies[$id] = new CategoryTally();
            }
        }
        self::countArticles($tallies, $category, $clang);
        self::countUrlPages($tallies, $clang);

        $cells = [];
        foreach ($tallies as $id => $tally) {
            $color = $tally->color();
            $total = $tally->total();
            if ($total === 0) {
                $cells[$id] = self::mark(Display::symbol('grey'), rex_i18n::rawMsg('seo_audit_structure_none'), null);
                continue;
            }
            $key = match ($color) {
                'red' => Display::plural($total, 'seo_audit_structure_red'),
                'yellow' => Display::plural($total, 'seo_audit_structure_yellow'),
                'green' => Display::plural($total, 'seo_audit_structure_green'),
                default => Display::plural($total, 'seo_audit_structure_grey'),
            };
            $text = self::msg($key, (string) $tally->count(), (string) $total);
            $short = '';
            if ($color === 'red' || $color === 'yellow') {
                $short = '<span aria-hidden="true">' . $tally->count() . ' <small>' . rex_escape(self::msg('seo_audit_structure_of', (string) $total)) . '</small></span>';
                if ($tally->unchecked() > 0) {
                    $text = self::msg('seo_audit_structure_unchecked', $text, (string) $tally->unchecked());
                }
            }
            $params = ['category' => $id, 'language' => $clang, 'hide_offline' => 1] + (in_array($color, ['red', 'yellow'], true) ? ['light' => $color] : []);
            $cells[$id] = self::mark(Display::symbol($color) . $short, $text, rex_url::backendPage('seo_audit/overview', $params, false));
        }

        return $cells;
    }

    /** @param array<int, CategoryTally> $tallies */
    private static function countArticles(array $tallies, int $category, int $clang): void
    {
        $where = '';
        $params = [PageRef::TYPE_ARTICLE, $clang];
        if ($category > 0) {
            $where = ' AND a.path LIKE ?';
            $params[] = '%|' . $category . '|%';
        }
        foreach (rex_sql::factory()->getArray(
            'SELECT a.id, a.parent_id, a.path, a.startarticle, p.state, p.light_seo, p.light_readability, p.light_geo FROM ' . rex::getTable('seo_audit_page') . ' p'
            . ' INNER JOIN ' . rex::getTable('article') . ' a ON a.id = p.ref_id AND a.clang_id = p.clang_id'
            . ' WHERE p.type = ? AND p.clang_id = ? AND a.status = 1' . $where,
            $params,
        ) as $row) {
            $in = array_map('intval', preg_split('/\D+/', (string) $row['path'], -1, PREG_SPLIT_NO_EMPTY) ?: []);
            // Ein Startartikel liegt in seiner eigenen Kategorie.
            $in[] = (int) ((int) $row['startarticle'] === 1 ? $row['id'] : $row['parent_id']);
            self::count($tallies, $in, (string) $row['state'], $row);
        }
    }

    /**
     * Seiten des url-Addons zählen zur Kategorie ihres Profil-Artikels.
     *
     * @param array<int, CategoryTally> $tallies
     */
    private static function countUrlPages(array $tallies, int $clang): void
    {
        $rows = !UrlPageSource::available() ? [] : rex_sql::factory()->getArray(
            'SELECT profile_id, ref_id, state, light_seo, light_readability, light_geo FROM ' . rex::getTable('seo_audit_page') . ' WHERE type = ? AND clang_id = ?',
            [PageRef::TYPE_URL, $clang],
        );
        $all = $rows !== [] ? UrlPageSource::all() : null;
        if ($all === null) {
            return;
        }
        $known = [];
        foreach ($all as $ref) {
            $known[$ref->key()] = true;
        }
        $in = [];
        foreach ($rows as $row) {
            $profile = (int) $row['profile_id'];
            $ref = new PageRef(PageRef::TYPE_URL, (int) $row['ref_id'], $clang, '', $profile);
            if (!isset($in[$profile])) {
                $article = PageRefRequest::mayView($ref) ? rex_article::get(UrlPageSource::profileArticleId($profile), $clang) : null;
                $in[$profile] = $article !== null ? Overview::ancestors($article) : [];
            }
            self::count($tallies, $in[$profile], isset($known[$ref->key()]) ? (string) $row['state'] : 'unreachable', $row);
        }
    }

    /**
     * @param array<int, CategoryTally> $tallies
     * @param list<int> $categories
     * @param array<string, scalar|null> $row
     */
    private static function count(array $tallies, array $categories, string $state, array $row): void
    {
        foreach (array_unique($categories) as $id) {
            if (isset($tallies[$id])) {
                $tallies[$id]->add($state, array_map(static fn (string $key): string => (string) $row[$key], self::LIGHTS));
            }
        }
    }

    /**
     * Kurzform zum Sehen, ganzer Satz als Tooltip und für Screenreader.
     *
     * @param string $visible fertiges HTML, für Screenreader ausgeblendet
     */
    private static function mark(string $visible, string $text, ?string $url, bool $stale = false): string
    {
        $text = rex_escape($text);
        $attributes = ' class="seo-audit-mark' . ($stale ? ' is-stale' : '') . '" title="' . $text . '"';
        $content = $visible . '<span class="sr-only">' . $text . '</span>';

        return $url !== null ? '<a href="' . rex_escape($url) . '"' . $attributes . '>' . $content . '</a>' : '<span' . $attributes . '>' . $content . '</span>';
    }

    private static function msg(string $key, string ...$values): string
    {
        return rex_i18n::rawMsg($key, ...$values);
    }
}
