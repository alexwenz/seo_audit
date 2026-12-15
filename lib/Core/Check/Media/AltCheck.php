<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Media;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Ein Finding je Bild mit Mangel; Locator = Dateiname, sonst src. */
final class AltCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'media.alt';
    }

    public function group(): Group
    {
        return Group::Media;
    }

    public function weight(): int
    {
        return 4;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $images = $doc->images($main->element);
        if ($images === []) {
            return [$this->finding(Severity::Na, 'none')];
        }
        $out = [];
        foreach ($images as $img) {
            if ($img->ariaHidden) {
                // Für Screenreader nicht vorhanden: braucht keinen Alternativtext.
                continue;
            }
            $info = $c->media->resolve($img->src);
            $locator = $info?->fileName ?? $img->src;
            $fix = $info !== null ? FixTarget::media($info->fileName) : FixTarget::CONTENT;
            $params = ['file' => $locator];
            $blank = $img->alt === null || trim($img->alt) === '';
            if ($blank && $info === null) {
                // Bild kommt nicht aus dem Medienpool: Template oder Modul setzt es.
                if ($img->alt === null) {
                    $out[] = $this->finding(Severity::Error, 'missing_template', $params, $locator, $fix, $img->context, slice: $img->slice);
                    continue;
                }
            } elseif ($blank && $info->decorative !== true && trim($info->alt) !== '') {
                // Im Medienpool gepflegt, aber nicht ausgegeben: Template oder Modul.
                $out[] = $this->finding(Severity::Error, 'not_output', $params, $locator, FixTarget::CONTENT, $img->context, slice: $img->slice);
                continue;
            }
            if ($img->alt === null) {
                $out[] = $this->finding(Severity::Error, 'missing', $params, $locator, $fix, $img->context, slice: $img->slice);
            } elseif ($img->alt === '' || trim($img->alt) === '') {
                $decorative = $info?->decorative;
                if ($decorative === true) {
                    continue;
                }
                $out[] = $decorative === false
                    ? $this->finding(Severity::Error, 'empty_content', $params, $locator, $fix, $img->context, slice: $img->slice)
                    : $this->finding(Severity::Info, 'empty_unknown', $params, $locator, $fix, $img->context, slice: $img->slice);
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }
}
