<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Content;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Überschriften und Linktexte, die wie Dateinamen aussehen. Locator = Text. */
final class FilenameTextCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'content.filename_text';
    }

    public function group(): Group
    {
        return Group::Content;
    }

    public function weight(): int
    {
        return 3;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        /** @var list<Finding> $out */
        $out = [];
        foreach ($doc->headings($main->element) as $h) {
            if (FilenameLikeText::matches($h->text)) {
                $out[] = $this->finding(Severity::Error, 'heading', [], $h->text, FixTarget::CONTENT, slice: $h->slice);
            }
        }
        foreach ($doc->links($main->element) as $l) {
            if (FilenameLikeText::matches($l->text)) {
                $info = $c->media->resolve($l->href);
                $out[] = $this->finding(Severity::Error, 'link', [], $l->text, $info !== null ? FixTarget::media($info->fileName) : FixTarget::CONTENT, $l->context, slice: $l->slice);
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }
}
