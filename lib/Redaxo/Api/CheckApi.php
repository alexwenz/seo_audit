<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Api;

use rex_response;
use SeoAudit\Core\PageRef;
use SeoAudit\Redaxo\Sidebar;

/**
 * seo_audit_check: prüft die Seite sofort und liefert das Panel.
 * POST mit type, id, profile, clang und CSRF-Token (getUrlParams()).
 */
final class CheckApi extends PanelApi
{
    protected function handle(PageRef $ref): void
    {
        // stale_only: Nur prüfen, wenn der Stand veraltet ist (Abgleich nach dem Speichern per PJAX).
        if (rex_post('stale_only', 'bool', false) && !Sidebar::isStale($ref, self::repository()->find($ref))) {
            rex_response::cleanOutputBuffers();
            rex_response::sendCacheControl('private, no-store');
            http_response_code(204);
            exit;
        }

        self::sendPanel($ref);
    }
}
