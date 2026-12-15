<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Keyword;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\KeywordMatcher;
use SeoAudit\Core\Text\Tokenizer;

/** Dichte = Treffer (KeywordMatcher::count) / Wörter * 100. Params: density, min/max, count, words. */
final class KeywordDensityCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'keyword.density';
    }

    public function group(): Group
    {
        return Group::Keyword;
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $keyword = (string) $c->keyword;
        $words = count(Tokenizer::words($doc->text($main->element)));
        if ($words === 0) {
            return [$this->finding(Severity::Na, 'na')];
        }
        $matcher = new KeywordMatcher($c->language);
        $count = 0;
        foreach ($doc->blockTexts($main->element) as $block) {
            $count += $matcher->count($block, $keyword, $c->synonyms);
        }
        $raw = $count / $words * 100;
        $density = self::fmt($raw);
        $min = self::fmt($c->thresholds->densityMin);
        $max = self::fmt($c->thresholds->densityMax);
        $minRaw = $c->thresholds->densityMin;
        $maxRaw = $c->thresholds->densityMax;
        if ($raw < $minRaw) {
            return [$this->finding(Severity::Warning, 'low', ['density' => $density, 'min' => $min, 'count' => $count, 'keyword' => $keyword], null, FixTarget::CONTENT)];
        }
        if ($raw > $maxRaw) {
            return [$this->finding(Severity::Warning, 'high', ['density' => $density, 'max' => $max, 'count' => $count, 'keyword' => $keyword], null, FixTarget::CONTENT)];
        }

        return [$this->finding(Severity::Ok, 'ok', ['density' => $density])];
    }

    private static function fmt(float $v): string
    {
        return number_format($v, 1, '.', '');
    }
}
