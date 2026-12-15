<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Nur ein Hinweis: ein sichtbares oder maschinenlesbares Stand-Datum hilft KI-Suchen bei der Einordnung. */
final class DateCheck extends GeoCheck
{
    private const MONTH = '(?:Jan(?:uar|uary)?|Feb(?:ruar|ruary)?|Mär(?:z)?|Mar(?:ch)?|Apr(?:il)?|Mai|May|Juni?|July?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Okt(?:ober)?|Oct(?:ober)?|Nov(?:ember)?|Dez(?:ember)?|Dec(?:ember)?)\.?';
    private const LABEL = '(?:Stand|[Aa]ktualisiert|[Ll]ast [Uu]pdated)\b:?\s*';

    /** Datumsform direkt hinter „Stand" und Verwandten, höchstens zwei Füllwörter ohne Ziffern dazwischen. */
    private static function pattern(): string
    {
        $m = self::MONTH;
        $date = '(?:\d{1,2}\.\s?\d{1,2}\.\s?(?:\d{4}|\d{2})\b'
            . '|\d{1,2}\.\s?' . $m . '\s+\d{4}'
            . '|' . $m . '\s+\d{1,2},?\s+\d{4}'
            . '|' . $m . '\s+\d{4}'
            . '|\d{1,2}\/\d{4}'
            . '|\d{4}-\d{2}(?:-\d{2})?)';

        return '/' . self::LABEL . '(?:[^\s\d]+\s+){0,2}' . $date . '/u';
    }
    public function id(): string
    {
        return 'geo.date';
    }

    public function weight(): int
    {
        return 0;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $found = $doc->timeDatetimes($main->element) !== [];
        if (!$found) {
            foreach (JsonLdNodes::parse($doc->jsonLd())['valid'] as $node) {
                if (!empty($node['dateModified']) || !empty($node['datePublished'])) {
                    $found = true;
                    break;
                }
            }
        }
        if (!$found) {
            $found = preg_match(self::pattern(), $doc->text($doc->body())) === 1;
        }

        return [$this->finding(Severity::Info, $found ? 'found' : 'missing')];
    }
}
