<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Wohin ein Prüfabruf geht und für welche Domain er gilt. Rein, ohne REDAXO-Abhängigkeit.
 *
 * Bei mehreren yrewrite-Domains geht der Abruf an die eigene Installation und nennt die gemeinte
 * Domain in einem signierten Header. So lassen sich alle Domains prüfen, ohne dass ihre Namen von
 * hier aus erreichbar sein müssen. Eine lokale Kopie ruft damit auch nie die Live-Website ab.
 */
final class AuditTarget
{
    /**
     * @param string  $base   Origin, an die der Abruf geht
     * @param ?string $domain Origin der gemeinten Domain, null, wenn es die von $base ist
     */
    public function __construct(public readonly string $base, public readonly ?string $domain = null)
    {
    }

    /**
     * @param string  $authority Host[:Port] der yrewrite-Domain
     * @param ?string $scheme    Schema der Domain, null, wenn yrewrite keines vorgibt
     * @param ?string $override  eingetragene Basis-URL der Domain (hat Vorrang)
     * @param string  $current   Origin der eigenen Installation
     */
    public static function forDomain(string $authority, ?string $scheme, ?string $override, string $current): self
    {
        $base = $override ?? $current;
        $scheme = $scheme !== null && $scheme !== '' ? $scheme : (string) parse_url($base, PHP_URL_SCHEME);
        $domain = OriginPolicy::normalize($scheme . '://' . $authority);

        return new self($base, $domain !== $base ? $domain : null);
    }

    /**
     * Server-Variablen, mit denen ein Abruf als Anfrage an $origin gilt. Weitergereichte
     * Proxy-Angaben (yrewrite wertet sie zuerst aus) werden nur ersetzt, wenn es sie gibt.
     *
     * @param array<array-key, mixed> $server $_SERVER der Anfrage
     *
     * @return array<string, string>
     */
    public static function serverVars(string $origin, array $server): array
    {
        $p = parse_url($origin);
        if (!is_array($p) || !isset($p['scheme'], $p['host'])) {
            return [];
        }
        $https = $p['scheme'] === 'https';
        $authority = $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        $vars = [
            'HTTP_HOST' => $authority,
            'SERVER_NAME' => $p['host'],
            'SERVER_PORT' => (string) ($p['port'] ?? ($https ? 443 : 80)),
            'REQUEST_SCHEME' => $p['scheme'],
            'HTTPS' => $https ? 'on' : 'off',
        ];
        if (isset($server['HTTP_X_FORWARDED_HOST'])) {
            $vars['HTTP_X_FORWARDED_HOST'] = $authority;
        }
        if (isset($server['HTTP_X_FORWARDED_PROTO'])) {
            $vars['HTTP_X_FORWARDED_PROTO'] = $p['scheme'];
        }

        return $vars;
    }
}
