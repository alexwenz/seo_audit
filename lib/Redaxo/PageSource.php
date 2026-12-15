<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_addon;
use rex_sql;
use rex_yrewrite;
use rex_yrewrite_domain;
use SeoAudit\Core\PageRef;

/**
 * Die prüfbaren Seiten und wo sie liegen: alle Artikel je Sprache, dazu die
 * Datensatz-Seiten des url-Addons, wenn es verfügbar ist.
 */
final class PageSource
{
    public const TYPE_ARTICLE = PageRef::TYPE_ARTICLE;

    /** @return list<PageRef> */
    public function articles(): array
    {
        $rows = rex_sql::factory()->getArray(
            'SELECT a.id, a.clang_id, a.name FROM ' . rex::getTable('article') . ' a'
            . ' INNER JOIN ' . rex::getTable('clang') . ' c ON c.id = a.clang_id'
            . ' ORDER BY a.id, a.clang_id',
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = new PageRef(self::TYPE_ARTICLE, (int) $row['id'], (int) $row['clang_id'], (string) $row['name']);
        }

        return $out;
    }

    /**
     * Wo ein Artikel im Frontend liegt.
     *
     * - domain: yrewrite-Domain des Artikels (null ohne yrewrite)
     * - path: absoluter Pfad samt Query für den Abruf, null ohne eigene Adresse
     * - publicUrl: vollständige öffentliche Adresse, null, wenn sie sich nicht
     *   bestimmen lässt (ohne yrewrite bzw. "default"-Domain)
     * - redirect: Weiterleitungsziel, wenn yrewrite den Artikel weiterleitet
     *
     * @return array{domain: ?rex_yrewrite_domain, path: ?string, publicUrl: ?string, redirect: ?string}
     */
    public static function locate(int $id, int $clang): array
    {
        if (!rex_addon::get('yrewrite')->isAvailable()) {
            $url = rex_getUrl($id, $clang, [], '&');
            $p = parse_url($url);
            $path = is_array($p) ? ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '') : null;
            if ($path !== null && !str_starts_with($path, '/')) {
                $path = '/' . $path;
            }

            return ['domain' => null, 'path' => $path, 'publicUrl' => null, 'redirect' => null];
        }

        $domain = rex_yrewrite::getDomainByArticleId($id, $clang);
        $name = $domain->getName();
        $paths = rex_yrewrite::getPathsByDomain($name);
        if (isset($paths[$id][$clang])) {
            $rel = (string) $paths[$id][$clang];
            // Die Default-Domain hat keinen festen Pfad: getPath() hängt an SCRIPT_NAME (in der CLI './').
            $base = $name === 'default' ? '/' : $domain->getPath();

            return [
                'domain' => $domain,
                'path' => $base . ltrim($rel, $name === 'default' ? '/' : ''),
                'publicUrl' => $name === 'default' ? null : $domain->getUrl() . $rel,
                'redirect' => null,
            ];
        }

        $redirection = rex_yrewrite::$paths['redirections'][$name][$id][$clang] ?? null;
        $redirect = null;
        if (is_array($redirection)) {
            if (isset($redirection['url'])) {
                $redirect = (string) $redirection['url'];
            } elseif (isset($redirection['id'])) {
                $redirect = rex_getUrl((int) $redirection['id'], (int) ($redirection['clang'] ?? $clang));
            }
        }

        return ['domain' => $domain, 'path' => null, 'publicUrl' => null, 'redirect' => $redirect];
    }

    /** Letztes Pfadsegment der Adresse, URL-decodiert; leer für die Startseite. */
    public static function slug(?string $path): string
    {
        if ($path === null) {
            return '';
        }
        $path = (string) parse_url($path, PHP_URL_PATH);
        $segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== ''));
        $last = $segments === [] ? '' : rawurldecode($segments[count($segments) - 1]);

        return $last === 'index.php' ? '' : $last;
    }
}
