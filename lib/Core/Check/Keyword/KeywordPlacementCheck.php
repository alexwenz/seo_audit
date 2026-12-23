<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Keyword;

use InvalidArgumentException;
use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\KeywordMatcher;

/**
 * Prüft, ob das Fokus-Keyword an einem Ort vorkommt. Eine Instanz je Ort.
 * Der Auditor liefert Na, wenn kein Keyword gesetzt ist (auch bei leerem Text).
 */
final class KeywordPlacementCheck extends AbstractCheck
{
    public const LOCATIONS = ['title', 'h1', 'description', 'first_paragraph', 'slug', 'subheading', 'alt'];

    /** @var value-of<self::LOCATIONS> */
    private readonly string $location;

    public function __construct(
        string $location,
        private readonly int $weight,
        private readonly Severity $missing,
    ) {
        if (!in_array($location, self::LOCATIONS, true)) {
            throw new InvalidArgumentException("Unknown keyword location $location");
        }
        $this->location = $location;
    }

    public function id(): string
    {
        return 'keyword.' . $this->location;
    }

    public function group(): Group
    {
        return Group::Keyword;
    }

    public function weight(): int
    {
        return $this->weight;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $matcher = new KeywordMatcher($c->language);
        $found = false;
        $keyword = (string) $c->keyword;
        $synonyms = $c->synonyms;
        foreach ($this->texts($doc, $main, $c) as $text) {
            if ($matcher->contains($text, $keyword, $synonyms)) {
                $found = true;
                break;
            }
            // yrewrite schreibt Umlaute um (ä wird ae): im Slug auch die umgeschriebene Form suchen.
            if ($this->location === 'slug' && $matcher->contains($text, self::transliterate($keyword), array_map(self::transliterate(...), $synonyms))) {
                $found = true;
                break;
            }
        }
        $params = ['keyword' => $c->keyword];
        if ($found) {
            return [$this->finding(Severity::Ok, 'ok', $params)];
        }

        return [$this->finding($this->missing, 'missing', $params, null, $this->fixTarget($doc, $main, $c))];
    }

    private static function transliterate(string $s): string
    {
        return strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ẞ' => 'SS']);
    }

    /** @return list<string> */
    private function texts(Document $doc, MainArea $main, CheckContext $c): array
    {
        $el = $main->element;

        return match ($this->location) {
            'title' => [$doc->title() ?? ''],
            'description' => [$doc->meta('description') ?? ''],
            'slug' => [str_replace('-', ' ', $c->slug)],
            'h1' => array_map(
                static fn ($h): string => $h->text,
                array_values(array_filter($doc->headings($doc->body()), static fn ($h): bool => $h->level === 1)),
            ),
            'subheading' => array_map(
                static fn ($h): string => $h->text,
                array_values(array_filter($doc->headings($el), static fn ($h): bool => $h->level === 2 || $h->level === 3)),
            ),
            'first_paragraph' => array_slice(array_values(array_filter($doc->paragraphs($el), static fn (string $p): bool => $p !== '')), 0, 1),
            'alt' => array_values(array_filter(
                array_map(static fn ($i): string => (string) $i->alt, $doc->images($el)),
                static fn (string $a): bool => $a !== '',
            )),
        };
    }

    private function fixTarget(Document $doc, MainArea $main, CheckContext $c): string
    {
        switch ($this->location) {
            case 'title':
            case 'description':
            case 'slug':
                return FixTarget::SEO_META;
            case 'alt':
                foreach ($doc->images($main->element) as $img) {
                    $info = $c->media->resolve($img->src);
                    if ($info !== null) {
                        return FixTarget::media($info->fileName);
                    }
                }

                return FixTarget::CONTENT;
            default:
                return FixTarget::CONTENT;
        }
    }
}
