<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Content;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\Tokenizer;

final class WordCountCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'content.word_count';
    }

    public function group(): Group
    {
        return Group::Content;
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
        $words = count(Tokenizer::words($doc->text($main->element)));
        $min = $c->thresholds->minWords;
        if ($words < $min) {
            return [$this->finding(Severity::Warning, 'low', ['words' => $words, 'min' => $min], null, FixTarget::CONTENT)];
        }

        return [$this->finding(Severity::Ok, 'ok', ['words' => $words])];
    }
}
