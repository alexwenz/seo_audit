<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Readability;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\Syllables;
use SeoAudit\Core\Text\Tokenizer;

/** Lesbarkeitswert nach Amstad (DE) bzw. Flesch (EN). Immer Info, fließt nicht in die Ampel ein. */
final class ReadingEaseCheck extends ReadabilityCheck
{
    public function id(): string
    {
        return 'readability.reading_ease';
    }

    public function weight(): int
    {
        return 0;
    }

    protected function evaluate(Document $doc, MainArea $main, CheckContext $c): array
    {
        $sentences = 0;
        $words = 0;
        $syllables = 0;
        foreach (ReadabilityText::sentences($doc, $main, $c->language) as $sentence) {
            $tokens = Tokenizer::words($sentence);
            if ($tokens === []) {
                continue;
            }
            $sentences++;
            $words += count($tokens);
            foreach ($tokens as $token) {
                $syllables += Syllables::count($token, $c->language);
            }
        }
        if ($sentences === 0) {
            return [$this->finding(Severity::Na, 'na')];
        }
        $asl = $words / $sentences;
        $asw = $syllables / $words;
        $score = strtolower(substr($c->language, 0, 2)) === 'de'
            ? 180 - $asl - 58.5 * $asw
            : 206.835 - 1.015 * $asl - 84.6 * $asw;
        $score = round(max(0.0, min(100.0, $score)), 1);
        $level = match (true) {
            $score >= 80 => 'very_easy',
            $score >= 60 => 'easy',
            $score >= 50 => 'medium',
            $score >= 30 => 'hard',
            default => 'very_hard',
        };

        return [$this->finding(Severity::Info, $level, ['score' => number_format($score, 1, '.', '')])];
    }
}
