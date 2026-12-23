<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_article;
use rex_sql;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\SiteIndex;
use SeoAudit\Core\Text\TextNormalizer;

/**
 * Dubletten über die zuletzt gespeicherten Prüfungen (rex_seo_audit_page).
 * Verglichen werden nur Online-Seiten derselben Sprache und derselben yrewrite-Domain, ohne die geprüfte Seite,
 * normalisiert und ohne Groß-/Kleinschreibung.
 *
 * @phpstan-type StoredPage array{type: string, profile_id: int, ref_id: int, clang_id: int, title: string, description: string, keyword: string, label: string}
 */
final class DbSiteIndex implements SiteIndex
{
    /** @var list<StoredPage>|null */
    private ?array $rows = null;

    /** @var array<string, ?string> Schlüssel einer url-Seite => Host, null: gibt es nicht mehr */
    private array $hosts = [];

    public function __construct(private readonly PageRef $current)
    {
    }

    public function pagesWithTitle(string $title): array
    {
        return $this->matching('title', $title);
    }

    public function pagesWithDescription(string $description): array
    {
        return $this->matching('description', $description);
    }

    public function pagesWithKeyword(string $keyword): array
    {
        return $this->matching('keyword', $keyword);
    }

    /** @return list<PageRef> */
    private function matching(string $field, string $value): array
    {
        $needle = self::normalize($value);
        if ($needle === '') {
            return [];
        }
        $matches = array_filter($this->rows(), static fn (array $row): bool => $row[$field] === $needle);
        $this->loadHosts($matches);
        $out = [];
        $site = null;
        foreach ($matches as $row) {
            $article = $row['type'] === PageSource::TYPE_ARTICLE ? rex_article::get($row['ref_id'], $row['clang_id']) : null;
            // Zeile eines gelöschten Artikels (Rest eines Löschens ohne Aufräumen): überspringen.
            if ($row['type'] === PageSource::TYPE_ARTICLE && $article === null) {
                continue;
            }
            $ref = new PageRef($row['type'], $row['ref_id'], $row['clang_id'], $article !== null ? (string) $article->getName() : $row['label'], $row['profile_id']);
            // Ebenso die Zeile einer url-Seite, die es nicht mehr gibt.
            if ($ref->type === PageRef::TYPE_URL && $this->hosts[$ref->key()] === null) {
                continue;
            }
            // Offline heißt nicht öffentlich: Eine Arbeitskopie macht das Original nicht zur Dublette.
            if (!ContextFactory::isOnlinePage($ref)) {
                continue;
            }
            // Geschützte Seiten werden nicht geprüft und tauchen hier nicht als Dublette auf.
            if (ContextFactory::isRestrictedPage($ref)) {
                continue;
            }
            // Jede Domain ist eine eigene Website: „Kontakt“ darf es auf jeder geben.
            if (PageDomain::site($ref, $this->hosts[$ref->key()] ?? null) !== ($site ??= PageDomain::site($this->current))) {
                continue;
            }
            $out[] = $ref;
        }

        return $out;
    }

    /**
     * Hosts der gefundenen url-Seiten gesammelt holen: Bei vielen gleichen Titeln wären es sonst zwei Abfragen je Fund.
     *
     * @param array<int, StoredPage> $matches
     */
    private function loadHosts(array $matches): void
    {
        $refs = [];
        foreach ($matches as $row) {
            if ($row['type'] === PageRef::TYPE_URL) {
                $ref = new PageRef(PageRef::TYPE_URL, $row['ref_id'], $row['clang_id'], '', $row['profile_id']);
                if (!array_key_exists($ref->key(), $this->hosts)) {
                    $refs[] = $ref;
                }
            }
        }
        $found = UrlPageSource::hosts($refs);
        foreach ($refs as $ref) {
            $this->hosts[$ref->key()] = $found[$ref->key()] ?? null;
        }
    }

    /** @return list<array{type: string, profile_id: int, ref_id: int, clang_id: int, title: string, description: string, keyword: string, label: string}> */
    private function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        $result = rex_sql::factory()->getArray(
            'SELECT type, profile_id, ref_id, clang_id, title, description, focus_keyword FROM ' . rex::getTable('seo_audit_page')
            . ' WHERE clang_id = ? AND NOT (type = ? AND profile_id = ? AND ref_id = ?)',
            [$this->current->clang, $this->current->type, $this->current->profile, $this->current->id],
        );
        $this->rows = [];
        foreach ($result as $r) {
            $this->rows[] = [
                'type' => (string) $r['type'],
                'profile_id' => (int) $r['profile_id'],
                'ref_id' => (int) $r['ref_id'],
                'clang_id' => (int) $r['clang_id'],
                'title' => self::normalize((string) $r['title']),
                'description' => self::normalize((string) $r['description']),
                'keyword' => self::normalize((string) $r['focus_keyword']),
                'label' => (string) $r['title'],
            ];
        }

        return $this->rows;
    }

    private static function normalize(string $s): string
    {
        return mb_strtolower(TextNormalizer::clean($s), 'UTF-8');
    }
}
