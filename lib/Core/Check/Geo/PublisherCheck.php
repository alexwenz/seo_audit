<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Auf der Startseite sollte der Betreiber als Organisation ausgezeichnet sein. */
final class PublisherCheck extends GeoCheck
{
    /** Typen, die weder auf „Organization“ noch auf „Business“ enden, aber einen Betreiber auszeichnen. */
    private const ORGANIZATIONS = [
        'Corporation', 'NGO', 'Pharmacy', 'Hospital', 'Store', 'Restaurant', 'Hotel', 'Physician',
        'Dentist', 'School', 'Library', 'Museum', 'Airline', 'Consortium',
        'MedicalClinic', 'Optician',
    ];

    public function id(): string
    {
        return 'geo.publisher';
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if (!$c->isStartPage) {
            return [$this->finding(Severity::Na, 'na')];
        }
        $parsed = JsonLdNodes::parse($doc->jsonLd());
        if ($parsed['invalid'] !== []) {
            // Der ungültige Block ist schon als Blocker gemeldet.
            return [$this->finding(Severity::Na, 'invalid_block')];
        }
        foreach ($parsed['valid'] as $node) {
            if (self::isOrganization(JsonLdNodes::types($node)) || !empty($node['publisher'])) {
                return [$this->finding(Severity::Ok, 'ok')];
            }
        }

        return [$this->finding(Severity::Warning, 'warning', [])];
    }

    /** @param list<string> $types */
    private static function isOrganization(array $types): bool
    {
        foreach ($types as $type) {
            if (in_array($type, self::ORGANIZATIONS, true) || str_ends_with($type, 'Organization') || str_ends_with($type, 'Business')) {
                return true;
            }
        }

        return false;
    }
}
