<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_addon;
use rex_article;
use rex_clang;
use rex_exception;
use rex_extension;
use rex_extension_point;
use rex_yrewrite;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\PageRef;

/** Baut den CheckContext einer Seite aus Struktur, yrewrite, Medienpool und Einstellungen. */
final class ContextFactory
{
    public const EP_PAGE_ACCESS = 'SEO_AUDIT_PAGE_ACCESS';

    /** @param list<string> $synonyms */
    public function forPage(PageRef $ref, ?string $keyword, array $synonyms): CheckContext
    {
        if ($ref->type === PageRef::TYPE_URL) {
            return $this->forUrl($ref, $keyword, $synonyms);
        }
        if ($ref->type !== PageSource::TYPE_ARTICLE) {
            throw new rex_exception('seo_audit: page type "' . $ref->type . '" is not supported yet.');
        }
        $article = rex_article::get($ref->id, $ref->clang);
        $clang = rex_clang::get($ref->clang);
        if ($article === null || $clang === null) {
            throw new rex_exception('seo_audit: article ' . $ref->id . ' in clang ' . $ref->clang . ' not found.');
        }

        $location = PageSource::locate($ref->id, $ref->clang);
        $pagePath = (string) (parse_url((string) ($location['publicUrl'] ?? $location['path'] ?? '/'), PHP_URL_PATH) ?: '/');

        return $this->build(
            $ref,
            $article,
            $clang,
            $keyword,
            $synonyms,
            currentHost: self::currentHost($location['domain']?->getName() === 'default' ? null : $location['domain']?->getHost()),
            urlInSitemap: null,
            slug: PageSource::slug($location['path']),
            linkDomain: $location['domain']?->getName(),
            pagePath: $pagePath,
            isStartPage: self::isStartPage($ref, rex_addon::get('yrewrite')->isAvailable()),
        );
    }

    /**
     * Datensatz-Seite des url-Addons. Status (online, Robots, Vorlage, Kategorien) kommt vom
     * Profil-Artikel, Adresse und Sitemap-Flag aus der url-Zeile.
     *
     * @param list<string> $synonyms
     */
    private function forUrl(PageRef $ref, ?string $keyword, array $synonyms): CheckContext
    {
        $location = UrlPageSource::locate($ref);
        $clang = rex_clang::get($ref->clang);
        $article = $location !== null ? rex_article::get($location['profileArticleId'], $ref->clang) : null;
        if ($location === null || $clang === null || $article === null) {
            throw new rex_exception('seo_audit: url page ' . $ref->key() . ' not found.');
        }
        $domain = rex_addon::get('yrewrite')->isAvailable() ? rex_yrewrite::getDomainByArticleId($article->getId(), $ref->clang) : null;

        return $this->build(
            $ref,
            $article,
            $clang,
            $keyword,
            $synonyms,
            currentHost: Settings::host($location['host']) ?? self::currentHost(null),
            urlInSitemap: $location['inSitemap'],
            slug: PageSource::slug($location['path']),
            linkDomain: $domain?->getName(),
            pagePath: $location['path'],
            isStartPage: false,
        );
    }

    /**
     * Gemeinsamer Bau des Kontexts. $statusArticle liefert Status, Robots, Vorlage und Kategorien:
     * der Artikel selbst, bei url-Seiten der Profil-Artikel. $urlInSitemap ist das Sitemap-Flag der
     * url-Zeile (null: aus dem Artikel abgeleitet).
     *
     * @param list<string> $synonyms
     */
    private function build(
        PageRef $ref,
        rex_article $statusArticle,
        rex_clang $clang,
        ?string $keyword,
        array $synonyms,
        string $currentHost,
        ?bool $urlInSitemap,
        string $slug,
        ?string $linkDomain,
        string $pagePath,
        bool $isStartPage,
    ): CheckContext {
        $online = $statusArticle->isOnline();
        $categories = self::categoryIds($statusArticle);
        $ownHosts = self::ownHosts();

        $hasYrewrite = rex_addon::get('yrewrite')->isAvailable();
        $index = (int) ($statusArticle->getValue('yrewrite_index') ?? 0);
        $canonical = trim((string) ($statusArticle->getValue('yrewrite_canonical_url') ?? ''));

        $code = (string) $clang->getCode();
        $parser = new MediaUrlParser($ownHosts);
        $mainSelector = Settings::string('main_selector');

        return new CheckContext(
            keyword: $keyword !== null && trim($keyword) !== '' ? trim($keyword) : null,
            synonyms: array_values(array_filter(array_map(static fn ($s): string => trim((string) $s), $synonyms), static fn (string $s): bool => $s !== '')),
            language: strtolower(substr($code, 0, 2)),
            offline: !$online,
            restricted: self::isRestricted($ref, $categories),
            autoIndex: $hasYrewrite && $index === 0,
            intentionalNoindex: $hasYrewrite && in_array($index, [-1, 2], true),
            intentionalCanonical: $hasYrewrite && $canonical !== '',
            inSitemap: $hasYrewrite ? ($urlInSitemap ?? ($index === 1 || ($index === 0 && $online))) : null,
            lengthExempt: in_array((int) $statusArticle->getTemplateId(), Settings::idList('length_exempt_templates'), true)
                || array_intersect($categories, Settings::idList('length_exempt_categories')) !== [],
            expectedHreflangs: self::expectedHreflangs(),
            clangCode: $code,
            currentHost: $currentHost,
            ownHosts: $ownHosts,
            mainSelector: $mainSelector !== '' ? $mainSelector : null,
            slug: $slug,
            thresholds: Settings::thresholds(),
            site: new DbSiteIndex($ref),
            media: new RexMediaResolver($parser, RexMediaResolver::sourceFromSettings(), $ref->clang),
            links: new DbLinkResolver($ownHosts, $linkDomain, $pagePath, $ref->clang, $parser, Settings::idList('offline_link_targets')),
            isStartPage: $isStartPage,
            pdfs: new RexPdfResolver($parser),
            projectKeywords: (new KeywordRepository())->projectKeywords($ref->clang),
        );
    }

    /** Startartikel der yrewrite-Domain des Artikels, ohne yrewrite der Startartikel der Website. */
    private static function isStartPage(PageRef $ref, bool $hasYrewrite): bool
    {
        $startId = 0;
        if ($hasYrewrite) {
            $startId = (int) (rex_yrewrite::getDomainByArticleId($ref->id, $ref->clang)?->getStartId() ?? 0);
        }
        if ($startId <= 0) {
            $startId = (int) rex_article::getSiteStartArticleId();
        }

        return $ref->id === $startId;
    }

    /**
     * Hosts aller yrewrite-Domains, der Server-Adresse und der Einstellung
     * own_hosts; ohne Port, klein.
     *
     * @return list<string>
     */
    public static function ownHosts(): array
    {
        $hosts = [];
        if (rex_addon::get('yrewrite')->isAvailable()) {
            foreach (rex_yrewrite::getDomains() as $name => $domain) {
                if ($name !== 'default' && ($host = Settings::host((string) $domain->getHost())) !== null) {
                    $hosts[] = $host;
                }
            }
        }
        if (($server = Settings::host((string) rex::getServer())) !== null) {
            $hosts[] = $server;
        }
        foreach (Settings::ownHosts() as $host) {
            $hosts[] = $host;
        }

        return array_values(array_unique($hosts));
    }

    /**
     * Pfad-Kategorien plus die eigene Kategorie des Artikels.
     *
     * @return list<int>
     */
    private static function categoryIds(rex_article $article): array
    {
        $ids = array_map('intval', $article->getPathAsArray());
        $ids[] = (int) $article->getCategoryId();

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /** Ist eine andere Seite online? Bei url-Seiten zählt der Profil-Artikel; false, wenn der Artikel fehlt. */
    public static function isOnlinePage(PageRef $ref): bool
    {
        $articleId = $ref->type === PageRef::TYPE_URL ? UrlPageSource::profileArticleId($ref->profile) : $ref->id;

        return $articleId > 0 && rex_article::get($articleId, $ref->clang)?->isOnline() === true;
    }

    /**
     * Geschützte Seite einer anderen Seite (für Dublettenvergleiche); false, wenn der Artikel
     * (bei url-Seiten: der Profil-Artikel) fehlt.
     */
    public static function isRestrictedPage(PageRef $ref): bool
    {
        $articleId = $ref->type === PageRef::TYPE_URL ? UrlPageSource::profileArticleId($ref->profile) : $ref->id;
        $article = $articleId > 0 ? rex_article::get($articleId, $ref->clang) : null;

        return $article !== null && self::isRestricted($ref, self::categoryIds($article));
    }

    /** @param list<int> $categories */
    private static function isRestricted(PageRef $ref, array $categories): bool
    {
        if (array_intersect($categories, Settings::idList('restricted_categories')) !== []) {
            return true;
        }
        $params = [
            'article_id' => $ref->id,
            'clang' => $ref->clang,
            'type' => $ref->type,
        ];
        if ($ref->type === PageRef::TYPE_URL) {
            // Bei url-Seiten ist die Datensatz-ID keine Artikel-ID: article_id ist der Profil-Artikel.
            $params['article_id'] = UrlPageSource::profileArticleId($ref->profile);
            $params['profile_id'] = $ref->profile;
            $params['data_id'] = $ref->id;
        }
        $access = rex_extension::registerPoint(new rex_extension_point(self::EP_PAGE_ACCESS, 'public', $params));

        return $access === 'restricted';
    }

    /** @return list<string> Codes der Online-Sprachen, leer bei nur einer */
    private static function expectedHreflangs(): array
    {
        $codes = array_values(array_map(static fn (rex_clang $c): string => (string) $c->getCode(), rex_clang::getAll(true)));

        return count($codes) > 1 ? $codes : [];
    }

    /** Host der Domain des Artikels, sonst der Host der Server-Adresse. */
    private static function currentHost(?string $domainHost): string
    {
        $host = $domainHost !== null ? Settings::host($domainHost) : null;

        return $host ?? (Settings::host((string) rex::getServer()) ?? '');
    }
}
