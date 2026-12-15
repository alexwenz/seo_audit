<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;

interface CheckInterface
{
    public function id(): string;

    public function group(): Group;

    public function weight(): int;

    /** True if the result depends on the article being online (e.g. fetched page, sitemap). */
    public function statusDependent(CheckContext $c): bool;

    /**
     * A check always returns at least one finding, on success one with Severity::Ok.
     *
     * @return non-empty-list<Finding>
     */
    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array;
}
