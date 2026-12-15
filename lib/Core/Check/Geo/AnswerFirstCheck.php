<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\Check\Readability\ReadabilityText;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\Intro;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Unter der Hauptüberschrift steht ein Absatz in ganzen Sätzen, der die Seite zusammenfasst. */
final class AnswerFirstCheck extends GeoCheck
{
    private const MIN_WORDS = 8;

    public function id(): string
    {
        return 'geo.answer_first';
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if ($c->lengthExempt) {
            return [$this->finding(Severity::Na, 'exempt')];
        }
        $candidates = Intro::candidates($doc, $main);
        foreach ($candidates as $candidate) {
            $paragraph = $candidate['text'];
            if (ReadabilityText::wordCount($paragraph) >= self::MIN_WORDS && preg_match('/[.!?]["”“»«\')\]]*$/u', $paragraph) === 1) {
                return [$this->finding(Severity::Ok, 'ok')];
            }
        }

        // Fundstelle: der erste bewertete Absatz, also der Block, den die Redaktion zur Einleitung ausbauen soll.
        $slice = $candidates[0]['slice'] ?? null;

        return [$this->finding(Severity::Warning, 'warning', ['min' => self::MIN_WORDS], null, FixTarget::CONTENT, slice: $slice)];
    }
}
