<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Ungültiges JSON-LD wird ignoriert; typische Ursache sind Output-Filter wie sprog-Abkürzungen im Script-Block. */
final class JsonLdValidCheck extends GeoCheck
{
    public function id(): string
    {
        return 'geo.jsonld_valid';
    }

    public function weight(): int
    {
        return 5;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $blocks = $doc->jsonLd();
        if ($blocks === []) {
            return [$this->finding(Severity::Info, 'none')];
        }
        $parsed = JsonLdNodes::parse($blocks);
        /** @var list<Finding> $out */
        $out = [];
        foreach ($parsed['invalid'] as $index) {
            $out[] = $this->finding(Severity::Blocker, 'invalid', ['block' => $index + 1]);
        }
        foreach ($parsed['empty'] as $index) {
            $out[] = $this->finding(Severity::Info, 'empty', ['block' => $index + 1]);
        }
        $filled = count($blocks) - count($parsed['empty']);
        if ($parsed['invalid'] === [] && $filled > 0) {
            $out[] = $this->finding(Severity::Ok, $filled === 1 ? 'ok_one' : 'ok', ['count' => $filled]);
        }

        return $out;
    }
}
