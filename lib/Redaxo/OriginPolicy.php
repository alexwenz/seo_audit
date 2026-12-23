<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Welche Origins der Renderer abrufen darf. Rein, ohne REDAXO-Abhängigkeit.
 *
 * Ein Origin ist "scheme://host[:port]" in Kleinbuchstaben, ohne Standardport
 * (80 bei http, 443 bei https). Adressen mit Zugangsdaten (user@host) oder
 * anderen Schemata als http(s) haben keinen Origin.
 */
final class OriginPolicy
{
    private const DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    public static function normalize(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        $p = parse_url($url);
        if (!is_array($p) || !isset($p['scheme'], $p['host']) || $p['host'] === '' || isset($p['user']) || isset($p['pass'])) {
            return null;
        }
        $scheme = strtolower($p['scheme']);
        if (!isset(self::DEFAULT_PORTS[$scheme])) {
            return null;
        }
        $port = isset($p['port']) && $p['port'] !== self::DEFAULT_PORTS[$scheme] ? ':' . $p['port'] : '';

        return $scheme . '://' . strtolower($p['host']) . $port;
    }

    /**
     * Aus http wird https, wenn derselbe Host in $https steht. Ein anderer Host ändert nichts:
     * Nach einem Dump-Import gehört er oft zur Live-Website.
     *
     * @param string       $origin Origin aus normalize()
     * @param list<string> $https  https-Origins aus normalize()
     */
    public static function preferHttps(string $origin, array $https): string
    {
        $secure = (string) preg_replace('~^http://~', 'https://', $origin);

        return in_array($secure, $https, true) ? $secure : $origin;
    }

    /** @param list<string> $allowlist URLs oder Origins */
    public static function isAllowed(string $origin, array $allowlist): bool
    {
        $origin = self::normalize($origin);
        if ($origin === null) {
            return false;
        }
        foreach ($allowlist as $entry) {
            if (self::normalize($entry) === $origin) {
                return true;
            }
        }

        return false;
    }
}
