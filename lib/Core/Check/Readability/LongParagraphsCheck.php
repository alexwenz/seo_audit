<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Readability;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\Severity;

final class LongParagraphsCheck extends ReadabilityCheck
{
    public function id(): string
    {
        return 'readability.long_paragraphs';
    }

    public function weight(): int
    {
        return 2;
    }

    protected function evaluate(Document $doc, MainArea $main, CheckContext $c): array
    {
        $max = $c->thresholds->paragraphMaxWords;
        $out = [];
        foreach ($doc->blocks($main->element) as $block) {
            if (!in_array($block['tag'], ReadabilityText::FLOW_TAGS, true)) {
                continue;
            }
            $words = ReadabilityText::wordCount($block['text']);
            if ($words > $max) {
                $out[] = $this->finding(Severity::Warning, 'warning', ['words' => $words, 'max' => $max], ReadabilityText::excerpt($block['text']), FixTarget::CONTENT, slice: $block['slice']);
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok', ['max' => $max])] : $out;
    }
}
