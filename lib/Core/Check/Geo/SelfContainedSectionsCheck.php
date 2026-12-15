<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\Check\Readability\ReadabilityText;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\Tokenizer;

/** KI-Suchen zitieren einzelne Abschnitte: Jeder Abschnitt zwischen zwei H2 sollte für sich verständlich sein. */
final class SelfContainedSectionsCheck extends GeoCheck
{
    private const BACK_REFERENCES = [
        'wie oben', 'wie bereits', 'siehe oben', 'siehe dazu', 'dies', 'dazu',
        'oben genannte', 'as mentioned', 'see above',
    ];

    public function id(): string
    {
        return 'geo.sections';
    }

    public function weight(): int
    {
        return 1;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if ($c->lengthExempt) {
            return [$this->finding(Severity::Na, 'exempt')];
        }
        /** @var list<array{heading: string, slice: ?int, blocks: list<string>, lead: list<string>, leadSlice: ?int}> $sections */
        $sections = [];
        foreach ($doc->blocks($main->element) as $block) {
            if ($block['tag'] === 'h2') {
                $sections[] = ['heading' => $block['text'], 'slice' => $block['slice'], 'blocks' => [], 'lead' => [], 'leadSlice' => null];
            } elseif ($sections !== [] && $block['tag'] !== 'h1') {
                $sections[count($sections) - 1]['blocks'][] = $block['text'];
                if (preg_match('/^h[1-6]$/', $block['tag']) !== 1) {
                    if ($sections[count($sections) - 1]['lead'] === []) {
                        $sections[count($sections) - 1]['leadSlice'] = $block['slice'];
                    }
                    $sections[count($sections) - 1]['lead'][] = $block['text'];
                }
            }
        }
        if ($sections === []) {
            return [$this->finding(Severity::Na, 'na')];
        }

        $min = $c->thresholds->sectionMinWords;
        /** @var list<Finding> $out */
        $out = [];
        foreach ($sections as $section) {
            $text = implode(' ', $section['blocks']);
            $words = ReadabilityText::wordCount($text);
            if ($words > 0 && self::startsWithBackReference(implode(' ', $section['lead']))) {
                $out[] = $this->finding(Severity::Warning, 'backref', [], $section['heading'], FixTarget::CONTENT, slice: $section['leadSlice'] ?? $section['slice']);
            }
            if ($words < $min) {
                $out[] = $this->finding(Severity::Info, 'short', ['words' => $words, 'min' => $min], $section['heading'], slice: $section['slice']);
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }

    private static function startsWithBackReference(string $text): bool
    {
        $first = array_slice(Tokenizer::words($text), 0, 6);
        foreach (self::BACK_REFERENCES as $phrase) {
            $tokens = explode(' ', $phrase);
            if (array_slice($first, 0, count($tokens)) === $tokens) {
                return true;
            }
        }

        return false;
    }
}
