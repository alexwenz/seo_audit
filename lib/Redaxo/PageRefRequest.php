<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_article;
use rex_clang;
use rex_url;
use SeoAudit\Core\PageRef;

/**
 * Die Seite, auf die sich eine Anfrage bezieht: type, id, profile, clang (POST, sonst GET).
 * Eine Seite wird nur über (Typ, Profil, ID, Sprache) bestimmt und muss der Seitenquelle bekannt
 * sein; Adressen oder Hosts aus der Anfrage spielen nie eine Rolle.
 */
final class PageRefRequest
{
    public static function fromRequest(): ?PageRef
    {
        $type = (string) rex_post('type', 'string', rex_get('type', 'string', ''));
        $id = (int) rex_post('id', 'int', rex_get('id', 'int', 0));
        $profile = (int) rex_post('profile', 'int', rex_get('profile', 'int', 0));
        $clang = (int) rex_post('clang', 'int', rex_get('clang', 'int', 0));

        return self::resolve($type, $id, $profile, $clang);
    }

    /** Die Seite zu den Angaben; null, wenn es sie in der Seitenquelle nicht gibt. */
    public static function resolve(string $type, int $id, int $profile, int $clang): ?PageRef
    {
        if ($id <= 0 || $clang <= 0 || !rex_clang::exists($clang)) {
            return null;
        }
        if ($type === PageRef::TYPE_ARTICLE) {
            $article = $profile === 0 ? rex_article::get($id, $clang) : null;

            return $article !== null ? new PageRef(PageRef::TYPE_ARTICLE, $id, $clang, (string) $article->getName()) : null;
        }
        if ($type !== PageRef::TYPE_URL || $profile <= 0 || !UrlPageSource::available()) {
            return null;
        }

        $ref = new PageRef(PageRef::TYPE_URL, $id, $clang, '', $profile);
        $stored = (new PageRepository())->find($ref);
        $location = UrlPageSource::locate($ref);
        // Bekannt ist die Seite, wenn das url-Addon sie kennt oder ihre Zeile mit Keyword noch steht
        // (dann zeigt das Panel „nicht erreichbar“).
        if ($location === null && ($stored === null || !UrlPageSource::profileExists($profile))) {
            return null;
        }
        $label = trim((string) ($stored['title'] ?? ''));
        if ($label === '') {
            $label = $location['path'] ?? '#' . $id;
        }

        return new PageRef(PageRef::TYPE_URL, $id, $clang, $label, $profile);
    }

    /** Darf der Nutzer die Seite sehen? Artikel: Kategorie- und Sprachrecht, url-Seiten: Recht auf die YForm-Tabelle. */
    public static function mayView(PageRef $ref): bool
    {
        $user = rex::getUser();
        if ($user === null || !$user->getComplexPerm('clang')->hasPerm($ref->clang)) {
            return false;
        }
        if ($ref->type === PageRef::TYPE_ARTICLE) {
            $article = rex_article::get($ref->id, $ref->clang);

            return $article !== null && $user->getComplexPerm('structure')->hasCategoryPerm($article->getCategoryId());
        }

        return $ref->type === PageRef::TYPE_URL && UrlPageSource::tableGranted(UrlPageSource::profileTableName($ref->profile), false);
    }

    /** Darf der Nutzer die Seite bearbeiten (Keyword speichern)? Bei Artikeln wie mayView, bei url-Seiten mit Bearbeitungsrecht auf die Tabelle. */
    public static function mayEdit(PageRef $ref): bool
    {
        if (!self::mayView($ref)) {
            return false;
        }

        return $ref->type !== PageRef::TYPE_URL || UrlPageSource::tableGranted(UrlPageSource::profileTableName($ref->profile), true);
    }

    /** Adresse der Detailseite im Backend (unescaped). */
    public static function detailUrl(PageRef $ref): string
    {
        return rex_url::backendPage('seo_audit/page', [
            'type' => $ref->type,
            'id' => $ref->id,
            'profile' => $ref->profile,
            'clang' => $ref->clang,
        ], false);
    }

    /** Backend-Adresse zum Bearbeiten (unescaped); null, wenn es keine gibt oder der Nutzer nicht bearbeiten darf. */
    public static function editUrl(PageRef $ref): ?string
    {
        if ($ref->type === PageRef::TYPE_ARTICLE) {
            $article = rex_article::get($ref->id, $ref->clang);

            return $article === null ? null : rex_url::backendPage('content/edit', [
                'article_id' => $ref->id,
                'clang' => $ref->clang,
                'category_id' => $article->getCategoryId(),
                'mode' => 'edit',
            ], false);
        }
        $table = UrlPageSource::profileTableName($ref->profile);
        if ($table === '' || !UrlPageSource::tableGranted($table, true)) {
            return null;
        }

        return rex_url::backendPage('yform/manager/data_edit', ['table_name' => $table, 'data_id' => $ref->id, 'func' => 'edit'], false);
    }
}
