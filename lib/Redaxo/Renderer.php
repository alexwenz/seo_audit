<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_addon;
use rex_article;
use rex_clang;
use rex_i18n;
use rex_logger;
use rex_socket;
use rex_socket_exception;
use rex_yrewrite;
use rex_yrewrite_domain;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Redaxo\Setup\Rules;
use Symfony\Component\HttpFoundation\Request;

/**
 * Holt das HTML einer Seite per HTTP von der eigenen Instanz.
 *
 * Ziel ist nie die yrewrite-Domain selbst (nach einem Dump-Import zeigt sie
 * oft auf die Herkunftsumgebung), sondern der aktuelle Host oder eine in den
 * Einstellungen hinterlegte Basis-URL je Domain. Für welche Domain der Abruf
 * gilt, steht dann in einem signierten Header (AuditTarget). Weiterleitungen
 * werden nicht verfolgt. Host und URL kommen nie aus Request-Parametern.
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

    /** @param bool $viaServer immer über die Server-Adresse abrufen, auch im Backend (siehe nightly()) */
    public function __construct(private readonly bool $viaServer = false)
    {
    }

    /**
     * Ruft ab wie der nächtliche Lauf auf der Konsole: über die Server-Adresse aus den Systemeinstellungen,
     * nie über die Adresse der Backend-Anfrage.
     */
    public static function nightly(): self
    {
        return new self(true);
    }

    /** Testabruf der Startseite; ohne Domain die der Installation. */
    public function probe(?rex_yrewrite_domain $domain): RenderResult
    {
        $id = $domain?->getStartId() ?? rex_article::getSiteStartArticleId();
        $clang = $domain?->getStartClang() ?? rex_clang::getStartId();

        return $this->render(new PageRef(PageRef::TYPE_ARTICLE, (int) $id, (int) $clang, ''));
    }

    /** Lässt sich die Website prüfen? Eine Sprachweiche auf der Startseite zählt als erreichbar. */
    public static function reachable(RenderResult $result, ?rex_yrewrite_domain $domain): bool
    {
        if ($result->state !== RenderResult::REDIRECT) {
            return $result->state === RenderResult::OK;
        }
        $public = $domain !== null ? (string) $domain->getUrl() : (string) rex::getServer();
        $requested = $result->url ?? $public;

        return Rules::redirectIsLocal($requested, (string) RedirectReason::target($result->reason), [$requested, $public]);
    }

    /**
     * Wirken Basic-Auth und „SSL-Zertifikat nicht prüfen“ beim Abruf dieser Domain?
     *
     * @return array{credentials: bool, ssl: bool}
     */
    public function access(?rex_yrewrite_domain $domain): array
    {
        $current = $this->origin();
        $base = $current !== null ? self::target($domain, $current)->base : '';

        return [
            'credentials' => self::maySendCredentials($base),
            'ssl' => str_starts_with($base, 'https://') && OriginPolicy::normalize($base) === self::serverOrigin(),
        ];
    }

    /**
     * Websites, deren Seiten dieser Renderer ohne https abrufen würde: Namen der yrewrite-Domains,
     * ohne Domains die Server-Adresse. Es zählt das tatsächliche Abrufziel je Domain. Artikel außerhalb aller
     * Domains ruft er immer über die eigene Adresse ab, sie stehen als eigener Eintrag dabei.
     *
     * @return list<string>
     */
    public function insecureSites(): array
    {
        $current = $this->origin();
        $domains = PageDomain::all();
        $out = [];
        foreach ($domains ?: [null] as $domain) {
            // Ohne eigene Adresse ruft render() gar nichts ab, auch nicht mit eingetragener Basis-URL.
            if ($current === null || !str_starts_with(self::target($domain, $current)->base, 'https://')) {
                $out[] = $domain !== null ? (string) $domain->getName() : (string) rex::getServer();
            }
        }
        if ($domains !== [] && !str_starts_with((string) $current, 'https://') && PageDomain::hasPagesOutside()) {
            $out[] = rex_i18n::rawMsg('seo_audit_pages_without_domain');
        }

        return $out;
    }

    private function origin(): ?string
    {
        return $this->viaServer ? self::serverOrigin() : self::currentOrigin();
    }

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

        $current = $this->origin();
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

        $target = self::target($location['domain'], $current);

        $path = self::encodePath($location['path']);
        $url = $target->base . $path;
        $origin = OriginPolicy::normalize($url);
        if ($origin === null || !OriginPolicy::isAllowed($origin, self::allowlist())) {
            return RenderResult::unreachable('seo_audit_unreachable_host', (string) $origin);
        }

        return $this->fetch($url, $location['publicUrl'] ?? $url, new Token($secret), $target->domain)->withUrl($url);
    }

    /**
     * Seite des url-Addons: Pfad und öffentliche Adresse stammen aus der url-Zeile des Datensatzes
     * (nie aus einer Anfrage). Abgerufen wird wie bei Artikeln von der eigenen Installation oder der
     * eingetragenen Basis-URL der yrewrite-Domain, nie von der Adresse der Zeile selbst:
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
        $current = $this->origin();
        if ($current === null) {
            return RenderResult::unreachable('seo_audit_unreachable_no_host');
        }

        // Ohne yrewrite gibt es nur die eigene Adresse, mit yrewrite muss der Host zu einer Domain gehören.
        $domain = PageDomain::byAuthority($location['host']);
        if ($domain === null && rex_addon::get('yrewrite')->isAvailable() && $location['host'] !== Settings::authority($current)) {
            return RenderResult::unreachable('seo_audit_unreachable_domain', $location['host']);
        }
        $target = self::target($domain, $current);

        $path = self::encodePath($location['path']);
        $url = $target->base . $path;
        $origin = OriginPolicy::normalize($url);
        if ($origin === null || !OriginPolicy::isAllowed($origin, self::allowlist())) {
            return RenderResult::unreachable('seo_audit_unreachable_host', (string) $origin);
        }

        return $this->fetch($url, $location['origin'] . $path, new Token($secret), $target->domain)->withUrl($url);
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
        // Beide Fassungen: Das Backend kann auch unter der eingetragenen http-Adresse laufen.
        foreach ([self::serverOrigin(), OriginPolicy::normalize((string) rex::getServer())] as $server) {
            if ($server !== null) {
                $list[] = $server;
            }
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

    /** Server-Adresse aus den Systemeinstellungen; mit https, wenn yrewrite denselben Host mit https führt. */
    public static function serverOrigin(): ?string
    {
        $origin = OriginPolicy::normalize((string) rex::getServer());

        return $origin !== null ? OriginPolicy::preferHttps($origin, self::httpsDomains()) : null;
    }

    /** Wie rex::getServer(), aber mit dem Schema aus serverOrigin(). */
    public static function serverUrl(): string
    {
        $server = (string) rex::getServer();

        return str_starts_with((string) self::serverOrigin(), 'https://') ? (string) preg_replace('~^\s*http://~i', 'https://', $server) : $server;
    }

    /**
     * Origins der yrewrite-Domains, die ausdrücklich mit https eingetragen sind. Ohne Angabe richtet sich
     * getUrl() nach der laufenden Anfrage und fiele auf der Konsole anders aus als im Backend.
     *
     * @return list<string>
     */
    public static function httpsDomains(): array
    {
        $out = [];
        foreach (PageDomain::all() as $domain) {
            if (strtolower((string) $domain->getScheme()) === 'https' && ($origin = OriginPolicy::normalize('https://' . $domain->getName())) !== null) {
                $out[] = $origin;
            }
        }

        return $out;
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

    /** Abrufziel für eine Domain: ihre eingetragene Basis-URL, sonst die eigene Installation. */
    private static function target(?rex_yrewrite_domain $domain, string $current): AuditTarget
    {
        if ($domain === null || $domain->getName() === 'default') {
            return new AuditTarget($current);
        }
        $name = strtolower($domain->getName());

        return AuditTarget::forDomain($name, $domain->getScheme(), Settings::baseUrls()[$name] ?? null, $current);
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
        // rex_socket lässt den Port im Host-Header weg, die Origin des Tokens enthält ihn.
        $socket->addHeader('Host', (string) Settings::authority($url));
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
     * Holt eine Textdatei (robots.txt, llms.txt) der Domain von der eigenen Instanz.
     * Ohne Basic-Auth, ohne Weiterleitungen, höchstens $maxBytes.
     *
     * @param ?rex_yrewrite_domain $domain null: ohne yrewrite-Domain
     *
     * @return array{status: int, body: string, contentType: string}
     *
     * @throws rex_socket_exception
     * @throws \RuntimeException wenn der Origin nicht in der Allowlist steht
     */
    public static function fetchOwnText(?rex_yrewrite_domain $domain, string $path, int $timeout, int $maxBytes): array
    {
        $current = self::currentOrigin();
        $target = $current !== null ? self::target($domain, $current) : null;
        if ($target === null || !OriginPolicy::isAllowed($target->base, self::allowlist())) {
            throw new \RuntimeException('Origin not allowed');
        }
        $previousTimeout = ini_get('default_socket_timeout');
        ini_set('default_socket_timeout', (string) $timeout);
        try {
            $socket = self::openSocket($target->base . $path, 'text/plain', $timeout, false);
            if ($target->domain !== null) {
                self::addToken($socket, new Token(AuditRequest::secret()), $target->base, $path, $target->domain);
            }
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

    /** Prüf-Token für genau diese Origin, diesen Pfad und, wenn angegeben, diese Domain. */
    private static function addToken(rex_socket $socket, Token $tokens, string $origin, string $path, ?string $domain): void
    {
        $socket->addHeader(AuditRequest::HEADER, $tokens->create($origin, $path, self::TOKEN_TTL, null, $domain ?? ''));
        if ($domain !== null) {
            $socket->addHeader(AuditRequest::HEADER_DOMAIN, $domain);
        }
    }

    private function fetch(string $url, string $publicUrl, Token $tokens, ?string $domain): RenderResult
    {
        // Token nur für genau die Origin und den Pfad, die hier angefragt werden.
        $origin = OriginPolicy::normalize($url);
        if ($origin === null) {
            return RenderResult::unreachable('seo_audit_unreachable_host');
        }

        $previousTimeout = ini_get('default_socket_timeout');
        ini_set('default_socket_timeout', (string) self::TIMEOUT);
        try {
            $socket = self::openSocket($url, 'text/html', self::TIMEOUT, true);
            self::addToken($socket, $tokens, $origin, (string) parse_url($url, PHP_URL_PATH), $domain);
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
