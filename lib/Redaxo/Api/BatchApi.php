<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Api;

use rex;
use rex_api_function;
use rex_i18n;
use rex_logger;
use rex_request;
use rex_response;
use SeoAudit\Redaxo\AuditService;
use SeoAudit\Redaxo\PageRepository;

/**
 * seo_audit_batch: „Alle Seiten prüfen“ in Schritten.
 *
 * POST, CSRF-Token (vom Core geprüft), Recht seo_audit[]. Zwei Aktionen:
 * enqueue_all merkt alle Seiten vor ({queued, remaining}); process arbeitet
 * bis zu 10 vorgemerkte Seiten ab ({processed, remaining}). Das JS ruft process
 * so lange auf, bis nichts mehr offen ist.
 */
final class BatchApi extends rex_api_function
{
    public const STEP = 10;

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

        // Berechtigung und Token sind geprüft. Ab hier braucht der Lauf die Sitzung nicht mehr;
        // ohne Freigabe würde er andere Backend-Tabs minutenlang blockieren.
        session_write_close();

        $action = rex_post('action', 'string', '');
        try {
            if ($action === 'enqueue_all') {
                $repository = new PageRepository();
                $data = ['queued' => $repository->enqueueAll(), 'remaining' => $repository->countQueued()];
            } elseif ($action === 'process') {
                // Jeder Schritt kann bis zu zehn Abrufe mit Zeitlimit brauchen.
                @set_time_limit(0);
                $data = (new AuditService())->processQueue(self::STEP);
            } else {
                self::fail(rex_response::HTTP_BAD_REQUEST, 'seo_audit_api_invalid_action');
            }
        } catch (\Throwable $e) {
            rex_logger::logException($e);
            self::fail(rex_response::HTTP_INTERNAL_ERROR, 'seo_audit_api_failed');
        }

        rex_response::cleanOutputBuffers();
        rex_response::sendCacheControl('private, no-store');
        rex_response::sendJson($data);
        exit;
    }

    private static function fail(string $status, string $messageKey): never
    {
        rex_response::cleanOutputBuffers();
        rex_response::setStatus($status);
        rex_response::sendCacheControl('private, no-store');
        rex_response::sendJson(['error' => rex_i18n::rawMsg($messageKey)]);
        exit;
    }
}
