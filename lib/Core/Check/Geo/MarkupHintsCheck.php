<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\Check\StructuredTypes;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/**
 * Nur Hinweise: Zeigt die Seite Anzeichen für einen Schema-Typ, den nur die Redaktion beurteilen kann
 * (Kontakt, FAQ, Datum, Preis), und fehlt er in den strukturierten Daten, steht ein Hinweis da. Kostet nie Punkte.
 */
final class MarkupHintsCheck extends GeoCheck
{
    private const MONTH = '(?:Jan(?:uar|uary)?|Feb(?:ruar|ruary)?|Mär(?:z)?|Mar(?:ch)?|Apr(?:il)?|Mai|May|Juni?|July?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Okt(?:ober)?|Oct(?:ober)?|Nov(?:ember)?|Dez(?:ember)?|Dec(?:ember)?)\.?';
    private const NUMBER = '\d+(?:[.,]\d{3})*(?:[.,]\d{1,2})?';

    public function id(): string
    {
        return 'geo.markup_hints';
    }

    public function weight(): int
    {
        return 0;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $present = StructuredTypes::present($doc);
        $hints = [];
        if ($this->hasContactSign($doc, $main) && !StructuredTypes::has($present, ['*Organization', '*Business', 'ContactPoint', 'PostalAddress', 'Person'])) {
            $hints[] = 'contact';
        }
        if ($this->hasFaqSign($doc, $main) && !StructuredTypes::has($present, ['FAQPage', 'QAPage'])) {
            $hints[] = 'faq';
        }
        if ($this->hasDateSign($doc, $main) && !StructuredTypes::has($present, ['Article', 'NewsArticle', 'BlogPosting', 'ScholarlyArticle', 'Event', '*Event'])) {
            $hints[] = 'date';
        }
        if ($this->hasPriceSign($doc, $main) && !StructuredTypes::has($present, ['Product', 'Offer'])) {
            $hints[] = 'price';
        }
        if ($hints === []) {
            return [$this->finding(Severity::Na, 'none')];
        }

        return array_map(fn (string $hint) => $this->finding(Severity::Info, $hint), $hints);
    }

    private function hasContactSign(Document $doc, MainArea $main): bool
    {
        foreach ($doc->elements($main->element, 'a') as $a) {
            if (preg_match('/^\s*(?:tel|mailto):/i', $a->getAttribute('href')) === 1 && !$doc->isHidden($a)) {
                return true;
            }
        }
        foreach ($doc->elements($main->element, 'address') as $address) {
            if (!$doc->isHidden($address)) {
                return true;
            }
        }

        return false;
    }

    private function hasFaqSign(Document $doc, MainArea $main): bool
    {
        $questions = 0;
        foreach ($doc->headings($main->element) as $heading) {
            if ($heading->level >= 2 && str_ends_with(trim($heading->text), '?')) {
                $questions++;
            }
        }

        return $questions >= 2;
    }

    private function hasDateSign(Document $doc, MainArea $main): bool
    {
        if ($doc->timeDatetimes($main->element) !== []) {
            return true;
        }
        $pattern = '/\b\d{1,2}\.\s?\d{1,2}\.\s?\d{4}\b|\b\d{1,2}\.\s?' . self::MONTH . '\s+\d{4}/u';

        return preg_match($pattern, $doc->text($main->element)) === 1;
    }

    private function hasPriceSign(Document $doc, MainArea $main): bool
    {
        $n = self::NUMBER;
        $pattern = '/(?<![\d.,])' . $n . '[\s\x{00A0}]*(?:€|EUR\b)|(?:€|\bEUR)[\s\x{00A0}]*' . $n . '/u';

        return preg_match($pattern, $doc->text($main->element)) === 1;
    }
}
