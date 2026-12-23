<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

use SeoAudit\Redaxo\OriginPolicy;

/** Entscheidungen der Einrichtung: rein, ohne REDAXO, siehe tests/Redaxo/SetupRulesTest.php. */
final class Rules
{
    /** Ab so vielen Sekunden nach dem geplanten Zeitpunkt gilt der nächtliche Lauf als überfällig. */
    public const OVERDUE = 172800;

    /** So weit zurück zählt ein Konsolenlauf im Cronjob-Log als Nachweis für einen Server-Cron. */
    public const SERVER_CRON_DAYS = 30;

    /**
     * @param array{status: int, nexttime: ?string}|null $job         Eintrag in rex_cronjob, nexttime in Ortszeit
     * @param ?bool                                      $lastSuccess letzter Lauf laut Log, null = unbekannt
     *
     * @return 'missing'|'inactive'|'failed'|'overdue'|'ok'
     */
    public static function cronState(?array $job, ?bool $lastSuccess, int $now): string
    {
        if ($job === null) {
            return 'missing';
        }
        if ($job['status'] !== 1) {
            return 'inactive';
        }
        if ($lastSuccess === false) {
            return 'failed';
        }
        $next = $job['nexttime'] !== null ? strtotime($job['nexttime']) : false;

        return $next === false || $now - $next > self::OVERDUE ? 'overdue' : 'ok';
    }

    /**
     * Lief in letzter Zeit irgendein Cronjob über die Konsole? Dann gibt es einen Server-Cron.
     *
     * @param iterable<array{time: int, id: string, success: bool, environment: string}> $entries neueste zuerst
     */
    public static function serverCronSeen(iterable $entries, int $now): bool
    {
        foreach ($entries as $entry) {
            if ($entry['environment'] === 'console' && $now - $entry['time'] <= self::SERVER_CRON_DAYS * 86400) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ergebnis des letzten Laufs dieses Jobs; null ohne Eintrag.
     *
     * @param iterable<array{time: int, id: string, success: bool, environment: string}> $entries neueste zuerst
     */
    public static function lastSuccess(iterable $entries, int $jobId): ?bool
    {
        foreach ($entries as $entry) {
            if ($entry['id'] === (string) $jobId) {
                return $entry['success'];
            }
        }

        return null;
    }

    /**
     * Bleibt die Weiterleitung der Startseite auf der eigenen Website (Sprachweiche)? Ändert sie nur Host
     * oder Schema und lässt Pfad und Parameter gleich, leitet auch jede andere Seite weiter: dann nein.
     *
     * @param list<string> $origins eigene Adressen
     */
    public static function redirectIsLocal(string $requested, string $target, array $origins): bool
    {
        $target = trim($target);
        if ($target === '') {
            return false;
        }
        if (str_starts_with($target, '//')) {
            $target = parse_url($requested, PHP_URL_SCHEME) . ':' . $target;
        }
        $targetParts = parse_url($target);
        if ($targetParts === false) {
            return false;
        }
        if (isset($targetParts['scheme']) || isset($targetParts['host'])) {
            $origin = OriginPolicy::normalize($target);
            if ($origin === null || !OriginPolicy::isAllowed($origin, $origins)) {
                return false;
            }
        }
        $path = static fn (string $url): string => ltrim((string) parse_url($url, PHP_URL_PATH), '/') . '?' . parse_url($url, PHP_URL_QUERY);

        return $path($target) !== $path($requested);
    }

    /**
     * Fügt das Recht in die Rollendaten (rex_user_role.perms) ein.
     *
     * @return ?string neues JSON; null, wenn nichts zu tun ist: Recht vorhanden, keine Strukturrechte, Daten unlesbar
     */
    public static function grantPerm(?string $permsJson, string $perm): ?string
    {
        $perms = json_decode((string) $permsJson, true);
        if (!is_array($perms) || !is_string($perms['structure'] ?? null) || trim($perms['structure'], '|') === '') {
            return null;
        }
        $general = is_string($perms['general'] ?? null) ? $perms['general'] : '';
        $list = array_values(array_filter(explode('|', $general), static fn (string $p): bool => $p !== ''));
        if (in_array($perm, $list, true)) {
            return null;
        }
        $list[] = $perm;
        $perms['general'] = '|' . implode('|', $list) . '|';

        return (string) json_encode($perms);
    }

    /**
     * Oberste geschützte Kategorien und die Zahl geschützter Artikel außerhalb davon.
     *
     * @param array<array{id: int, path: string, isCategory: bool}> $articles nur geschützte, path wie in rex_article
     *
     * @return array{categories: list<int>, singles: int}
     */
    public static function protectedAreas(array $articles): array
    {
        $ids = [];
        foreach ($articles as $article) {
            if ($article['isCategory']) {
                $ids[$article['id']] = true;
            }
        }
        $categories = [];
        $singles = 0;
        foreach ($articles as $article) {
            foreach (explode('|', $article['path']) as $parent) {
                if (isset($ids[(int) $parent])) {
                    continue 2;
                }
            }
            if ($article['isCategory']) {
                $categories[] = $article['id'];
            } else {
                ++$singles;
            }
        }

        return ['categories' => $categories, 'singles' => $singles];
    }

    /**
     * Pfad zur REDAXO-Konsole für den Cron des Servers. REDAXO löst Symlinks auf, bei Deployments mit
     * Release-Ordnern stünde dort sonst ein Release, das später gelöscht wird.
     *
     * @param callable(string): bool $exists
     */
    public static function stablePath(string $path, callable $exists): string
    {
        $current = (string) preg_replace('~([/\\\\])releases\1[^/\\\\]+\1~', '$1current$1', $path, 1);

        return $current !== $path && $exists($current) ? $current : $path;
    }

    /**
     * Rückgabe von seo_audit:setup: 1, solange ein Problem besteht oder der nächtliche Lauf fehlt.
     *
     * @param list<Row> $rows
     */
    public static function exitCode(array $rows, bool $noCron): int
    {
        foreach ($rows as $row) {
            if ($row->state === State::Problem || ($row->key === 'cron' && $row->state === State::Open && !$noCron)) {
                return 1;
            }
        }

        return 0;
    }
}
