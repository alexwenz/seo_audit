<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_addon;
use SeoAudit\Core\Thresholds;

/**
 * Liest die Addon-Einstellungen robust: Die Einstellungsseite (Task 12) darf
 * Listen als Array oder als Text mit einer Angabe je Zeile speichern.
 * Fehlt ein Wert, gilt der Default.
 *
 * Schlüssel: restricted_categories, length_exempt_templates,
 * length_exempt_categories, offline_link_targets, main_selector, base_urls ("domain = url" je
 * Zeile oder Array domain => url), own_hosts (ein Host je Zeile), alt_source,
 * alt_field, alt_decorative_field, basic_auth_user, basic_auth_password,
 * ssl_verify (Default an), structure_column (Default an), request_pause (ms, Default 200),
 * token_secret, title_min_px, title_max_px, desc_min_px, desc_max_px,
 * min_words, density_min, density_max, long_sentence_words, long_sentence_share,
 * paragraph_max_words, subheading_max_words, passive_share, section_min_words.
 */
final class Settings
{
    public const PAUSE_DEFAULT = 200;
    public const PAUSE_MAX = 10000;

    public static function get(string $key, mixed $default = null): mixed
    {
        return rex_addon::get('seo_audit')->getConfig($key, $default);
    }

    public static function string(string $key, string $default = ''): string
    {
        $v = self::get($key);

        return is_scalar($v) ? trim((string) $v) : $default;
    }

    /** Spalte „SEO“ in der Strukturverwaltung zeigen? Ohne gespeicherten Wert an. */
    public static function structureColumn(): bool
    {
        return in_array(self::get('structure_column', true), [true, 1, '1', 'true'], true);
    }

    /** Pause nach jeder Seite eines Laufs in Millisekunden; 0 = keine. */
    public static function requestPause(): int
    {
        $v = self::get('request_pause');

        return is_numeric($v) ? max(0, min(self::PAUSE_MAX, (int) $v)) : self::PAUSE_DEFAULT;
    }

    /** @return list<string> eine Angabe je Zeile bzw. Array-Eintrag, getrimmt, ohne leere */
    public static function lines(string $key): array
    {
        $v = self::get($key);
        if (is_string($v)) {
            $v = preg_split('/\R/', $v) ?: [];
        }
        if (!is_array($v)) {
            return [];
        }
        $out = [];
        foreach ($v as $line) {
            if (is_scalar($line) && trim((string) $line) !== '') {
                $out[] = trim((string) $line);
            }
        }

        return $out;
    }

    /** @return list<int> IDs aus Array, "|1|5|", "1,5" oder einer ID je Zeile */
    public static function idList(string $key): array
    {
        $v = self::get($key);
        if (is_array($v)) {
            $v = implode(',', array_filter($v, 'is_scalar'));
        }
        if (!is_scalar($v)) {
            return [];
        }
        $ids = [];
        foreach (preg_split('/\D+/', (string) $v, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $id) {
            if ((int) $id > 0) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Basis-URL je yrewrite-Domain.
     *
     * @return array<string, string> Domainname (Host[:Port], klein) => Origin (scheme://host[:port])
     */
    public static function baseUrls(): array
    {
        $v = self::get('base_urls');
        $pairs = [];
        if (is_array($v)) {
            foreach ($v as $domain => $url) {
                if (is_string($domain) && is_scalar($url)) {
                    $pairs[] = [$domain, (string) $url];
                }
            }
        } else {
            foreach (self::lines('base_urls') as $line) {
                $parts = explode('=', $line, 2);
                if (count($parts) === 2) {
                    $pairs[] = [$parts[0], $parts[1]];
                }
            }
        }
        $out = [];
        foreach ($pairs as [$domain, $url]) {
            $name = self::authority(trim($domain));
            $origin = self::origin(trim($url));
            if ($name !== null && $origin !== null) {
                $out[$name] = $origin;
            }
        }

        return $out;
    }

    /** @return list<string> zusätzliche eigene Hosts aus own_hosts, ohne Port, klein */
    public static function ownHosts(): array
    {
        $out = [];
        foreach (self::lines('own_hosts') as $line) {
            $host = self::host($line);
            if ($host !== null) {
                $out[] = $host;
            }
        }

        return $out;
    }

    public static function thresholds(): Thresholds
    {
        $d = new Thresholds();

        return new Thresholds(
            self::int('title_min_px', $d->titleMinPx),
            self::int('title_max_px', $d->titleMaxPx),
            self::int('desc_min_px', $d->descMinPx),
            self::int('desc_max_px', $d->descMaxPx),
            self::int('min_words', $d->minWords),
            self::float('density_min', $d->densityMin),
            self::float('density_max', $d->densityMax),
            self::int('long_sentence_words', $d->longSentenceWords),
            self::int('long_sentence_share', $d->longSentenceSharePct),
            self::int('paragraph_max_words', $d->paragraphMaxWords),
            self::int('subheading_max_words', $d->subheadingMaxWords),
            self::int('passive_share', $d->passiveSharePct),
            self::int('section_min_words', $d->sectionMinWords),
        );
    }

    /** "scheme://host[:port]" einer http(s)-URL, klein; sonst null. */
    public static function origin(string $url): ?string
    {
        return OriginPolicy::normalize($url);
    }

    /** "host[:port]" aus "host", "host:port" oder einer URL, klein; sonst null. */
    public static function authority(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $p = parse_url(str_contains($value, '//') ? $value : '//' . $value);
        if (!is_array($p) || !isset($p['host']) || $p['host'] === '') {
            return null;
        }

        return strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    /** Host ohne Port aus "host", "host:port" oder einer URL, klein; sonst null. */
    public static function host(string $value): ?string
    {
        $authority = self::authority($value);
        if ($authority === null) {
            return null;
        }
        $host = parse_url('//' . $authority, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : null;
    }

    private static function int(string $key, int $default): int
    {
        $v = self::get($key);

        return is_numeric($v) && (int) $v > 0 ? (int) $v : $default;
    }

    private static function float(string $key, float $default): float
    {
        $v = self::get($key);
        if (is_string($v)) {
            $v = str_replace(',', '.', trim($v));
        }

        return is_numeric($v) && (float) $v >= 0 ? (float) $v : $default;
    }
}
