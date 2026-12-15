<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Readability;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\Severity;

/** Je Textstrecke ohne H2 bis H6 über dem Grenzwert ein Finding; die H1 trennt keine Strecke. */
final class SubheadingDistributionCheck extends ReadabilityCheck
{
    /** Marker für „vor der ersten Überschrift“; die Oberfläche übersetzt ihn. */
    public const START_LOCATOR = '@start';

    public function id(): string
    {
        return 'readability.subheadings';
    }

    public function weight(): int
    {
        return 2;
    }

    protected function evaluate(Document $doc, MainArea $main, CheckContext $c): array
    {
        $max = $c->thresholds->subheadingMaxWords;
        /** @var list<Finding> $out */
        $out = [];
        $words = 0;
        $before = self::START_LOCATOR;
        $beforeSlice = null;
        $flush = function () use (&$out, &$words, &$before, &$beforeSlice, $max): void {
            if ($words > $max) {
                $out[] = $this->finding(Severity::Warning, 'warning', ['words' => $words, 'max' => $max], $before, FixTarget::CONTENT, slice: $beforeSlice);
            }
            $words = 0;
        };
        foreach ($doc->blocks($main->element) as $block) {
            if (preg_match('/^h([1-6])$/', $block['tag'], $m) === 1) {
                if ((int) $m[1] >= 2) {
                    $flush();
                }
                if ($block['text'] !== '') {
                    $before = ReadabilityText::excerpt($block['text']);
                    $beforeSlice = $block['slice'];
                }
                continue;
            }
            $words += ReadabilityText::wordCount($block['text']);
        }
        $flush();

        return $out === [] ? [$this->finding(Severity::Ok, 'ok', ['max' => $max])] : $out;
    }
}
