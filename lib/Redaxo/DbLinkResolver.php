<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_addon;
use rex_article;
use rex_sql;
use rex_yrewrite;
use SeoAudit\Core\LinkKind;
use SeoAudit\Core\LinkResolver;
use SeoAudit\Core\LinkTarget;
use SeoAudit\Core\PageRef;
use Throwable;

/**
 * Ordnet Links im gerenderten HTML ein: Artikel (online, offline, fehlt),
 * Datei, Anker, Mail, Telefon oder extern.
 *
 * Interne Adressen sind redaxo://-Links, relative Pfade und absolute Adressen
 * auf einem der eigenen Hosts. Pfade werden über die yrewrite-Pfadliste
 * aufgelöst, index.php?article_id=… über rex_article::get().
 */
final class DbLinkResolver implements LinkResolver
{
    /** @var list<string> */
    private readonly array $ownHosts;

    /** @var array<string, LinkTarget> */
    private array $cache = [];

    /** @var array<string, array<string, array{int, int}>>|null Domainname => relativer Pfad => [id, clang] */
    private ?array $pathIndex = null;

    /**
     * @param list<string> $ownHosts Hosts ohne Port
     * @param ?string $domainName yrewrite-Domain der geprüften Seite
     * @param string $pagePath Pfad der geprüften Seite, für relative Links
     * @param list<int> $allowedOffline Offline-Artikel, auf die verlinkt werden darf (gelten als online)
     */
    public function __construct(
        array $ownHosts,
        private readonly ?string $domainName,
        private readonly string $pagePath,
        private readonly int $clang,
        private readonly MediaUrlParser $media,
        private readonly array $allowedOffline = [],
    ) {
        $this->ownHosts = array_values(array_map('strtolower', $ownHosts));
    }

    public function resolve(string $href): LinkTarget
    {
        return $this->cache[$href] ??= $this->classify(trim($href));
    }

    private function classify(string $href): LinkTarget
    {
        if ($href === '' || str_starts_with($href, '#')) {
            return new LinkTarget(LinkKind::Anchor);
        }
        $lower = strtolower($href);
        if (str_starts_with($lower, 'mailto:')) {
            return new LinkTarget(LinkKind::Mail);
        }
        if (str_starts_with($lower, 'tel:')) {
            return new LinkTarget(LinkKind::Tel);
        }
        if (preg_match('~^redaxo://(\d+)(?:-(\d+))?~i', $href, $m) === 1) {
            return $this->article((int) $m[1], isset($m[2]) ? (int) $m[2] : $this->clang, null);
        }

        $p = parse_url(str_starts_with($href, '//') ? 'https:' . $href : $href);
        if (!is_array($p)) {
            return new LinkTarget(LinkKind::External);
        }
        $host = null;
        if (isset($p['scheme']) || isset($p['host'])) {
            $scheme = strtolower($p['scheme'] ?? '');
            $host = isset($p['host']) ? strtolower($p['host']) : null;
            if (!in_array($scheme, ['http', 'https'], true) || $host === null || !in_array($host, $this->ownHosts, true)) {
                return new LinkTarget(LinkKind::External, $host);
            }
        }

        if ($this->media->fileName($href) !== null) {
            return new LinkTarget(LinkKind::File, $host);
        }

        $path = $p['path'] ?? '';
        parse_str($p['query'] ?? '', $query);
        if ((basename($path) === 'index.php' || $path === '') && isset($query['article_id']) && is_numeric($query['article_id'])) {
            $clang = isset($query['clang']) && is_numeric($query['clang']) ? (int) $query['clang'] : $this->clang;

            return $this->article((int) $query['article_id'], $clang, $host);
        }
        if ($path === '' && isset($p['fragment']) && $host === null && !isset($p['query'])) {
            return new LinkTarget(LinkKind::Anchor);
        }
        $path = $this->absolutePath($path, $host);
        if ($path === '/index.php') {
            $path = '/';
        }
        // Dateien und Skripte (auch Backend-Links wie /redaxo/index.php) sind keine Artikel.
        if (preg_match('~\.[a-z0-9]{2,5}$~i', $path) === 1 && preg_match('~\.html?$~i', $path) !== 1) {
            return new LinkTarget(LinkKind::File, $host);
        }

        return $this->byPath(rawurldecode($path), $host);
    }

    /** Relativen Pfad gegen die geprüfte Seite auflösen, Punkt-Segmente entfernen. */
    private function absolutePath(string $path, ?string $host): string
    {
        $page = str_starts_with($this->pagePath, '/') ? $this->pagePath : '/' . $this->pagePath;
        if ($path === '') {
            $path = $host === null ? $page : '/';
        } elseif (!str_starts_with($path, '/')) {
            $path = substr($page, 0, (int) strrpos($page, '/') + 1) . $path;
        }
        $out = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($out);
            } elseif ($segment !== '.') {
                $out[] = $segment;
            }
        }
        $result = implode('/', $out);

        return str_starts_with($result, '/') ? $result : '/' . $result;
    }

    private function byPath(string $path, ?string $host): LinkTarget
    {
        if (!rex_addon::get('yrewrite')->isAvailable()) {
            if (trim($path, '/') === '') {
                return $this->article(rex_article::getSiteStartArticleId(), $this->clang, $host);
            }

            // Ohne yrewrite lässt sich ein freier Pfad keinem Artikel zuordnen.
            return new LinkTarget(LinkKind::InternalOnline, $host);
        }

        $index = $this->pathIndex();
        $domains = [];
        foreach (rex_yrewrite::getDomains() as $name => $domain) {
            if ($host === null ? $name === $this->domainName : strtolower($domain->getHost()) === $host) {
                $domains[$name] = $domain;
            }
        }
        // Eigener Host ohne eigene yrewrite-Domain (z. B. die Live-Domain in own_hosts): alle Domains durchsuchen.
        if ($domains === []) {
            $domains = rex_yrewrite::getDomains();
        }
        foreach ($domains as $name => $domain) {
            $prefix = $domain->getPath();
            $rel = str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : ltrim($path, '/');
            $key = self::key($rel);
            if (isset($index[$name][$key])) {
                [$id, $clang] = $index[$name][$key];

                // id 0: yrewrite leitet auf eine externe Adresse weiter.
                return $id > 0 ? $this->article($id, $clang, $host) : new LinkTarget(LinkKind::InternalOnline, $host);
            }
        }

        if ($this->isForwardOrUrlAddon($path)) {
            return new LinkTarget(LinkKind::InternalOnline, $host);
        }

        return new LinkTarget(LinkKind::InternalMissing, $host);
    }

    /**
     * Pfade aller Artikel je Domain. Kategorien, die yrewrite auf eine
     * Unterseite weiterleitet, zeigen auf das Ziel der Weiterleitung.
     *
     * @return array<string, array<string, array{int, int}>>
     */
    private function pathIndex(): array
    {
        if ($this->pathIndex !== null) {
            return $this->pathIndex;
        }
        $this->pathIndex = [];
        foreach (rex_yrewrite::$paths['redirections'] ?? [] as $name => $articles) {
            foreach ($articles as $clangs) {
                foreach ($clangs as $clang => $redirection) {
                    if (is_array($redirection) && isset($redirection['path'])) {
                        $target = isset($redirection['url']) ? 0 : (int) ($redirection['id'] ?? 0);
                        $this->pathIndex[$name][self::key((string) $redirection['path'])] = [$target, (int) ($redirection['clang'] ?? $clang)];
                    }
                }
            }
        }
        foreach (rex_yrewrite::$paths['paths'] ?? [] as $name => $articles) {
            foreach ($articles as $id => $clangs) {
                foreach ($clangs as $clang => $rel) {
                    $key = self::key((string) $rel);
                    // Bei gleichem Pfad in mehreren Sprachen gewinnt die Sprache der geprüften Seite.
                    if (!isset($this->pathIndex[$name][$key]) || (int) $clang === $this->clang) {
                        $this->pathIndex[$name][$key] = [(int) $id, (int) $clang];
                    }
                }
            }
        }

        return $this->pathIndex;
    }

    /** yrewrite-Weiterleitung oder Seite des url-Addons: gilt als erreichbar. */
    private function isForwardOrUrlAddon(string $path): bool
    {
        $key = self::key($path);
        if ($key === '') {
            return false;
        }
        try {
            $sql = rex_sql::factory();
            $sql->setQuery('SELECT 1 FROM ' . rex::getTable('yrewrite_forward') . " WHERE status = 1 AND LOWER(TRIM(BOTH '/' FROM url)) = ? LIMIT 1", [$key]);
            if ($sql->getRows() > 0) {
                return true;
            }
            if (rex_addon::get('url')->isAvailable()) {
                $like = '%/' . $sql->escapeLikeWildcards($key);
                $sql->setQuery('SELECT 1 FROM ' . rex::getTable('url_generator_url') . ' WHERE url LIKE ? OR url LIKE ? LIMIT 1', [$like, $like . '/']);
                if ($sql->getRows() > 0) {
                    return true;
                }
            }
        } catch (Throwable) {
            // Tabellen fehlen: dann ist es auch keine Weiterleitung.
        }

        return false;
    }

    private function article(int $id, int $clang, ?string $host): LinkTarget
    {
        $article = rex_article::get($id, $clang);
        if ($article === null) {
            return new LinkTarget(LinkKind::InternalMissing, $host);
        }
        $page = new PageRef(PageSource::TYPE_ARTICLE, $id, $clang, (string) $article->getName());

        $online = $article->isOnline() || in_array($id, $this->allowedOffline, true);

        return new LinkTarget($online ? LinkKind::InternalOnline : LinkKind::InternalOffline, $host, $page);
    }

    /** Vergleichsschlüssel für Pfade: ohne Schrägstriche am Rand, klein. */
    private static function key(string $path): string
    {
        return mb_strtolower(trim($path, '/'));
    }
}
