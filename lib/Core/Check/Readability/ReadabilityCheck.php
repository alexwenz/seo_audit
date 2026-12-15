<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Readability;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/**
 * Basis der Lesbarkeitsprüfungen: Sprache und leerer Text liefern Na. Lesbarkeit gibt nur Gelb,
 * nie Rot; alle Prüfungen sind unabhängig vom Onlinestatus.
 */
abstract class ReadabilityCheck extends AbstractCheck
{
    public function group(): Group
    {
        return Group::Readability;
    }

    final public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if (!ReadabilityText::supports($c->language)) {
            return [new Finding($this->id(), Severity::Na, 'seo_audit_na_language')];
        }
        if (ReadabilityText::wordCount($doc->text($main->element)) === 0) {
            return [new Finding($this->id(), Severity::Na, 'seo_audit_na_no_text')];
        }

        return $this->evaluate($doc, $main, $c);
    }

    /** @return non-empty-list<Finding> */
    abstract protected function evaluate(Document $doc, MainArea $main, CheckContext $c): array;

    protected static function percent(int $part, int $total): float
    {
        return $total === 0 ? 0.0 : $part / $total * 100;
    }
}
