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

final class SitemapCheck implements CheckInterface
{
    public function id(): string
    {
        return 'index.sitemap';
    }

    public function group(): Group
    {
        return Group::Index;
    }

    public function weight(): int
    {
        return 1;
    }

    public function statusDependent(CheckContext $c): bool
    {
        return true;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if ($c->inSitemap === null) {
            return [new Finding($this->id(), Severity::Info, 'seo_audit_index_sitemap_unknown')];
        }
        if ($c->inSitemap === false && !RobotsCheck::isNoindex($doc->robots())) {
            return [new Finding($this->id(), Severity::Warning, 'seo_audit_index_sitemap_missing', [], null, FixTarget::SEO_META)];
        }

        return [new Finding($this->id(), Severity::Ok, 'seo_audit_index_sitemap_ok')];
    }
}
