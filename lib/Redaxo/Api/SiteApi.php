<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Api;

use rex;
use rex_api_function;
use rex_i18n;
use rex_logger;
use rex_request;
use rex_response;
use SeoAudit\Redaxo\SiteChecks;

/**
 * seo_audit_site: prüft robots.txt und llms.txt der eigenen Instanz.
 *
 * POST, CSRF-Token (vom Core geprüft), Recht seo_audit[]. Antwort: {checked_at}.
 */
final class SiteApi extends rex_api_function
{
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

        session_write_close();

        try {
            $result = SiteChecks::run();
        } catch (\Throwable $e) {
            rex_logger::logException($e);
            self::fail(rex_response::HTTP_INTERNAL_ERROR, 'seo_audit_api_failed');
        }

        rex_response::cleanOutputBuffers();
        rex_response::sendCacheControl('private, no-store');
        rex_response::sendJson(['checked_at' => $result['checked_at']]);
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
