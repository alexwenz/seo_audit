<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Api;

use rex_i18n;
use SeoAudit\Core\PageRef;
use SeoAudit\Redaxo\PageRefRequest;

/**
 * seo_audit_keyword: speichert Fokus-Keyword und Synonyme, prüft neu und
 * liefert das Panel. POST mit type, id, profile, clang, keyword, synonyms (durch
 * Komma getrennt) und CSRF-Token (getUrlParams()). Erlaubt ist es, wenn der
 * Nutzer die Seite sehen darf, bei url-Seiten nur mit Bearbeitungsrecht auf die Tabelle.
 */
final class KeywordApi extends PanelApi
{
    private const MAX_SYNONYMS = 20;

    protected static function mayAccess(PageRef $ref): bool
    {
        return PageRefRequest::mayEdit($ref);
    }

    protected function handle(PageRef $ref): void
    {
        $keyword = trim((string) preg_replace('/\s+/u', ' ', rex_post('keyword', 'string', '')));
        $synonyms = array_slice(
            array_map('trim', explode(',', rex_post('synonyms', 'string', ''))),
            0,
            self::MAX_SYNONYMS,
        );
        try {
            self::repository()->setKeyword($ref, $keyword, $synonyms);
        } catch (\Throwable $e) {
            \rex_logger::logException($e);
            self::fail(\rex_response::HTTP_INTERNAL_ERROR, 'seo_audit_api_keyword_failed');
        }
        self::sendPanel($ref);
    }

    /** Wer das Keyword einer nicht mehr erreichbaren url-Seite leert, hat ordnungsgemäß gespeichert; die Zeile verschwindet danach. */
    protected static function removed(): never
    {
        // Mit data-seo-audit-panel setzt seo_audit.js den Fokus auf die Meldung, der Speichern-Knopf ist dann weg.
        self::send(['html' => '<p tabindex="-1" data-seo-audit-panel>' . rex_escape(rex_i18n::rawMsg('seo_audit_api_removed')) . '</p>']);
    }
}
