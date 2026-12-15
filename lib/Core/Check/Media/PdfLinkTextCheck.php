<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Media;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\Check\Content\FilenameLikeText;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

final class PdfLinkTextCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'media.pdf_link_text';
    }

    public function group(): Group
    {
        return Group::Media;
    }

    public function weight(): int
    {
        return 3;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $pdfs = 0;
        $out = [];
        foreach ($doc->links($main->element) as $l) {
            $path = parse_url($l->href, PHP_URL_PATH);
            if (!is_string($path) || strtolower(substr($path, -4)) !== '.pdf') {
                continue;
            }
            $pdfs++;
            if (FilenameLikeText::matches($l->text)) {
                $info = $c->media->resolve($l->href);
                $out[] = $this->finding(Severity::Error, 'filename', ['text' => $l->text], $l->text, $info !== null ? FixTarget::media($info->fileName) : FixTarget::CONTENT, $l->context, slice: $l->slice);
            }
        }
        if ($pdfs === 0) {
            return [$this->finding(Severity::Na, 'none')];
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }
}
