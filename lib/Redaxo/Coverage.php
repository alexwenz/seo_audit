<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use SeoAudit\Core\PageRef;

/**
 * Abdeckung der Keyword-Liste: Welche Seite ist einem Keyword zugeordnet, wer
 * konkurriert, wer erwähnt es, ohne auf die zugeordnete Seite zu verlinken.
 * Die Seiten kommen aus Overview::rows() und damit nur so weit, wie der Nutzer
 * Kategorie- und Sprachrecht hat.
 *
 * @phpstan-import-type Row from Overview
 *
 * @phpstan-type CoverageEntry array{keyword: array{id: int, keyword: string, synonyms: list<string>, note: string}, assigned: list<Row>, competing: bool, mentionsWithoutLink: list<Row>, stale: bool}
 */
final class Coverage
{
    /** @return list<CoverageEntry> */
    public static function forClang(int $clang): array
    {
        $repository = new KeywordRepository();
        $keywords = $repository->all($clang);
        if ($keywords === []) {
            return [];
        }
        $pages = Overview::rows(['category' => 0, 'clang' => $clang, 'red' => false, 'hideOffline' => false, 'sort' => 'page', 'dir' => 'asc']);
        // Zuordnung und Konkurrenz gelten für alle Seiten (Artikel und url-Seiten); Erwähnungen und Verweise nennen Artikel-IDs.

        return self::build($keywords, $pages, $repository->version($clang));
    }

    /**
     * @param list<array{id: int, keyword: string, synonyms: list<string>, note: string}> $keywords
     * @param list<Row> $pages
     * @return list<CoverageEntry>
     */
    public static function build(array $keywords, array $pages, string $currentVersion): array
    {
        // Erwähnungen einer Seite gelten nur, wenn sie mit dieser Liste ermittelt wurden.
        $stale = false;
        foreach ($pages as $page) {
            if ($page['state'] === 'ok' && $page['keywordsVersion'] !== $currentVersion) {
                $stale = true;
                break;
            }
        }

        $out = [];
        foreach ($keywords as $keyword) {
            $names = [self::normalize($keyword['keyword'])];
            foreach ($keyword['synonyms'] as $synonym) {
                $names[] = self::normalize($synonym);
            }
            $assigned = [];
            $assignedKeys = [];
            $assignedArticleIds = [];
            foreach ($pages as $page) {
                $focus = self::normalize($page['keyword']);
                if ($focus !== '' && in_array($focus, $names, true)) {
                    $assigned[] = $page;
                    // IDs allein kollidieren zwischen Artikeln und url-Daten.
                    $assignedKeys[] = $page['key'];
                    if ($page['type'] === PageRef::TYPE_ARTICLE) {
                        $assignedArticleIds[] = $page['id'];
                    }
                }
            }

            $without = [];
            if ($assigned !== []) {
                foreach ($pages as $page) {
                    if ($page['state'] !== 'ok' || $page['keywordsVersion'] !== $currentVersion
                        || $page['type'] !== PageRef::TYPE_ARTICLE
                        || in_array($page['key'], $assignedKeys, true)
                        || !in_array($keyword['id'], $page['mentions'], true)
                        || array_intersect($assignedArticleIds, $page['linked']) !== []) {
                        continue;
                    }
                    $without[] = $page;
                }
            }

            $out[] = [
                'keyword' => $keyword,
                'assigned' => $assigned,
                'competing' => count($assigned) > 1,
                'mentionsWithoutLink' => $without,
                'stale' => $stale,
            ];
        }

        return $out;
    }

    /**
     * Wie viele Keywords eine zugeordnete Seite haben, nach derselben Regel wie build(), aber ohne Erwähnungen und
     * Konkurrenz: für die Zahlen auf der Übersicht.
     *
     * @param list<array{id: int, keyword: string, synonyms: list<string>, note: string}> $keywords
     * @param list<string> $focus Fokus-Keywords der Seiten derselben Sprache
     */
    public static function countAssigned(array $keywords, array $focus): int
    {
        $used = [];
        foreach (array_unique($focus) as $value) {
            $used[self::normalize($value)] = true;
        }
        unset($used['']);
        $count = 0;
        foreach ($keywords as $keyword) {
            foreach ([$keyword['keyword'], ...$keyword['synonyms']] as $name) {
                if (isset($used[self::normalize($name)])) {
                    ++$count;
                    break;
                }
            }
        }

        return $count;
    }

    private static function normalize(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }
}
