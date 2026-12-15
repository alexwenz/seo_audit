<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Readability;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\Severity;

final class LongSentencesCheck extends ReadabilityCheck
{
    public function id(): string
    {
        return 'readability.long_sentences';
    }

    public function weight(): int
    {
        return 3;
    }

    protected function evaluate(Document $doc, MainArea $main, CheckContext $c): array
    {
        $limit = $c->thresholds->longSentenceWords;
        $total = 0;
        $long = 0;
        $example = null;
        $exampleSlice = null;
        foreach (ReadabilityText::sentencesWithSlice($doc, $main, $c->language) as ['text' => $sentence, 'slice' => $slice]) {
            $words = ReadabilityText::wordCount($sentence);
            if ($words === 0) {
                continue;
            }
            $total++;
            if ($words > $limit) {
                $long++;
                if ($example === null) {
                    $example = $sentence;
                    $exampleSlice = $slice;
                }
            }
        }
        if ($total === 0) {
            return [$this->finding(Severity::Na, 'na')];
        }
        $share = (int) round(self::percent($long, $total));
        $max = $c->thresholds->longSentenceSharePct;
        if ($share > $max) {
            return [$this->finding(
                Severity::Warning,
                'warning',
                ['share' => (string) $share, 'words' => $limit, 'max' => $max],
                ReadabilityText::excerpt((string) $example),
                FixTarget::CONTENT,
                slice: $exampleSlice,
            )];
        }

        return [$this->finding(Severity::Ok, 'ok', ['words' => $limit])];
    }
}
