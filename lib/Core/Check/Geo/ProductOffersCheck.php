<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Hausregel: kein Product ohne Preis oder Bewertung (die Search Console meldet es per Warnmail). */
final class ProductOffersCheck extends GeoCheck
{
    public function id(): string
    {
        return 'geo.product_offers';
    }

    public function weight(): int
    {
        return 3;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $products = 0;
        /** @var list<Finding> $out */
        $out = [];
        foreach (JsonLdNodes::parse($doc->jsonLd())['valid'] as $node) {
            if (!in_array('Product', JsonLdNodes::types($node), true)) {
                continue;
            }
            ++$products;
            if (!self::has($node, 'offers') && !self::has($node, 'review') && !self::has($node, 'aggregateRating')) {
                $name = isset($node['name']) && is_string($node['name']) ? trim($node['name']) : '';
                $out[] = $this->finding(Severity::Error, 'error', [], $name !== '' ? $name : null);
            }
        }
        if ($products === 0) {
            return [$this->finding(Severity::Na, 'na')];
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }

    /** @param array<string, mixed> $node */
    private static function has(array $node, string $key): bool
    {
        return isset($node[$key]) && $node[$key] !== [] && $node[$key] !== '';
    }
}
