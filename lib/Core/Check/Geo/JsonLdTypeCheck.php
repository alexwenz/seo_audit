<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

final class JsonLdTypeCheck extends GeoCheck
{
    public function id(): string
    {
        return 'geo.jsonld_type';
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $nodes = JsonLdNodes::parse($doc->jsonLd())['valid'];
        if ($nodes === []) {
            return [$this->finding(Severity::Na, 'na')];
        }
        $untyped = 0;
        foreach ($nodes as $node) {
            if (JsonLdNodes::types($node) === []) {
                ++$untyped;
            }
        }
        if ($untyped > 0) {
            return [$this->finding(Severity::Warning, $untyped === 1 ? 'warning_one' : 'warning', ['count' => $untyped])];
        }

        return [$this->finding(Severity::Ok, count($nodes) === 1 ? 'ok_one' : 'ok', ['count' => count($nodes)])];
    }
}
