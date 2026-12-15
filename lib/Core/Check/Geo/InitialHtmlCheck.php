<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\Check\Readability\ReadabilityText;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** KI-Crawler führen meist kein JavaScript aus: Der Inhalt muss im ausgelieferten HTML stehen. */
final class InitialHtmlCheck extends GeoCheck
{
    private const MIN_WORDS = 50;
    private const NOSCRIPT_WORDS = 20;
    private const MOUNT_WORDS = 5;
    private const BODY_WORDS = 300;

    public function id(): string
    {
        return 'geo.initial_html';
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
        // Nur Belege für Skript-Abhängigkeit zählen. Eine kurze Seite mit Skripten ist noch kein Befund.
        $body = $doc->body();
        $noscript = $doc->noscriptWords($body);
        if ($noscript >= self::NOSCRIPT_WORDS) {
            return [$this->finding(Severity::Warning, 'noscript', ['words' => $noscript])];
        }
        if ($doc->mountContainerWords(self::MOUNT_WORDS) !== []) {
            return [$this->finding(Severity::Warning, 'mount')];
        }
        $words = ReadabilityText::wordCount($doc->text($main->element));
        $bodyWords = ReadabilityText::wordCount($doc->textWithout($body, ['header', 'nav', 'footer', 'aside', 'dialog', '[uk-offcanvas]', '[data-uk-offcanvas]', '[role=dialog]']));
        if ($words < self::MIN_WORDS && $bodyWords > self::BODY_WORDS) {
            return [$this->finding(Severity::Warning, 'warning', ['words' => $words, 'min' => self::MIN_WORDS])];
        }

        return [$this->finding(Severity::Ok, 'ok')];
    }
}
