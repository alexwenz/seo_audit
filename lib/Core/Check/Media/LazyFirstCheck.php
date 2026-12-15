<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Media;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Template-Thema, daher kein Fix-Ziel im Redaktionsbereich. */
final class LazyFirstCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'media.lazy_first';
    }

    public function group(): Group
    {
        return Group::Media;
    }

    public function weight(): int
    {
        return 1;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $images = $doc->images($main->element);
        if ($images === []) {
            return [$this->finding(Severity::Na, 'none')];
        }
        $first = $images[0];
        if ($first->loading !== null && strtolower(trim($first->loading)) === 'lazy') {
            $info = $c->media->resolve($first->src);

            $file = $info?->fileName ?? $first->src;

            return [$this->finding(Severity::Warning, 'lazy', ['file' => $file], $file, slice: $first->slice)];
        }

        return [$this->finding(Severity::Ok, 'ok')];
    }
}
