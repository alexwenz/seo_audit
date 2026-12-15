<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_config;
use rex_i18n;
use rex_logger;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Site\RobotsTxt;

/**
 * Prüfungen, die die ganze Website betreffen und nicht eine Seite: robots.txt
 * (sperrt sie KI-Crawler?) und llms.txt (gibt es sie?).
 *
 * Beide Dateien kommen per HTTP von der eigenen Instanz (Renderer::fetchOwnText),
 * denn yrewrite liefert die robots.txt dynamisch je Domain. Das Ergebnis liegt in
 * rex_config('seo_audit', 'site_findings') und enthält keine Nutzerdaten.
 */
final class SiteChecks
{
    public const TIMEOUT = 10;
    public const MAX_BYTES = 524288;

    /** @return array{checked_at: string, findings: list<array<string, mixed>>} */
    public static function run(): array
    {
        $findings = [];

        $robots = self::fetch('/robots.txt');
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

        $llms = self::fetch('/llms.txt');
        $findings[] = $llms['error'] === null && trim($llms['body']) !== ''
            ? new Finding('site.llms_txt', Severity::Info, 'seo_audit_site_llms_txt_found')
            : new Finding('site.llms_txt', Severity::Info, 'seo_audit_site_llms_txt_missing');

        $result = [
            'checked_at' => date('Y-m-d H:i:s'),
            'findings' => array_map(static fn (Finding $f): array => $f->toArray(), $findings),
        ];
        rex_config::set('seo_audit', 'site_findings', $result);

        return $result;
    }

    /** @return array{checked_at: string, findings: list<array<string, mixed>>}|null */
    public static function stored(): ?array
    {
        $v = rex_config::get('seo_audit', 'site_findings');

        return is_array($v) && isset($v['checked_at'], $v['findings']) && is_array($v['findings']) ? $v : null;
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
    private static function fetch(string $path): array
    {
        try {
            $response = Renderer::fetchOwnText($path, self::TIMEOUT, self::MAX_BYTES);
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
