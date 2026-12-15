<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/** Weiterleitungsziel aus state_reason ("seo_audit_redirect <Ziel>"); rein, ohne REDAXO. */
final class RedirectReason
{
    public const KEY = 'seo_audit_redirect';

    public static function target(?string $stateReason): ?string
    {
        $parts = explode(' ', trim((string) $stateReason), 2);
        $target = trim($parts[1] ?? '');

        return $parts[0] === self::KEY && $target !== '' ? $target : null;
    }
}
