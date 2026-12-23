<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Index;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

final class CanonicalCheck implements CheckInterface
{
    public function id(): string
    {
        return 'index.canonical';
    }

    public function group(): Group
    {
        return Group::Index;
    }

    public function weight(): int
    {
        return 2;
    }

    public function statusDependent(CheckContext $c): bool
    {
        return true;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $canonical = $doc->canonical();
        if ($canonical === null || $canonical === '') {
            // yrewrite lässt das Canonical bei gewolltem noindex weg. Gibt das Template trotzdem index aus, fehlt es wirklich.
            if ($c->intentionalNoindex && RobotsCheck::isNoindex($doc->robots())) {
                return [new Finding($this->id(), Severity::Info, 'seo_audit_index_canonical_noindex')];
            }

            return [new Finding($this->id(), Severity::Warning, 'seo_audit_index_canonical_missing', [], null, null)];
        }
        if (self::normalize($canonical, $page->url) !== self::normalize($page->url, $page->url) && !$c->intentionalCanonical) {
            return [new Finding($this->id(), Severity::Warning, 'seo_audit_index_canonical_elsewhere', ['canonical' => $canonical], $canonical, FixTarget::SEO_META)];
        }

        return [new Finding($this->id(), Severity::Ok, 'seo_audit_index_canonical_ok')];
    }

    /** Schema und Host ohne Groß-/Kleinschreibung, ohne Schluss-Slash; Query und Fragment bleiben. */
    private static function normalize(string $url, string $base): string
    {
        $p = parse_url($url);
        if ($p === false) {
            return $url;
        }
        if (!isset($p['host'])) {
            $b = parse_url($base) ?: [];
            $p['scheme'] ??= $b['scheme'] ?? '';
            $p['host'] = $b['host'] ?? '';
            $p['port'] ??= $b['port'] ?? null;
            if (!str_starts_with($p['path'] ?? '', '/')) {
                $p['path'] = '/' . ($p['path'] ?? '');
            }
        }

        $scheme = strtolower($p['scheme'] ?? (parse_url($base, PHP_URL_SCHEME) ?: ''));
        $port = $p['port'] ?? null;
        if (($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)) {
            $port = null;
        }

        return $scheme .  '://' . strtolower($p['host'] ?? '')
            . ($port !== null ? ':' . $port : '')
            . rtrim($p['path'] ?? '', '/')
            . (isset($p['query']) ? '?' . $p['query'] : '')
            . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
    }
}
