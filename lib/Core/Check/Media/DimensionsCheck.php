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
final class DimensionsCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'media.dimensions';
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
        $out = [];
        foreach ($images as $img) {
            if (trim((string) $img->width) === '' || trim((string) $img->height) === '') {
                $info = $c->media->resolve($img->src);
                $file = $info?->fileName ?? $img->src;
                $out[] = $this->finding(Severity::Info, 'missing', ['file' => $file], $file, null, $img->context, slice: $img->slice);
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }
}
