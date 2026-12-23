<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_config;
use rex_i18n;
use rex_logger;
use rex_yrewrite_domain;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Site\RobotsTxt;
use SeoAudit\Core\Value;

/**
 * Prüfung, die die ganze Website betrifft und nicht eine Seite: Sperrt die robots.txt
 * KI-Crawler? Je yrewrite-Domain.
 *
 * Die Datei kommt per HTTP von der eigenen Instanz (Renderer::fetchOwnText), denn
 * yrewrite liefert sie dynamisch je Domain. Das Ergebnis liegt in
 * rex_config('seo_audit', 'site_findings') und enthält keine Nutzerdaten.
 */
final class SiteChecks
{
    public const TIMEOUT = 10;
    public const MAX_BYTES = 524288;
    /** Stand bis 1.0.0-beta14: Gespeicherte Ergebnisse enthalten bis zum nächsten Lauf noch die Angabe zur llms.txt. */
    private const REMOVED = 'site.llms_txt';

    /** @return array{checked_at: string, sites: list<array{domain: string, findings: list<array<mixed>>}>} */
    public static function run(): array
    {
        $sites = [];
        foreach (PageDomain::all() ?: [null] as $domain) {
            $sites[] = [
                'domain' => (string) $domain?->getName(),
                'findings' => array_map(static fn (Finding $f): array => $f->toArray(), self::check($domain)),
            ];
        }
        $result = ['checked_at' => date('Y-m-d H:i:s'), 'sites' => $sites];
        rex_config::set('seo_audit', 'site_findings', $result);

        return $result;
    }

    /** @return list<Finding> */
    private static function check(?rex_yrewrite_domain $domain): array
    {
        $findings = [];

        $robots = self::fetchRobots($domain);
        $status = $robots['status'];
        if ($robots['error'] === null) {
            array_push($findings, ...self::crawlerFindings($robots['body']));
        } elseif ($status !== null && $status >= 500) {
            // RFC 9309: Bei Serverfehlern gehen Crawler von einer vollständigen Sperre aus.
            $findings[] = new Finding('site.robots', Severity::Warning, 'seo_audit_site_robots_server_error', ['status' => $status]);
        } elseif ($status === 401 || $status === 403) {
            $findings[] = new Finding('site.robots', Severity::Info, 'seo_audit_site_robots_protected', ['status' => $status]);
        } elseif ($status !== null && $status >= 400) {
            // RFC 9309: Fehlt die Datei (404, 410 u. a.), gilt alles als erlaubt.
            $findings[] = new Finding('site.robots', Severity::Info, 'seo_audit_site_robots_missing');
            $findings[] = new Finding('site.ai_crawlers', Severity::Ok, 'seo_audit_site_ai_crawlers_ok', ['count' => count(RobotsTxt::AI_AGENTS)]);
        } else {
            $findings[] = new Finding('site.robots', Severity::Info, 'seo_audit_site_robots_unreachable', ['reason' => $robots['error']]);
        }

        return $findings;
    }

    /** @return array{checked_at: string, sites: list<array{domain: string, findings: list<array<mixed>>}>}|null */
    public static function stored(): ?array
    {
        $v = rex_config::get('seo_audit', 'site_findings');
        if (!is_array($v) || !isset($v['checked_at'])) {
            return null;
        }
        // Stand bis 1.0.0-beta9: eine Liste für die ganze Installation.
        $stored = is_array($v['findings'] ?? null) ? [['domain' => '', 'findings' => $v['findings']]] : ($v['sites'] ?? null);
        if (!is_array($stored)) {
            return null;
        }
        $sites = [];
        foreach ($stored as $site) {
            if (is_array($site) && is_array($site['findings'] ?? null)) {
                $sites[] = ['domain' => Value::string($site['domain'] ?? null), 'findings' => array_values(array_filter($site['findings'], static fn (mixed $f): bool => is_array($f) && ($f['checkId'] ?? '') !== self::REMOVED))];
            }
        }

        return ['checked_at' => Value::string($v['checked_at']), 'sites' => $sites];
    }

    /** @return list<Finding> */
    private static function crawlerFindings(string $robots): array
    {
        $blocked = RobotsTxt::blockedAgents($robots, RobotsTxt::AI_AGENTS);
        $search = array_values(array_intersect(RobotsTxt::SEARCH_AGENTS, $blocked));
        $training = array_values(array_intersect(RobotsTxt::TRAINING_AGENTS, $blocked));
        $findings = [];
        if ($search !== []) {
            $findings[] = new Finding('site.ai_crawlers', Severity::Warning, 'seo_audit_site_ai_crawlers_warning_search', ['agents' => implode(', ', $search)]);
        }
        if ($training !== []) {
            $findings[] = new Finding('site.ai_crawlers', Severity::Warning, 'seo_audit_site_ai_crawlers_warning_training', ['agents' => implode(', ', $training)]);
        }
        if ($findings === []) {
            $findings[] = new Finding('site.ai_crawlers', Severity::Ok, 'seo_audit_site_ai_crawlers_ok', ['count' => count(RobotsTxt::AI_AGENTS)]);
        }

        return $findings;
    }

    /** @return array{body: string, status: ?int, error: ?string} error: Grund (Klartext), wenn nichts Brauchbares kam */
    private static function fetchRobots(?rex_yrewrite_domain $domain): array
    {
        try {
            $response = Renderer::fetchOwnText($domain, '/robots.txt', self::TIMEOUT, self::MAX_BYTES);
        } catch (\Throwable $e) {
            rex_logger::logException($e);

            return ['body' => '', 'status' => null, 'error' => rex_i18n::rawMsg('seo_audit_site_reason_connect')];
        }
        $status = $response['status'];
        if ($status < 200 || $status >= 300) {
            return ['body' => '', 'status' => $status, 'error' => 'HTTP ' . $status];
        }
        // Eine Fehlerseite mit Status 200 ist keine Textdatei: erst der Content-Type, hilfsweise der Anfang.
        if (str_contains($response['contentType'], 'text/html') || preg_match('/^\s*<(?:!doctype|html)\b/i', $response['body']) === 1) {
            return ['body' => '', 'status' => $status, 'error' => rex_i18n::rawMsg('seo_audit_site_reason_html')];
        }

        return ['body' => $response['body'], 'status' => $status, 'error' => null];
    }
}
