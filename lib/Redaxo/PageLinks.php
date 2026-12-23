<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_article;
use rex_i18n;
use SeoAudit\Core\Finding;
use SeoAudit\Core\PageRef;

/**
 * Die anderen Seiten einer Dublette (Finding::$pages) zur Anzeige: Pfad mit ID als Klartext, dazu die
 * Adresse zum Bearbeiten. Pfad und Name sind der Stand von jetzt, nicht der von der Prüfung. Seiten, die
 * der Nutzer nicht sehen darf, zählen deshalb nur mit: Sie können inzwischen offline oder geschützt sein.
 *
 * @phpstan-type Page array{label: string, url: ?string}
 */
final class PageLinks
{
    /** Prüfungen, deren Fundstelle aus Namen anderer Seiten besteht, auch in Ergebnissen von vor 1.0.0-beta13 ohne Finding::$pages. */
    private const DUPLICATES = ['meta.title_unique', 'meta.description_unique', 'keyword.unique'];

    /** @var array<string, ?array{label: string, url: ?string, visible: bool}> Schlüssel der Seite => Anzeige, null: gibt es nicht mehr */
    private static array $known = [];

    /**
     * @param bool $allPages ohne Rechte eines Nutzers, für die Schnittstelle: Ihr Token gilt für die ganze Website
     *
     * @return array{pages: list<Page>, more: int, names: bool} more: Zahl der Seiten, die nicht dabeistehen; names: Die
     *     Fundstelle darf gezeigt werden. Bei Dubletten besteht sie aus Seitennamen vom Zeitpunkt der Prüfung. Ob der Nutzer
     *     eine gelöschte Seite sehen durfte, lässt sich nicht mehr sagen, deshalb bekommen sie nur Admins.
     */
    public static function forFinding(Finding $finding, bool $allPages = false): array
    {
        $keys = $finding->pages ?? [];
        self::load($keys);
        $pages = [];
        $hidden = 0;
        foreach ($keys as $key) {
            $page = self::$known[$key] ?? null;
            if ($page === null) {
                continue;
            }
            if ($allPages || $page['visible']) {
                $pages[] = ['label' => $page['label'], 'url' => $page['url']];
            } else {
                ++$hidden;
            }
        }

        return [
            'pages' => $pages,
            'more' => $pages !== [] || $hidden > 0 ? $hidden + max(0, (int) ($finding->params['count'] ?? 0) - count($keys)) : 0,
            'names' => !self::isDuplicate($finding) || ($pages === [] && $hidden === 0 && ($allPages || rex::getUser()?->isAdmin() === true)),
        ];
    }

    /** Nennt die Fundstelle andere Seiten statt einer Stelle auf dieser? */
    public static function isDuplicate(Finding $finding): bool
    {
        return $finding->pages !== null || in_array($finding->checkId, self::DUPLICATES, true);
    }

    /**
     * Listeneinträge als HTML, mit passendem Recht als Link zum Bearbeiten; leer ohne Seiten.
     * Sieht der Nutzer keine davon, steht nur ihre Zahl da.
     *
     * @param list<Page> $pages
     */
    public static function listItems(array $pages, int $more): string
    {
        $html = '';
        foreach ($pages as $page) {
            $label = rex_escape($page['label']);
            $html .= '<li>' . ($page['url'] !== null ? '<a href="' . rex_escape($page['url']) . '">' . $label . '</a>' : $label) . '</li>';
        }
        if ($more > 0) {
            $text = $pages !== [] ? Display::plural($more, 'seo_audit_tasks_more_pages') : Display::plural($more, 'seo_audit_other_pages_hidden');
            $html .= '<li>' . rex_escape(rex_i18n::rawMsg($text, (string) $more)) . '</li>';
        }

        return $html;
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

    /** @return array{label: string, url: ?string, visible: bool} */
    private static function entry(PageRef $ref, string $messageKey, string $path): array
    {
        $visible = PageRefRequest::mayView($ref);

        return [
            // strtr statt rawMsg-Parametern: Die ersetzt rex_i18n per preg_replace und wertet $1 im Namen aus.
            'label' => strtr(rex_i18n::rawMsg($messageKey), ['{0}' => $path, '{1}' => (string) $ref->id]),
            'url' => $visible ? PageRefRequest::editUrl($ref) : null,
            'visible' => $visible,
        ];
    }
}
