<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Content;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\Heading;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Je Sprung ein Finding; Locator "H2 Text → H4 Text". */
final class HeadingOrderCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'content.heading_order';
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
        $headings = $doc->headings($main->element);
        if ($headings === []) {
            return [$this->finding(Severity::Na, 'none')];
        }
        $out = [];
        $outline = null;
        if ($headings[0]->level !== 1) {
            $out[] = $this->finding(Severity::Warning, 'first', ['level' => $headings[0]->level], 'H' . $headings[0]->level . ' ' . $headings[0]->text, FixTarget::CONTENT, slice: $headings[0]->slice);
        }
        for ($i = 1, $n = count($headings); $i < $n; $i++) {
            $prev = $headings[$i - 1];
            $cur = $headings[$i];
            if ($cur->level > $prev->level + 1) {
                $outline ??= self::outline($headings);
                $out[] = $this->finding(
                    Severity::Warning,
                    'jump',
                    ['from' => $prev->level, 'max' => $prev->level + 1],
                    'H' . $prev->level . ' ' . $prev->text . ' → H' . $cur->level . ' ' . $cur->text,
                    FixTarget::CONTENT,
                    slice: $cur->slice,
                    outline: $outline,
                );
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }

    /**
     * Alle Überschriften des Hauptbereichs in Reihenfolge, Text auf 80 Zeichen gekürzt; jump bei jeder, die eine Ebene überspringt.
     *
     * @param list<Heading> $headings
     * @return list<array{level: int, text: string, jump: bool}>
     */
    private static function outline(array $headings): array
    {
        $outline = [];
        foreach ($headings as $i => $h) {
            $text = mb_strlen($h->text) > 80 ? rtrim(mb_substr($h->text, 0, 80)) . '…' : $h->text;
            $outline[] = ['level' => $h->level, 'text' => $text, 'jump' => $i > 0 && $h->level > $headings[$i - 1]->level + 1];
        }

        return $outline;
    }
}
