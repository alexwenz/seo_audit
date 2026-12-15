<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_addon;
use rex_article;
use rex_logger;
use rex_socket;
use rex_socket_exception;
use rex_yrewrite;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\PageSnapshot;
use Symfony\Component\HttpFoundation\Request;

/**
 * Holt das HTML einer Seite per HTTP von der eigenen Instanz.
 *
 * Ziel ist nie die yrewrite-Domain selbst (nach einem Dump-Import zeigt sie
 * oft auf die Herkunftsumgebung), sondern der aktuelle Host oder eine in den
 * Einstellungen hinterlegte Basis-URL je Domain. Weiterleitungen werden nicht
 * verfolgt. Host und URL kommen nie aus Request-Parametern.
 *
 * Abgerufen wird nur ein Origin aus der Allowlist (allowlist()). Der Host der
 * Backend-Anfrage zählt nur, wenn er selbst darin steht. Ein gefälschter
 * Host-Header lenkt den Abruf, das Token und die Basic-Auth-Daten damit nicht
 * auf einen fremden Server.
 */
final class Renderer
{
    public const TIMEOUT = 15;
    public const TOKEN_TTL = 300;
    public const MAX_BYTES = 5_000_000;

    public function render(PageRef $ref): RenderResult
    {
        if ($ref->type === PageRef::TYPE_URL) {
            return $this->renderUrl($ref);
        }
        if ($ref->type !== PageSource::TYPE_ARTICLE) {
            return RenderResult::unreachable('seo_audit_unreachable_unsupported', $ref->type);
        }
        if (rex_article::get($ref->id, $ref->clang) === null) {
            return RenderResult::unreachable('seo_audit_unreachable_missing');
        }

        $secret = AuditRequest::secret();
        if (strlen($secret) < Token::MIN_SECRET_LENGTH) {
            return RenderResult::unreachable('seo_audit_unreachable_no_secret');
        }

        $current = self::currentOrigin();
        if ($current === null) {
            return RenderResult::unreachable('seo_audit_unreachable_no_host');
        }

        $location = PageSource::locate($ref->id, $ref->clang);
        if ($location['redirect'] !== null) {
            return RenderResult::redirect($location['redirect']);
        }
        if ($location['path'] === null) {
            return RenderResult::unreachable('seo_audit_unreachable_no_url');
        }

        $base = $this->base($location['domain'], $current);
        if ($base === null) {
            return RenderResult::unreachable('seo_audit_unreachable_domain', (string) $location['domain']?->getName());
        }

        $path = self::encodePath($location['path']);
        $url = $base . $path;
        $origin = OriginPolicy::normalize($url);
        if ($origin === null || !OriginPolicy::isAllowed($origin, self::allowlist())) {
            return RenderResult::unreachable('seo_audit_unreachable_host', (string) $origin);
        }

        return $this->fetch($url, $location['publicUrl'] ?? $url, new Token($secret));
    }

    /**
     * Seite des url-Addons: Pfad und öffentliche Adresse stammen aus der url-Zeile des Datensatzes
     * (nie aus einer Anfrage). Abgerufen wird wie bei Artikeln von der Basis der yrewrite-Domain des
     * Hosts (aktueller Origin oder eingetragene Basis-URL), nie von der Adresse der Zeile selbst:
     * nach einem Dump-Import zeigt sie auf die Herkunftsumgebung.
     */
    private function renderUrl(PageRef $ref): RenderResult
    {
        $location = UrlPageSource::locate($ref);
        if ($location === null) {
            return RenderResult::unreachable('seo_audit_unreachable_url_missing');
        }
        $secret = AuditRequest::secret();
        if (strlen($secret) < Token::MIN_SECRET_LENGTH) {
            return RenderResult::unreachable('seo_audit_unreachable_no_secret');
        }
        $current = self::currentOrigin();
        if ($current === null) {
            return RenderResult::unreachable('seo_audit_unreachable_no_host');
        }

        if (rex_addon::get('yrewrite')->isAvailable()) {
            $bases = [];
            foreach (rex_yrewrite::getDomains() as $name => $domain) {
                $authority = $name !== 'default' ? Settings::authority((string) $domain->getUrl()) : null;
                if ($authority !== null) {
                    $bases[$authority] = $this->base($domain, $current);
                }
            }
            $base = UrlPages::baseFor($location['host'], $bases, $current);
        } else {
            $base = $current;
        }
        if ($base === null) {
            return RenderResult::unreachable('seo_audit_unreachable_domain', $location['host']);
        }

        $path = self::encodePath($location['path']);
        $url = $base . $path;
        $origin = OriginPolicy::normalize($url);
        if ($origin === null || !OriginPolicy::isAllowed($origin, self::allowlist())) {
            return RenderResult::unreachable('seo_audit_unreachable_host', (string) $origin);
        }

        return $this->fetch($url, $location['origin'] . $path, new Token($secret));
    }

    /** Leerzeichen, Umlaute u. Ä. aus eigenen URLs kodieren, sonst bricht die Anfragezeile. */
    private static function encodePath(string $path): string
    {
        return (string) preg_replace_callback(
            "~[^A-Za-z0-9\\-._\\~!$&'()*+,;=:@/?%]~",
            static fn (array $m): string => rawurlencode($m[0]),
            $path,
        );
    }

    /**
     * Origin, gegen den geprüft wird: der Host der Backend-Anfrage, wenn er
     * in der Allowlist steht, sonst die Server-Adresse aus der
     * REDAXO-Konfiguration (auch auf der Konsole, im Cronjob, im Frontend).
     */
    public static function currentOrigin(): ?string
    {
        $request = rex::getProperty('request');
        if (PHP_SAPI !== 'cli' && rex::isBackend() && $request instanceof Request) {
            $origin = OriginPolicy::normalize($request->getSchemeAndHttpHost());
            if ($origin !== null && OriginPolicy::isAllowed($origin, self::allowlist())) {
                return $origin;
            }
        }

        return self::serverOrigin();
    }

    /**
     * Erlaubte Origins: Server-Adresse, alle yrewrite-Domains außer
     * "default", Schlüssel (als https) und Werte von base_urls.
     *
     * @return list<string>
     */
    public static function allowlist(): array
    {
        $list = [];
        if (($server = self::serverOrigin()) !== null) {
            $list[] = $server;
        }
        if (rex_addon::get('yrewrite')->isAvailable()) {
            foreach (rex_yrewrite::getDomains() as $name => $domain) {
                if ($name !== 'default' && ($origin = OriginPolicy::normalize((string) $domain->getUrl())) !== null) {
                    $list[] = $origin;
                }
            }
        }
        foreach (Settings::baseUrls() as $domain => $base) {
            if (($origin = OriginPolicy::normalize('https://' . $domain)) !== null) {
                $list[] = $origin;
            }
            $list[] = $base;
        }

        return array_values(array_unique($list));
    }

    private static function serverOrigin(): ?string
    {
        return OriginPolicy::normalize((string) rex::getServer());
    }

    /** Basic-Auth nur über https und nur an die Server-Adresse oder eine eingetragene Basis-URL. */
    private static function maySendCredentials(string $url): bool
    {
        $origin = OriginPolicy::normalize($url);
        if ($origin === null || !str_starts_with($origin, 'https://')) {
            return false;
        }

        return $origin === self::serverOrigin() || in_array($origin, Settings::baseUrls(), true);
    }

    /** Basis-URL für die Domain des Artikels, null, wenn sie von hier aus nicht erreichbar ist. */
    private function base(?\rex_yrewrite_domain $domain, string $current): ?string
    {
        if ($domain === null || $domain->getName() === 'default') {
            return $current;
        }
        // Eine eingetragene Basis-URL hat Vorrang (die Allowlist prüft sie anschließend).
        $override = Settings::baseUrls()[strtolower($domain->getName())] ?? null;
        if ($override !== null) {
            return $override;
        }
        $domains = array_filter(
            rex_yrewrite::getDomains(),
            static fn (\rex_yrewrite_domain $d): bool => $d->getName() !== 'default',
        );
        if (count($domains) <= 1) {
            return $current;
        }
        $name = strtolower($domain->getName());
        if ($name === Settings::authority($current)) {
            return $current;
        }

        return null;
    }

    /**
     * Zertifikatsprüfung ist an. Abschalten (Einstellung ssl_verify = 0) nur
     * für lokale Umgebungen, deren Zertifikat sich nicht prüfen lässt, etwa
     * WampServer: dessen CA hat kein "CA:TRUE", OpenSSL 3 lehnt sie ab.
     *
     * Die Einstellung gilt nur für die Server-Adresse der eigenen Instanz.
     * Für Ziele aus base_urls bleibt die Prüfung immer an.
     */
    private static function verifyTls(string $url): bool
    {
        $disabled = in_array(Settings::get('ssl_verify', true), [false, 0, '0', '', 'false'], true);
        if (!$disabled) {
            return true;
        }
        $origin = OriginPolicy::normalize($url);

        return $origin === null || $origin !== self::serverOrigin();
    }

    /**
     * Gemeinsamer Socket für Abrufe an die eigene Instanz: keine Weiterleitungen,
     * Zertifikatsprüfung nach verifyTls(), Basic-Auth nur auf Wunsch und nur an
     * Server-Adresse oder eingetragene Basis-URL. Die Allowlist prüft der Aufrufer.
     */
    private static function openSocket(string $url, string $accept, int $timeout, bool $credentials): rex_socket
    {
        $socket = rex_socket::factoryUrl($url);
        $socket->setTimeout($timeout);
        $socket->followRedirects(false);
        $socket->addHeader('User-Agent', 'seo_audit-bot/' . rex_addon::get('seo_audit')->getVersion());
        $socket->addHeader('Accept', $accept);
        if (!self::verifyTls($url)) {
            $socket->setOptions(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        }
        $user = Settings::string('basic_auth_user');
        if ($credentials && $user !== '' && self::maySendCredentials($url)) {
            $socket->addBasicAuthorization($user, (string) Settings::get('basic_auth_password', ''));
        }

        return $socket;
    }

    /**
     * Holt eine Textdatei (robots.txt, llms.txt) von der Server-Adresse der eigenen
     * Instanz. Ohne Token, ohne Basic-Auth, ohne Weiterleitungen, höchstens $maxBytes.
     *
     * @return array{status: int, body: string, contentType: string}
     *
     * @throws rex_socket_exception
     * @throws \RuntimeException wenn der Origin nicht in der Allowlist steht
     */
    public static function fetchOwnText(string $path, int $timeout, int $maxBytes): array
    {
        $origin = self::serverOrigin();
        if ($origin === null || !OriginPolicy::isAllowed($origin, self::allowlist())) {
            throw new \RuntimeException('Server origin not allowed');
        }
        $previousTimeout = ini_get('default_socket_timeout');
        ini_set('default_socket_timeout', (string) $timeout);
        try {
            $socket = self::openSocket($origin . $path, 'text/plain', $timeout, false);
            $response = $socket->doGet();
            $status = (int) $response->getStatusCode();
            $body = '';
            if ($response->isSuccessful()) {
                while (strlen($body) < $maxBytes && false !== ($chunk = $response->getBufferedBody(8192))) {
                    $body .= $chunk;
                }
                $body = substr($body, 0, $maxBytes);
            }

            return ['status' => $status, 'body' => $body, 'contentType' => strtolower((string) $response->getHeader('content-type', ''))];
        } finally {
            if ($previousTimeout !== false) {
                ini_set('default_socket_timeout', $previousTimeout);
            }
        }
    }

    private function fetch(string $url, string $publicUrl, Token $tokens): RenderResult
    {
        // Token nur für genau die Origin und den Pfad, die hier angefragt werden.
        $origin = OriginPolicy::normalize($url);
        if ($origin === null) {
            return RenderResult::unreachable('seo_audit_unreachable_host');
        }
        $token = $tokens->create($origin, (string) parse_url($url, PHP_URL_PATH), self::TOKEN_TTL);

        $previousTimeout = ini_get('default_socket_timeout');
        ini_set('default_socket_timeout', (string) self::TIMEOUT);
        try {
            $socket = self::openSocket($url, 'text/html', self::TIMEOUT, true);
            $socket->addHeader(AuditRequest::HEADER, $token);
            $response = $socket->doGet();
            $status = (int) $response->getStatusCode();

            if ($response->isRedirection()) {
                return RenderResult::redirect((string) $response->getHeader('location', ''));
            }
            if ($status >= 400 || !$response->isSuccessful()) {
                return RenderResult::unreachable('seo_audit_unreachable_http', (string) $status);
            }

            $body = '';
            while (strlen($body) <= self::MAX_BYTES && false !== ($chunk = $response->getBufferedBody(8192))) {
                $body .= $chunk;
            }
            if (strlen($body) > self::MAX_BYTES) {
                return RenderResult::unreachable('seo_audit_unreachable_too_large', (string) round(self::MAX_BYTES / 1_000_000, 1));
            }

            return RenderResult::ok(new PageSnapshot($publicUrl, $body, $status));
        } catch (rex_socket_exception $e) {
            rex_logger::logException($e);

            return RenderResult::unreachable('seo_audit_unreachable_connect');
        } finally {
            if ($previousTimeout !== false) {
                ini_set('default_socket_timeout', $previousTimeout);
            }
        }
    }
}
