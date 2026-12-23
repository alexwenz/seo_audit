<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Abdeckung der Keyword-Liste: Welche Seite ist einem Keyword zugeordnet, wer
 * konkurriert, wer erwähnt es, ohne auf die zugeordnete Seite zu verlinken.
 * Die Seiten kommen aus Overview::rows() und damit nur so weit, wie der Nutzer
 * Kategorie- und Sprachrecht hat.
 */
final class Coverage
{
    /**
     * @return list<array{keyword: array{id: int, keyword: string, synonyms: list<string>, note: string}, assigned: list<array<string, mixed>>, competing: bool, mentionsWithoutLink: list<array<string, mixed>>, stale: bool}>
     */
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
     * @param list<array<string, mixed>> $pages Zeilen aus Overview::rows()
     * @return list<array{keyword: array{id: int, keyword: string, synonyms: list<string>, note: string}, assigned: list<array<string, mixed>>, competing: bool, mentionsWithoutLink: list<array<string, mixed>>, stale: bool}>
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
                $focus = self::normalize((string) $page['keyword']);
                if ($focus !== '' && in_array($focus, $names, true)) {
                    $assigned[] = $page;
                    $assignedKeys[] = self::pageKey($page);
                    if (self::isArticle($page)) {
                        $assignedArticleIds[] = $page['id'];
                    }
                }
            }

            $without = [];
            if ($assigned !== []) {
                foreach ($pages as $page) {
                    if ($page['state'] !== 'ok' || $page['keywordsVersion'] !== $currentVersion
                        || !self::isArticle($page)
                        || in_array(self::pageKey($page), $assignedKeys, true)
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
     * Eindeutiger Schlüssel einer Seite (Typ:Profil:ID:Sprache); IDs allein kollidieren zwischen Artikeln und url-Daten.
     *
     * @param array<string, mixed> $page
     */
    private static function pageKey(array $page): string
    {
        return (string) ($page['key'] ?? ('article:0:' . $page['id'] . ':0'));
    }

    /** @param array<string, mixed> $page */
    private static function isArticle(array $page): bool
    {
        return ($page['type'] ?? 'article') === 'article';
    }

    private static function normalize(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }
}
