<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Api;

use rex;
use rex_api_function;
use rex_i18n;
use rex_logger;
use rex_request;
use rex_response;
use SeoAudit\Core\PageRef;
use SeoAudit\Redaxo\AuditFailed;
use SeoAudit\Redaxo\AuditService;
use SeoAudit\Redaxo\PageRefRequest;
use SeoAudit\Redaxo\PageRepository;
use SeoAudit\Redaxo\Sidebar;

/**
 * Gemeinsame Grundlage der Panel-Schnittstellen: nur POST, CSRF-Token (vom
 * Core geprüft), Recht seo_audit[] und Antwort als JSON {"html": …}.
 * Fehler antworten mit Statuscode und einem Redakteurstext, nie mit Stacktrace.
 */
abstract class PanelApi extends rex_api_function
{
    /** Nach den Prüfungen: Seite und Rechte sind in Ordnung. */
    abstract protected function handle(PageRef $ref): void;

    /** Schreibende Funktion: Token ist Pflicht. */
    protected function requiresCsrfProtection(): bool
    {
        return true;
    }

    public function execute()
    {
        $user = rex::getUser();
        if (!rex::isBackend() || $user === null || !$user->hasPerm('seo_audit[]')) {
            self::fail(rex_response::HTTP_FORBIDDEN, 'seo_audit_api_forbidden');
        }
        if (rex_request::requestMethod() !== 'post') {
            self::fail('405 Method Not Allowed', 'seo_audit_api_post_only');
        }

        $ref = PageRefRequest::fromRequest();
        if ($ref === null) {
            self::fail(rex_response::HTTP_NOT_FOUND, 'seo_audit_api_invalid');
        }
        if (!static::mayAccess($ref)) {
            self::fail(rex_response::HTTP_FORBIDDEN, 'seo_audit_api_forbidden');
        }

        // Recht, Token und Artikel sind geprüft. Die Prüfung ruft die Seite per HTTP ab und
        // braucht die Sitzung nicht mehr; ohne Freigabe blockiert sie andere Backend-Tabs.
        session_write_close();

        $this->handle($ref);
        exit;
    }

    /** Darf der Nutzer die Seite sehen? Unterklassen verschärfen. */
    protected static function mayAccess(PageRef $ref): bool
    {
        return PageRefRequest::mayView($ref);
    }

    /** Prüft neu, schickt das Panel als JSON und beendet die Anfrage. */
    protected static function sendPanel(PageRef $ref): never
    {
        try {
            $row = (new AuditService())->check($ref);
        } catch (AuditFailed) {
            // Einzelheiten stehen im Systemlog.
            self::fail(rex_response::HTTP_INTERNAL_ERROR, 'seo_audit_api_failed');
        } catch (\Throwable $e) {
            rex_logger::logException($e);
            self::fail(rex_response::HTTP_INTERNAL_ERROR, 'seo_audit_api_failed');
        }
        if ($row === []) {
            self::fail(rex_response::HTTP_NOT_FOUND, 'seo_audit_api_invalid');
        }

        try {
            $html = Sidebar::panel($ref, $row);
        } catch (\Throwable $e) {
            rex_logger::logException($e);
            self::fail(rex_response::HTTP_INTERNAL_ERROR, 'seo_audit_api_render_failed');
        }

        self::send(['html' => $html]);
    }

    /** Die Prüfung hat den Datensatz entfernt (Seite gelöscht oder nicht mehr vorhanden). Unterklassen können sanfter antworten. */
    protected static function removed(): never
    {
        self::fail(rex_response::HTTP_NOT_FOUND, 'seo_audit_api_invalid');
    }

    protected static function repository(): PageRepository
    {
        return new PageRepository();
    }

    /** @param array<string, mixed> $data */
    protected static function send(array $data): never
    {
        rex_response::cleanOutputBuffers();
        rex_response::sendCacheControl('private, no-store');
        rex_response::sendJson($data);
        exit;
    }

    protected static function fail(string $status, string $messageKey): never
    {
        rex_response::cleanOutputBuffers();
        rex_response::setStatus($status);
        rex_response::sendCacheControl('private, no-store');
        rex_response::sendJson(['error' => rex_i18n::rawMsg($messageKey)]);
        exit;
    }
}
