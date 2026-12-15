<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_config;
use rex_request;

/**
 * Erkennt, ob der aktuelle Frontend-Request ein Prüf-Request des Addons ist.
 * Ohne gültiges Token verhält sich das Frontend wie bisher.
 *
 * Das Token gilt nur für die Origin und den Pfad, für die der Renderer es
 * erzeugt hat (Pfad aus REQUEST_URI), nur für GET und nie zusammen mit dem
 * Parameter article_id oder clang: yrewrite löst diese bei anderen Methoden
 * als GET gegen den Pfad auf, und das Gate sähe dann einen anderen Artikel
 * als den, für den das Token gilt. Der Prüfer schreibt nie; nur der Aussteller
 * (Renderer, Einstellungsseite) erneuert den Schlüssel.
 *
 * Hinter einem TLS-terminierenden Proxy müssen die vertrauenswürdigen Proxys
 * in REDAXO konfiguriert sein, sonst sieht der Prüfer http statt https.
 */
final class AuditRequest
{
    public const HEADER = 'X-Seo-Audit';

    public static function isAuditRequest(): bool
    {
        if (!rex::isFrontend()) {
            return false;
        }

        $header = rex_request::server('HTTP_X_SEO_AUDIT', 'string', '');
        if ('' === $header) {
            return false;
        }
        if ('get' !== strtolower((string) rex_request::requestMethod())) {
            return false;
        }
        foreach (['article_id', 'clang'] as $param) {
            if (array_key_exists($param, $_GET) || array_key_exists($param, $_POST) || array_key_exists($param, $_REQUEST) || array_key_exists($param, $_COOKIE)) {
                return false;
            }
        }

        $secret = self::readSecret();
        if (strlen($secret) < Token::MIN_SECRET_LENGTH) {
            return false;
        }

        try {
            $origin = OriginPolicy::normalize(rex::getRequest()->getSchemeAndHttpHost());
        } catch (\Throwable) {
            // z. B. SuspiciousOperationException bei ungültigem Host-Header
            return false;
        }
        if (null === $origin) {
            return false;
        }

        return (new Token($secret))->verify($header, $origin, rex_request::server('REQUEST_URI', 'string', '/'));
    }

    /** Schlüssel zum Prüfen: leer, wenn er fehlt oder zu einer anderen Server-Adresse gehört. Schreibt nie. */
    public static function readSecret(): string
    {
        $secret = rex_config::get('seo_audit', 'token_secret');
        if (!is_string($secret) || strlen($secret) < Token::MIN_SECRET_LENGTH
            || (string) rex_config::get('seo_audit', 'token_secret_server', '') !== (string) rex::getServer()) {
            return '';
        }

        return $secret;
    }

    /**
     * Prüfschlüssel zum Ausstellen. Gehört er zu einer anderen Server-Adresse
     * (Datenbank-Dump in eine andere Umgebung gespielt) oder fehlt er, wird
     * ein neuer erzeugt und sofort gespeichert, damit der folgende Abruf ihn
     * schon liest.
     */
    public static function secret(bool $force = false): string
    {
        $secret = self::readSecret();
        if ($force || '' === $secret) {
            $secret = bin2hex(random_bytes(32));
            rex_config::set('seo_audit', 'token_secret', $secret);
            rex_config::set('seo_audit', 'token_secret_server', (string) rex::getServer());
            rex_config::save();
        }

        return $secret;
    }
}
