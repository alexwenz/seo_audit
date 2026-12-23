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
        $invalid = array_map(fn (int $index): Finding => $this->finding(Severity::Blocker, 'invalid', ['block' => $index + 1]), $parsed['invalid']);
        $empty = array_map(fn (int $index): Finding => $this->finding(Severity::Info, 'empty', ['block' => $index + 1]), $parsed['empty']);
        if ($invalid !== []) {
            return [...$invalid, ...$empty];
        }
        $filled = count($blocks) - count($empty);
        if ($empty !== [] && $filled === 0) {
            return $empty;
        }

        return [...$empty, $this->finding(Severity::Ok, $filled === 1 ? 'ok_one' : 'ok', ['count' => $filled])];
    }
}
