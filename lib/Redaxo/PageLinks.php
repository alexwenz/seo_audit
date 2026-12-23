<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_article;
use rex_i18n;
use SeoAudit\Core\Finding;
use SeoAudit\Core\PageRef;

/**
 * Die anderen Seiten einer Dublette (Finding::$pages) zur Anzeige: Pfad mit ID als Klartext, dazu die
 * Adresse zum Bearbeiten, wenn der Nutzer das Recht hat.
 */
final class PageLinks
{
    /** @var array<string, ?array{label: string, url: ?string}> Schlüssel der Seite => Anzeige, null: gibt es nicht mehr */
    private static array $known = [];

    /** @return array{pages: list<array{label: string, url: ?string}>, more: int} more: Zahl der Seiten, die nicht dabeistehen */
    public static function forFinding(Finding $finding): array
    {
        $keys = $finding->pages ?? [];
        self::load($keys);
        $pages = array_values(array_filter(array_map(static fn (string $key): ?array => self::$known[$key] ?? null, $keys)));

        return [
            'pages' => $pages,
            'more' => $pages !== [] ? max(0, (int) ($finding->params['count'] ?? 0) - count($keys)) : 0,
        ];
    }

    /** @param list<string> $keys */
    private static function load(array $keys): void
    {
        $urlRefs = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, self::$known)) {
                continue;
            }
            self::$known[$key] = null;
            $ref = PageRef::fromKey($key);
            if ($ref === null) {
                continue;
            }
            if ($ref->type === PageRef::TYPE_URL) {
                $urlRefs[$key] = $ref;
                continue;
            }
            $article = rex_article::get($ref->id, $ref->clang);
            if ($article !== null) {
                self::$known[$key] = self::entry($ref, 'seo_audit_other_page_article', Overview::path($article));
            }
        }
        // Der Titel einer Datensatz-Seite wäre bei einer Dublette derselbe, ihr Pfad ist eindeutig.
        foreach (UrlPageSource::addresses(array_values($urlRefs)) as $key => $address) {
            self::$known[$key] = self::entry($urlRefs[$key], 'seo_audit_other_page_url', $address['path']);
        }
    }

    /** @return array{label: string, url: ?string} */
    private static function entry(PageRef $ref, string $messageKey, string $path): array
    {
        return [
            // strtr statt rawMsg-Parametern: Die ersetzt rex_i18n per preg_replace und wertet $1 im Namen aus.
            'label' => strtr(rex_i18n::rawMsg($messageKey), ['{0}' => $path, '{1}' => (string) $ref->id]),
            'url' => PageRefRequest::mayView($ref) ? PageRefRequest::editUrl($ref) : null,
        ];
    }
}
