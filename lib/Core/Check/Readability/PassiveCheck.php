<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Readability;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\PassiveDetector;

final class PassiveCheck extends ReadabilityCheck
{
    public function id(): string
    {
        return 'readability.passive';
    }

    public function weight(): int
    {
        return 2;
    }

    protected function evaluate(Document $doc, MainArea $main, CheckContext $c): array
    {
        $total = 0;
        $passive = 0;
        $example = null;
        $exampleSlice = null;
        foreach (ReadabilityText::sentencesWithSlice($doc, $main, $c->language) as ['text' => $sentence, 'slice' => $slice]) {
            if (ReadabilityText::wordCount($sentence) === 0) {
                continue;
            }
            $total++;
            if (PassiveDetector::isPassive($sentence, $c->language)) {
                $passive++;
                if ($example === null) {
                    $example = $sentence;
                    $exampleSlice = $slice;
                }
            }
        }
        if ($total === 0) {
            return [$this->finding(Severity::Na, 'na')];
        }
        $share = (int) round(self::percent($passive, $total));
        $max = $c->thresholds->passiveSharePct;
        if ($share > $max) {
            return [$this->finding(
                Severity::Warning,
                'warning',
                ['share' => (string) $share, 'max' => $max],
                ReadabilityText::excerpt((string) $example),
                FixTarget::CONTENT,
                slice: $exampleSlice,
            )];
        }

        return [$this->finding(Severity::Ok, 'ok', ['share' => (string) $share])];
    }
}
