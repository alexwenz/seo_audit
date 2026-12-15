<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_article;
use rex_article_slice;
use rex_be_controller;
use rex_i18n;
use rex_url;
use SeoAudit\Core\Check\Readability\SubheadingDistributionCheck;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\PageRef;

/** Übersetzt Findings und Zustände in Redakteurstexte und Behebungsziele in Backend-Links. */
final class Messages
{
    /**
     * Text eines Findings als sicheres HTML. Die Parameter werden in der
     * Reihenfolge des params-Arrays als {0}, {1} … eingesetzt.
     */
    public static function render(Finding $finding, ?PageRef $ref = null): string
    {
        $key = self::keyFor($finding->messageKey, $ref);
        // Genau ein Treffer: Einzahlfassung, wenn es eine gibt (Endung _one, bei url-Seiten _one_url).
        if (isset($finding->params['count']) && (int) $finding->params['count'] === 1 && rex_i18n::hasMsg($finding->messageKey . '_one')) {
            $key = self::keyFor($finding->messageKey . '_one', $ref);
        }

        return self::format($key, array_values($finding->params));
    }

    /**
     * Fundstelle zur Anzeige als Klartext (unescaped): Der Marker „@start“ steht für den Seitenanfang,
     * alles andere bleibt, wie es ist.
     */
    public static function locator(?string $locator): string
    {
        $locator = trim((string) $locator);

        return $locator === SubheadingDistributionCheck::START_LOCATOR ? rex_i18n::rawMsg('seo_audit_locator_start') : $locator;
    }

    /**
     * Schlüssel für die Seite: Bei url-Seiten gibt es für Texte, die auf „SEO-Daten“ im Artikel
     * verweisen, eine eigene Fassung mit der Endung _url.
     */
    public static function keyFor(string $key, ?PageRef $ref): string
    {
        return $ref !== null && $ref->type === PageRef::TYPE_URL && rex_i18n::hasMsg($key . '_url') ? $key . '_url' : $key;
    }

    /** Text zu state_reason ("schlüssel" oder "schlüssel detail") als sicheres HTML. */
    public static function reason(?string $stateReason): string
    {
        $stateReason = trim((string) $stateReason);
        if ($stateReason === '') {
            return '';
        }
        $parts = explode(' ', $stateReason, 2);

        return self::format($parts[0], isset($parts[1]) ? [$parts[1]] : []);
    }

    /** Weiterleitungsziel aus state_reason ("seo_audit_redirect <Ziel>"); null, wenn keines drinsteht. */
    public static function redirectTarget(?string $stateReason): ?string
    {
        return RedirectReason::target($stateReason);
    }

    /**
     * Hinweis "Diese Seite leitet weiter auf …" als sicheres HTML. Ist das Ziel ein eigener
     * Artikel, steht sein Name als Link auf die Artikelbearbeitung, sonst die Adresse als Text.
     */
    public static function redirectInfo(?string $stateReason, PageRef $ref): string
    {
        $target = self::redirectTarget($stateReason);
        if ($target === null) {
            return '';
        }
        $shown = '<code>' . rex_escape($target) . '</code>';
        $page = self::resolveOwnArticle($target, $ref);
        if ($page !== null) {
            $url = self::fixUrl('article:' . $page->id, $page);
            if ($url !== null) {
                $name = trim($page->label) !== '' ? $page->label : $target;
                $shown = '<a href="' . rex_escape($url) . '">' . rex_escape($name) . '</a>';
            }
        }
        $template = rex_escape(rex_i18n::rawMsg('seo_audit_state_redirect_info'), 'html_simplified');

        return strtr($template, ['{0}' => $shown]);
    }

    /** Eigener Artikel hinter einer Weiterleitungsadresse; null bei fremder oder unbekannter Adresse. */
    private static function resolveOwnArticle(string $target, PageRef $ref): ?PageRef
    {
        try {
            // Bei url-Seiten ist die Domain die des Profil-Artikels.
            $articleId = $ref->type === PageRef::TYPE_URL ? UrlPageSource::profileArticleId($ref->profile) : $ref->id;
            $location = PageSource::locate($articleId, $ref->clang);
            $resolver = new DbLinkResolver(
                ContextFactory::ownHosts(),
                $location['domain']?->getName(),
                '/',
                $ref->clang,
                new MediaUrlParser(ContextFactory::ownHosts()),
                Settings::idList('offline_link_targets'),
            );
            $resolved = $resolver->resolve($target)->page;
        } catch (\Throwable) {
            return null;
        }

        return $resolved;
    }

    /**
     * Backend-Adresse zum Behebungsziel, unescaped (bei der Ausgabe escapen);
     * null, wenn es kein Ziel gibt.
     */
    public static function fixUrl(?string $target, PageRef $ref, ?int $slice = null): ?string
    {
        if ($target === null || $target === '') {
            return null;
        }
        if ($slice !== null && $target === FixTarget::CONTENT) {
            $url = self::sliceUrl($slice, $ref);
            if ($url !== null) {
                return $url;
            }
        }
        if (str_starts_with($target, 'media:')) {
            $file = substr($target, 6);

            return $file !== '' ? rex_url::backendPage('mediapool/media', ['file_name' => $file], false) : null;
        }
        if (preg_match('/^article:(\d+)$/', $target, $m) === 1) {
            return self::contentPage('content/edit', (int) $m[1], $ref->clang);
        }
        if ($ref->type === PageRef::TYPE_URL) {
            return self::urlFixUrl($target, $ref);
        }

        return match ($target) {
            FixTarget::SEO_META => self::contentPage('content/yrewrite_seo', $ref->id, $ref->clang),
            FixTarget::ARTICLE_META => self::contentPage('content/metainfo', $ref->id, $ref->clang),
            FixTarget::CONTENT => self::contentPage('content/edit', $ref->id, $ref->clang),
            default => null,
        };
    }

    /**
     * Backend-Adresse, die den Slice im Bearbeitungsmodus öffnet, unescaped; null, wenn es den Slice
     * nicht gibt oder er zu einem anderen Artikel gehört als dem der Seite (bei url-Seiten dem des Profils).
     */
    public static function sliceUrl(int $slice, PageRef $ref): ?string
    {
        if ($slice <= 0) {
            return null;
        }
        try {
            $articleId = $ref->type === PageRef::TYPE_URL ? UrlPageSource::profileArticleId($ref->profile) : $ref->id;
            $row = rex_article_slice::getArticleSliceById($slice, $ref->clang);
            if ($row === null || $articleId <= 0 || $row->getArticleId() !== $articleId) {
                return null;
            }
            $params = ['article_id' => $articleId, 'clang' => $ref->clang];
            $article = rex_article::get($articleId, $ref->clang);
            if ($article !== null) {
                $params['category_id'] = $article->getCategoryId();
            }
            $params += ['ctype' => $row->getCtype(), 'slice_id' => $slice, 'function' => 'edit', 'mode' => 'edit'];

            return rex_url::backendPage('content/edit', $params, false) . '#slice' . $slice;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Behebungsziel einer url-Seite: SEO-Felder und Metadaten stehen im YForm-Datensatz, Inhaltsprüfungen
     * betreffen den Artikel des Profils. Ohne Recht auf die Tabelle gibt es keinen Link.
     */
    private static function urlFixUrl(string $target, PageRef $ref): ?string
    {
        if ($target === FixTarget::CONTENT) {
            $articleId = UrlPageSource::profileArticleId($ref->profile);

            return $articleId > 0 ? self::contentPage('content/edit', $articleId, $ref->clang) : null;
        }
        if ($target !== FixTarget::SEO_META && $target !== FixTarget::ARTICLE_META) {
            return null;
        }
        $table = UrlPageSource::profileTableName($ref->profile);
        if ($table === '' || !UrlPageSource::tableGranted($table, true)) {
            return null;
        }

        return rex_url::backendPage('yform/manager/data_edit', ['table_name' => $table, 'data_id' => $ref->id, 'func' => 'edit'], false);
    }

    /**
     * Inhaltsseite eines Artikels. Seit REDAXO 5.21 bzw. yrewrite 2.12 liegen
     * Metadaten und SEO-Felder in der Sidebar von content/edit; eigene
     * Unterseiten gibt es nur noch in älteren Versionen.
     */
    private static function contentPage(string $page, int $articleId, int $clang): string
    {
        if ($page !== 'content/edit' && !(class_exists(rex_be_controller::class) && rex_be_controller::getPageObject($page) !== null)) {
            $page = 'content/edit';
        }
        $params = ['article_id' => $articleId, 'clang' => $clang];
        $article = rex_article::get($articleId, $clang);
        if ($article !== null) {
            $params['category_id'] = $article->getCategoryId();
        }
        if ($page === 'content/edit') {
            $params['mode'] = 'edit';
        }

        return rex_url::backendPage($page, $params, false);
    }

    /** @param list<scalar|null> $params */
    private static function format(string $key, array $params): string
    {
        // Platzhalter selbst einsetzen: rex_i18n::msg() ersetzt per preg_replace
        // ($1 im Wert würde ausgewertet) und lässt nach dem Escapen <b>, <i>,
        // <code> … auch aus den Werten wieder zu.
        $template = rex_escape(rex_i18n::rawMsg($key), 'html_simplified');
        $map = [];
        $locale = rex_i18n::getLocale();
        foreach ($params as $i => $value) {
            // Dezimalzahlen liefert der Kern mit Punkt; hier bekommen sie das Zahlenformat der Sprache.
            $map['{' . $i . '}'] = rex_escape(Display::number(is_bool($value) ? ($value ? '1' : '0') : (string) $value, $locale));
        }

        return strtr($template, $map);
    }
}
