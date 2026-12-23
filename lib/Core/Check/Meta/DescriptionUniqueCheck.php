<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Meta;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\OtherPages;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Params der Meldungen duplicate und offline: count. Locator und pages: die anderen Seiten. */
final class DescriptionUniqueCheck implements CheckInterface
{
    public function id(): string
    {
        return 'meta.description_unique';
    }

    public function group(): Group
    {
        return Group::Meta;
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
        $text = $doc->meta('description');
        if ($text === null || $text === '') {
            return [new Finding($this->id(), Severity::Na, 'seo_audit_meta_description_unique_na')];
        }
        $others = $c->site->pagesWithDescription($text);
        if ($others === []) {
            return [new Finding($this->id(), Severity::Ok, 'seo_audit_meta_description_unique_ok')];
        }
        $params = ['count' => count($others)];
        $names = OtherPages::names($others);
        $keys = OtherPages::keys($others);
        if ($c->offline) {
            // Nicht öffentlich, also noch keine Konkurrenz: Das Ok hält das Gewicht in der Rechnung, der Hinweis nennt die andere Seite.
            return [
                new Finding($this->id(), Severity::Ok, 'seo_audit_meta_description_unique_ok_offline'),
                new Finding($this->id(), Severity::Info, 'seo_audit_meta_description_unique_offline', $params, $names, pages: $keys),
            ];
        }

        return [new Finding($this->id(), Severity::Warning, 'seo_audit_meta_description_unique_duplicate', $params, $names, FixTarget::SEO_META, pages: $keys)];
    }
}
