<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Warum Seiten nicht geprüft werden konnten, nach Grund gezählt; rein, ohne REDAXO.
 * Grundlage ist state_reason ("seo_audit_unreachable_<Grund>" oder "seo_audit_unreachable_<Grund> <Angabe>").
 */
final class UnreachableReasons
{
    private const PREFIX = 'seo_audit_unreachable_';
    private const REASONS = ['connect', 'domain', 'error', 'host', 'http', 'missing', 'no_host', 'no_secret', 'no_url', 'too_large', 'unsupported', 'url_missing'];

    /** @return array{reason: string, detail: string} reason: "unknown", wenn kein bekannter Grund dasteht */
    public static function parse(?string $stateReason): array
    {
        $parts = explode(' ', trim((string) $stateReason), 2);
        $reason = str_starts_with($parts[0], self::PREFIX) ? substr($parts[0], strlen(self::PREFIX)) : '';

        return in_array($reason, self::REASONS, true)
            ? ['reason' => $reason, 'detail' => trim($parts[1] ?? '')]
            : ['reason' => 'unknown', 'detail' => ''];
    }

    /**
     * Nicht prüfbare Seiten je Grund, der häufigste zuerst. Weiterleitungen zählen nicht: Sie sind kein Fehler.
     *
     * @param list<array<string, mixed>> $rows Zeilen aus Overview::rows()
     * @return list<array{reason: string, detail: string, count: int}>
     */
    public static function group(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            if ($row['state'] !== 'unreachable') {
                continue;
            }
            $parsed = self::parse($row['reason']);
            $key = $parsed['reason'] . ' ' . $parsed['detail'];
            $groups[$key] ??= [...$parsed, 'count' => 0];
            ++$groups[$key]['count'];
        }
        uasort($groups, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return array_values($groups);
    }
}
