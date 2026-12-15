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

final class RestrictedExposedCheck implements CheckInterface
{
    public function id(): string
    {
        return 'index.restricted_exposed';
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
        if (!$c->restricted) {
            return [new Finding($this->id(), Severity::Na, 'seo_audit_index_restricted_exposed_na')];
        }
        if ($c->inSitemap === true) {
            return [new Finding($this->id(), Severity::Warning, 'seo_audit_index_restricted_exposed_sitemap', [], null, FixTarget::SEO_META)];
        }
        if (!RobotsCheck::isNoindex($doc->robots())) {
            return [new Finding($this->id(), Severity::Warning, 'seo_audit_index_restricted_exposed_indexable', [], null, FixTarget::SEO_META)];
        }

        return [new Finding($this->id(), Severity::Ok, 'seo_audit_index_restricted_exposed_ok')];
    }
}
