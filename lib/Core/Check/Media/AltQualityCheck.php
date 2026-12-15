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
use SeoAudit\Core\Text\TextNormalizer;

/**
 * Alt = Dateiname oder Alt = Text einer Überschrift bzw. Bildunterschrift im Hauptbereich.
 * Die Überschrift wird nicht nach Dokumentposition gesucht, jede Überschrift des Bereichs zählt.
 */
final class AltQualityCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'media.alt_quality';
    }

    public function group(): Group
    {
        return Group::Media;
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $withAlt = array_values(array_filter(
            $doc->images($main->element),
            static fn ($i): bool => !$i->ariaHidden && $i->alt !== null && trim($i->alt) !== '',
        ));
        if ($withAlt === []) {
            return [$this->finding(Severity::Na, 'none')];
        }
        $texts = [];
        foreach ($doc->headings($main->element) as $h) {
            $texts[] = self::norm($h->text);
        }
        foreach ($doc->figcaptions($main->element) as $cap) {
            $texts[] = self::norm($cap);
        }
        $texts = array_values(array_filter($texts, static fn (string $t): bool => $t !== ''));

        $out = [];
        foreach ($withAlt as $img) {
            $alt = self::norm((string) $img->alt);
            $info = $c->media->resolve($img->src);
            $file = $info?->fileName ?? basename((string) parse_url($img->src, PHP_URL_PATH));
            $fix = $info !== null ? FixTarget::media($info->fileName) : FixTarget::CONTENT;
            $locator = $info?->fileName ?? $img->src;
            $names = [self::norm($file), self::norm(pathinfo($file, PATHINFO_FILENAME))];
            if ($file !== '' && in_array($alt, $names, true)) {
                $out[] = $this->finding(Severity::Warning, 'filename', ['alt' => $img->alt], $locator, $fix, $img->context, slice: $img->slice);
            } elseif (in_array($alt, $texts, true)) {
                $out[] = $this->finding(Severity::Warning, 'repeats_text', ['alt' => $img->alt], $locator, $fix, $img->context, slice: $img->slice);
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(TextNormalizer::clean($s), 'UTF-8');
    }
}
