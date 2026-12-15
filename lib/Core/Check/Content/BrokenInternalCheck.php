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

/** Ein Finding je Link; Locator = Adresse. Fall offline: Ziel ist offline, missing: Ziel existiert nicht. */
final class BrokenInternalCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'content.broken_internal';
    }

    public function group(): Group
    {
        return Group::Content;
    }

    public function weight(): int
    {
        return 4;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $out = [];
        foreach ($doc->links($main->element) as $l) {
            $kind = $c->links->resolve($l->href)->kind;
            if ($kind === LinkKind::InternalOffline || $kind === LinkKind::InternalMissing) {
                $case = $kind === LinkKind::InternalOffline ? 'offline' : 'missing';
                $out[] = $this->finding(Severity::Error, $case, ['text' => $l->text !== '' ? $l->text : $l->href], $l->href, FixTarget::CONTENT, $l->context, slice: $l->slice);
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }
}
