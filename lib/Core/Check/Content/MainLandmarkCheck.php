<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Content;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

final class MainLandmarkCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'content.main_landmark';
    }

    public function group(): Group
    {
        return Group::Content;
    }

    public function weight(): int
    {
        return 1;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if (!$main->isMain) {
            return [$this->finding(Severity::Warning, 'missing')];
        }

        return [$this->finding(Severity::Ok, 'ok')];
    }
}
