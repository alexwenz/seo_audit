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

final class H1Check extends AbstractCheck
{
    private const MIN_CHARS = 20;

    public function id(): string
    {
        return 'content.h1';
    }

    public function group(): Group
    {
        return Group::Content;
    }

    public function weight(): int
    {
        return 5;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $h1 = [];
        $slices = [];
        // Heroes mit der H1 liegen oft außerhalb von <main>: die ganze Seite zählen.
        foreach ($doc->headings($doc->body()) as $h) {
            if ($h->level === 1) {
                $h1[] = $h->text;
                $slices[] = $h->slice;
            }
        }
        if ($h1 === []) {
            return [$this->finding(Severity::Blocker, 'missing', [], null, FixTarget::CONTENT)];
        }
        if (count($h1) > 1) {
            return [$this->finding(Severity::Error, 'multiple', ['count' => count($h1)], implode(' | ', $h1), FixTarget::CONTENT)];
        }
        $text = $h1[0];
        if (count(Tokenizer::words($text)) <= 1) {
            return [$this->finding(Severity::Warning, 'single_word', [], $text, FixTarget::CONTENT, slice: $slices[0])];
        }
        if (mb_strlen($text) < self::MIN_CHARS) {
            return [$this->finding(Severity::Warning, 'short', ['chars' => mb_strlen($text), 'min' => self::MIN_CHARS], $text, FixTarget::CONTENT, slice: $slices[0])];
        }

        return [$this->finding(Severity::Ok, 'ok', [], $text)];
    }
}
