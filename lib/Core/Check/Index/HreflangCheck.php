<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Index;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\LanguageTag;

final class HreflangCheck implements CheckInterface
{
    public function id(): string
    {
        return 'index.hreflang';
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
        return false;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if (count($c->expectedHreflangs) <= 1) {
            return [new Finding($this->id(), Severity::Na, 'seo_audit_index_hreflang_na')];
        }
        $present = [];
        foreach (array_keys($doc->hreflangs()) as $code) {
            $present[LanguageTag::primary($code)] = true;
        }
        $missing = [];
        foreach ($c->expectedHreflangs as $code) {
            if (!isset($present[LanguageTag::primary($code)])) {
                $missing[] = $code;
            }
        }
        if ($missing !== []) {
            return [new Finding($this->id(), Severity::Warning, 'seo_audit_index_hreflang_missing', ['languages' => implode(', ', $missing)], implode(', ', $missing))];
        }

        return [new Finding($this->id(), Severity::Ok, 'seo_audit_index_hreflang_ok')];
    }
}
