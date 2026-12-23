<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_addon;
use rex_yrewrite;
use rex_yrewrite_domain;
use SeoAudit\Core\PageRef;

/** Zu welcher yrewrite-Domain eine Seite gehört. */
final class PageDomain
{
    /** @return list<rex_yrewrite_domain> alle Domains außer „default“ */
    public static function all(): array
    {
        if (!rex_addon::get('yrewrite')->isAvailable()) {
            return [];
        }

        return array_values(array_filter(
            rex_yrewrite::getDomains(),
            static fn (rex_yrewrite_domain $d): bool => $d->getName() !== 'default',
        ));
    }

    /** Gibt es Artikel außerhalb dieser Domains? yrewrite führt sie unter „default“. */
    public static function hasPagesOutside(): bool
    {
        return rex_addon::get('yrewrite')->isAvailable() && array_filter(rex_yrewrite::$paths['paths']['default'] ?? []) !== [];
    }

    /** Domain, zu der der Artikel gehört, auch „default“; null ohne yrewrite. */
    public static function ofArticle(int $id, int $clang): ?rex_yrewrite_domain
    {
        $domain = rex_addon::get('yrewrite')->isAvailable() ? rex_yrewrite::getDomainByArticleId($id, $clang) : null;

        return $domain instanceof rex_yrewrite_domain ? $domain : null;
    }

    /** Domain mit diesem Host[:Port]. */
    public static function byAuthority(string $authority): ?rex_yrewrite_domain
    {
        foreach (self::all() as $domain) {
            if (strtolower($domain->getName()) === strtolower($authority)) {
                return $domain;
            }
        }

        return null;
    }

    /**
     * Name der Website, zu der die Seite gehört; leer bei höchstens einer Domain oder außerhalb aller Domains.
     *
     * @param ?string $urlHost schon bekannter Host einer Datensatz-Seite (UrlPageSource::hosts()), spart die Abfrage
     */
    public static function site(PageRef $ref, ?string $urlHost = null): string
    {
        if (count(self::all()) <= 1) {
            return '';
        }
        if ($ref->type === PageRef::TYPE_URL) {
            return $urlHost ?? UrlPageSource::locate($ref)['host'] ?? '';
        }
        $name = strtolower((string) self::ofArticle($ref->id, $ref->clang)?->getName());

        return $name === 'default' ? '' : $name;
    }
}
