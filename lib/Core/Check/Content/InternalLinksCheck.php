<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Content;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\LinkKind;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

final class InternalLinksCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'content.internal_links';
    }

    public function group(): Group
    {
        return Group::Content;
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        foreach ($doc->links($main->element) as $l) {
            if ($c->links->resolve($l->href)->kind === LinkKind::InternalOnline) {
                return [$this->finding(Severity::Ok, 'ok')];
            }
        }

        return [$this->finding(Severity::Warning, 'none', [], null, FixTarget::CONTENT)];
    }
}
