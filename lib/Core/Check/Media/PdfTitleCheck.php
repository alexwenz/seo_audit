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
use SeoAudit\Core\Pdf\PdfInfo;
use SeoAudit\Core\Severity;

/** Hinweis (Gewicht 0): verlinkte Medienpool-PDF ohne Titel in den Dokumenteigenschaften. */
final class PdfTitleCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'media.pdf_title';
    }

    public function group(): Group
    {
        return Group::Media;
    }

    public function weight(): int
    {
        return 0;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if ($c->pdfs === null) {
            return [$this->finding(Severity::Na, 'none')];
        }
        $out = [];
        $checked = 0;
        $seen = [];
        foreach ($doc->links($main->element) as $l) {
            $path = parse_url($l->href, PHP_URL_PATH);
            if (!is_string($path) || strtolower(substr($path, -4)) !== '.pdf') {
                continue;
            }
            $file = $c->media->resolve($l->href)?->fileName ?? rawurldecode(basename($path));
            if (isset($seen[$file])) {
                continue;
            }
            $seen[$file] = true;
            $info = $c->pdfs->info($l->href);
            if ($info === null) {
                continue;
            }
            $checked++;
            $target = FixTarget::media($file);
            if ($info->status !== PdfInfo::OK) {
                $out[] = $this->finding(Severity::Info, 'unchecked_' . $info->status, ['file' => $file], $file, $target, slice: $l->slice);
            } elseif ($info->title === null) {
                $out[] = $this->finding(Severity::Info, 'missing', ['file' => $file], $file, $target, slice: $l->slice);
            } elseif (self::isToolArtifact($info->title, $file)) {
                $out[] = $this->finding(Severity::Info, 'artifact', ['title' => $info->title, 'file' => $file], $file, $target, slice: $l->slice);
            }
        }
        if ($checked === 0) {
            return [$this->finding(Severity::Na, 'none')];
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }

    /** Titel, den ein Layout- oder Office-Programm aus dem Dateinamen gemacht hat. */
    public static function isToolArtifact(string $title, string $file): bool
    {
        $t = trim($title);
        if (preg_match('~\.(?:indd|docx?|pptx?|qxd|ai|psd|pdf)$~i', $t) === 1
            || preg_match('~^Microsoft (?:Word|PowerPoint) - ~i', $t) === 1) {
            return true;
        }
        $name = strtolower($file);
        $bare = strtolower((string) preg_replace('~\.pdf$~i', '', $file));

        return strtolower($t) === $name || strtolower($t) === $bare;
    }
}
