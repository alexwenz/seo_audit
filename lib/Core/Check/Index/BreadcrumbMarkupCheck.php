<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Index;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\Check\Geo\JsonLdNodes;
use SeoAudit\Core\Check\StructuredTypes;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Ein sichtbarer Navigationspfad braucht die Auszeichnung „BreadcrumbList“ (JSON-LD oder Microdata). */
final class BreadcrumbMarkupCheck extends AbstractCheck
{
    private const PATTERN = '/breadcrumb|brotkrum|navigationspfad|pfadnavigation|sie sind hier|you are here/i';

    public function id(): string
    {
        return 'index.breadcrumb_markup';
    }

    public function group(): Group
    {
        return Group::Index;
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if ($c->isStartPage || !self::hasVisibleBreadcrumb($doc)) {
            return [$this->finding(Severity::Na, 'na')];
        }
        if (StructuredTypes::has(StructuredTypes::present($doc), ['BreadcrumbList'])) {
            return [$this->finding(Severity::Ok, 'ok')];
        }

        if (JsonLdNodes::parse($doc->jsonLd())['invalid'] !== []) {
            // Der ungültige Block ist schon als Blocker gemeldet.
            return [$this->finding(Severity::Na, 'invalid_block')];
        }

        return [$this->finding(Severity::Warning, 'warning')];
    }

    private static function hasVisibleBreadcrumb(Document $doc): bool
    {
        foreach (['nav', 'ol', 'ul'] as $tag) {
            foreach ($doc->elements($doc->body(), $tag) as $el) {
                $label = $el->getAttribute('aria-label') . ' ' . $el->getAttribute('class') . ' ' . $el->getAttribute('id');
                if (preg_match(self::PATTERN, $label) === 1
                    && !$doc->isHidden($el)
                    && $doc->elements($el, 'a') !== []) {
                    return true;
                }
            }
        }

        return false;
    }
}
