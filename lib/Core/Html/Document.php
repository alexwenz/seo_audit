<?php

declare(strict_types=1);

namespace SeoAudit\Core\Html;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Masterminds\HTML5;
use SeoAudit\Core\Text\TextNormalizer;

/**
 * Geparstes HTML5-Dokument (Masterminds\HTML5, kein Regex auf HTML).
 */
final class Document
{
    private const BLOCK = [
        'address', 'article', 'aside', 'blockquote', 'dd', 'details', 'div', 'dl', 'dt', 'fieldset',
        'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr',
        'li', 'main', 'nav', 'ol', 'p', 'pre', 'section', 'table', 'tbody', 'td', 'tfoot', 'th',
        'thead', 'tr', 'ul', 'br', 'summary', 'option', 'select', 'textarea', 'button', 'caption',
    ];
    private const SKIP = ['script', 'style', 'noscript', 'template', 'svg'];

    /** @var ?\SplObjectStorage<DOMElement, array{links: list<Link>, images: list<Image>}> */
    private ?\SplObjectStorage $scanCache = null;

    /** @var ?\SplObjectStorage<DOMNode, ?int> Element => Slice-ID, einmal je Dokument aufgebaut */
    private ?\SplObjectStorage $sliceMap = null;

    private function __construct(private readonly DOMDocument $dom)
    {
    }

    public static function fromHtml(string $html): self
    {
        $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8');
        $parser = new HTML5(['disable_html_ns' => true, 'encoding' => 'UTF-8']);

        $dom = $parser->loadHTML($html);
        if ($dom->getElementsByTagName('body')->length === 0) {
            // Fragment ohne body oder leere Antwort: body ergänzen, damit main() immer ein body liefert.
            $root = $dom->documentElement;
            if ($root === null) {
                $dom = $parser->loadHTML('<!DOCTYPE html><html><head></head><body></body></html>');
            } else {
                $body = $dom->createElement('body');
                $move = [];
                foreach ($root->childNodes as $child) {
                    if (!($child instanceof DOMElement && strtolower($child->localName ?? '') === 'head')) {
                        $move[] = $child;
                    }
                }
                foreach ($move as $child) {
                    $body->appendChild($child);
                }
                $root->appendChild($body);
            }
        }

        return new self($dom);
    }

    public function title(): ?string
    {
        foreach ($this->dom->getElementsByTagName('title') as $el) {
            // SVG-<title> (Tooltip eines Icons) ist kein Seitentitel.
            if ($el->parentNode instanceof DOMElement && strtolower($el->parentNode->localName ?? '') !== 'head') {
                continue;
            }

            return TextNormalizer::clean($el->textContent);
        }

        return null;
    }

    public function meta(string $name): ?string
    {
        return $this->metaBy('name', $name);
    }

    public function property(string $p): ?string
    {
        return $this->metaBy('property', $p);
    }

    public function canonical(): ?string
    {
        foreach ($this->dom->getElementsByTagName('link') as $el) {
            if (in_array('canonical', $this->relTokens($el), true) && $el->hasAttribute('href')) {
                return trim($el->getAttribute('href'));
            }
        }

        return null;
    }

    public function htmlLang(): ?string
    {
        $root = $this->dom->documentElement;
        if ($root === null || !$root->hasAttribute('lang')) {
            return null;
        }

        return trim($root->getAttribute('lang'));
    }

    public function robots(): ?string
    {
        return $this->meta('robots');
    }

    /** @return array<string,string> hreflang => href */
    public function hreflangs(): array
    {
        $out = [];
        foreach ($this->dom->getElementsByTagName('link') as $el) {
            if (in_array('alternate', $this->relTokens($el), true)
                && $el->hasAttribute('hreflang') && $el->hasAttribute('href')) {
                $out[trim($el->getAttribute('hreflang'))] = trim($el->getAttribute('href'));
            }
        }

        return $out;
    }

    /** @return list<string> datetime-Werte der sichtbaren time-Elemente im Geltungsbereich */
    public function timeDatetimes(DOMElement $scope): array
    {
        $out = [];
        foreach ($this->descendants($scope, 'time') as $el) {
            if ($el->hasAttribute('datetime') && trim($el->getAttribute('datetime')) !== '' && !$this->isHidden($el)) {
                $out[] = trim($el->getAttribute('datetime'));
            }
        }

        return $out;
    }

    /** @return list<string> Rohinhalt der JSON-LD-Script-Blöcke (type beginnt mit application/ld+json) */
    public function jsonLd(): array
    {
        $out = [];
        foreach ($this->dom->getElementsByTagName('script') as $el) {
            if (str_starts_with(strtolower(trim($el->getAttribute('type'))), 'application/ld+json')) {
                $out[] = $el->textContent;
            }
        }

        return $out;
    }
    /**
     * Hauptbereich: erstes main-Element, sonst Selektor, sonst body.
     *
     * Unterstützte Selektoren (keine CSS-Engine): `tag`, `#id`, `.class`,
     * `tag.class`, `tag#id`. Keine Kombinatoren, Listen, Attribute oder
     * Pseudoklassen; ein nicht unterstützter oder nicht treffender Selektor
     * führt zum body-Fallback (usedFallback = true).
     */
    public function main(?string $selector): MainArea
    {
        foreach ($this->dom->getElementsByTagName('main') as $el) {
            return new MainArea($el, true, false);
        }
        if ($selector !== null && ($el = $this->bySelector(trim($selector))) !== null) {
            return new MainArea($el, false, false);
        }
        $body = $this->dom->getElementsByTagName('body')->item(0) ?? $this->dom->documentElement;
        assert($body instanceof DOMElement);

        return new MainArea($body, false, true);
    }

    /** Das body-Element (oder das Wurzelelement): Geltungsbereich für Prüfungen über die ganze Seite. */
    public function body(): DOMElement
    {
        $body = $this->dom->getElementsByTagName('body')->item(0) ?? $this->dom->documentElement;
        assert($body instanceof DOMElement);

        return $body;
    }

    /** @return list<Heading> */
    public function headings(DOMElement $scope): array
    {
        $out = [];
        foreach ($this->descendants($scope) as $el) {
            if ($this->isHidden($el)) {
                continue;
            }
            if (preg_match('/^h([1-6])$/', $el->localName ?? '', $m) === 1) {
                $out[] = new Heading((int) $m[1], $this->textOf($el), $this->sliceOf($el));
            }
        }

        return $out;
    }

    /** @return list<Image> */
    public function images(DOMElement $scope): array
    {
        return $this->linksAndImages($scope)['images'];
    }

    /** @return list<Link> */
    public function links(DOMElement $scope): array
    {
        return $this->linksAndImages($scope)['links'];
    }

    /** @return list<string> */
    public function paragraphs(DOMElement $scope): array
    {
        $out = [];
        foreach ($this->descendants($scope, 'p') as $el) {
            if ($this->isHidden($el)) {
                continue;
            }
            $out[] = $this->textOf($el);
        }

        return $out;
    }

    /**
     * Texte der Textblöcke (p, li, h1-h6, td, th, figcaption, blockquote). Es zählen die Blätter: Enthält ein
     * Block (li, blockquote, td …) weitere Blöcke, erscheinen nur diese, jeder mit eigenem Tag.
     *
     * @return list<string>
     */
    public function blockTexts(DOMElement $scope): array
    {
        return array_map(static fn (array $b): string => $b['text'], $this->blocks($scope));
    }

    /**
     * Wie blockTexts(), aber mit dem Tag (klein) des Blocks, in Dokumentreihenfolge.
     *
     * @return list<array{tag: string, text: string, slice: ?int}>
     */
    public function blocks(DOMElement $scope): array
    {
        $tags = ['p', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'td', 'th', 'figcaption', 'blockquote'];
        $out = [];
        foreach ($this->descendants($scope) as $el) {
            $tag = strtolower($el->localName ?? '');
            if (!in_array($tag, $tags, true) || $this->isHidden($el)) {
                continue;
            }
            $hasBlockChild = false;
            foreach ($this->descendants($el) as $d) {
                if (in_array(strtolower($d->localName ?? ''), $tags, true) && !$this->isHidden($d)) {
                    $hasBlockChild = true;
                    break;
                }
            }
            if (!$hasBlockChild) {
                $out[] = ['tag' => $tag, 'text' => $this->textOf($el), 'slice' => $this->sliceOf($el)];
                continue;
            }
            // Eigener Text neben Block-Kindern ("Erster Punkt<ul>…") würde sonst verloren gehen.
            $own = '';
            foreach ($el->childNodes as $child) {
                if ($child instanceof DOMText) {
                    $own .= $child->data;
                } elseif ($child instanceof DOMElement && !in_array(strtolower($child->localName ?? ''), $tags, true) && !$this->isHidden($child)) {
                    // Inline-Kind (a, strong …) trägt eigenen Text; Container mit Blöcken (ul …) nicht.
                    $nested = false;
                    foreach ($this->descendants($child) as $d) {
                        if (in_array(strtolower($d->localName ?? ''), $tags, true)) {
                            $nested = true;
                            break;
                        }
                    }
                    if (!$nested) {
                        $own .= ' ' . $this->textOf($child) . ' ';
                    }
                }
            }
            $own = TextNormalizer::clean($own);
            if ($own !== '') {
                $out[] = ['tag' => $tag, 'text' => $own, 'slice' => $this->sliceOf($el)];
            }
        }

        return $out;
    }

    /** @return list<string> Texte der figcaption-Elemente */
    public function figcaptions(DOMElement $scope): array
    {
        $out = [];
        foreach ($this->descendants($scope, 'figcaption') as $el) {
            if ($this->isHidden($el)) {
                continue;
            }
            $out[] = $this->textOf($el);
        }

        return $out;
    }

    /**
     * Wahr, wenn das Element oder ein Vorfahre in SKIP liegt oder hidden bzw. (mit $withAria) aria-hidden="true" trägt.
     */
    public function isHidden(DOMElement $el, bool $withAria = true): bool
    {
        for ($n = $el; $n instanceof DOMElement; $n = $n->parentNode) {
            if (in_array(strtolower($n->localName ?? ''), self::SKIP, true)
                || $n->hasAttribute('hidden')
                || ($withAria && strtolower(trim($n->getAttribute('aria-hidden'))) === 'true')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sichtbare Elemente im Geltungsbereich, die die Klasse tragen (ganzes Klassentoken,
     * keine CSS-Engine), in Dokumentreihenfolge; $tag beschränkt auf einen Elementnamen.
     * Für Prüfungen, die ein eigenes Baustein-Markup erkennen müssen.
     *
     * @return list<DOMElement>
     */
    public function byClass(DOMElement $scope, string $class, string $tag = '*'): array
    {
        $out = [];
        foreach ($this->descendants($scope, strtolower($tag)) as $el) {
            $classes = preg_split('/\s+/', trim($el->getAttribute('class'))) ?: [];
            if (in_array($class, $classes, true) && !$this->isHidden($el)) {
                $out[] = $el;
            }
        }

        return $out;
    }

    /**
     * Größte Wortzahl eines noscript-Blocks im Geltungsbereich. noscript steht sonst nicht im Text
     * (SKIP); hier geht es um Seiten, die Inhalt nur für Besucher ohne JavaScript nachliefern.
     */
    public function noscriptWords(DOMElement $scope): int
    {
        $max = 0;
        foreach ($this->descendants($scope, 'noscript') as $el) {
            $max = max($max, count(preg_split('/\s+/u', trim($el->textContent), -1, PREG_SPLIT_NO_EMPTY) ?: []));
        }

        return $max;
    }

    /**
     * Wortzahlen der leeren Einhängepunkte einer Skript-Anwendung (#app, #root, [data-reactroot],
     * [data-v-app], [ng-app]) mit weniger als $below Wörtern. Leer = Liste leer.
     *
     * @return list<int>
     */
    public function mountContainerWords(int $below): array
    {
        $out = [];
        foreach ($this->descendants($this->body()) as $el) {
            $isMount = in_array($el->getAttribute('id'), ['app', 'root'], true)
                || $el->hasAttribute('data-reactroot') || $el->hasAttribute('data-v-app') || $el->hasAttribute('ng-app');
            if (!$isMount) {
                continue;
            }
            $words = count(preg_split('/\s+/u', $this->textOf($el), -1, PREG_SPLIT_NO_EMPTY) ?: []);
            if ($words < $below) {
                $out[] = $words;
            }
        }

        return $out;
    }

    /**
     * Text des Bereichs ohne die Unterbäume der genannten Elemente (z. B. header, nav, footer).
     *
     * @param list<string> $without
     */
    public function textWithout(DOMElement $scope, array $without): string
    {
        $clone = $scope->cloneNode(true);
        assert($clone instanceof DOMElement);
        $drop = [];
        foreach ($without as $tag) {
            if (str_starts_with($tag, '[') && str_ends_with($tag, ']')) {
                // Attributauswahl: [name] oder [name=wert]
                $parts = explode('=', substr($tag, 1, -1), 2);
                $attr = $parts[0];
                $value = $parts[1] ?? null;
                foreach ($this->descendants($clone) as $el) {
                    if ($el->hasAttribute($attr) && ($value === null || strcasecmp($el->getAttribute($attr), trim($value, "\"'")) === 0)) {
                        $drop[] = $el;
                    }
                }
                continue;
            }
            foreach ($this->descendants($clone, $tag) as $el) {
                $drop[] = $el;
            }
        }
        foreach ($drop as $el) {
            $el->parentNode?->removeChild($el);
        }

        return $this->textOf($clone);
    }

    public function text(DOMElement $scope): string
    {
        return $this->textOf($scope);
    }

    private function metaBy(string $attr, string $key): ?string
    {
        foreach ($this->dom->getElementsByTagName('meta') as $el) {
            if (strcasecmp(trim($el->getAttribute($attr)), $key) === 0 && $el->hasAttribute('content')) {
                return TextNormalizer::clean($el->getAttribute('content'));
            }
        }

        return null;
    }

    /** @return list<string> */
    private function relTokens(DOMElement $el): array
    {
        $tokens = preg_split('/\s+/', strtolower(trim($el->getAttribute('rel'))));

        return $tokens === false ? [] : $tokens;
    }

    private function bySelector(string $sel): ?DOMElement
    {
        if ($sel === '' || preg_match('/^([a-z][a-z0-9]*)?(?:#([\w-]+))?(?:\.([\w-]+))?$/i', $sel, $m) !== 1) {
            return null;
        }
        $tag = ($m[1] ?? '') !== '' ? strtolower($m[1]) : '*';
        $id = $m[2] ?? '';
        $class = $m[3] ?? '';
        foreach ($this->dom->getElementsByTagName($tag) as $el) {
            if ($id !== '' && $el->getAttribute('id') !== $id) {
                continue;
            }
            if ($class !== '') {
                $classes = preg_split('/\s+/', trim($el->getAttribute('class'))) ?: [];
                if (!in_array($class, $classes, true)) {
                    continue;
                }
            }

            return $el;
        }

        return null;
    }

    /**
     * Links und Bilder des Geltungsbereichs in einem Durchgang, je Scope zwischengespeichert (Prüfungen fragen
     * links()/images() mehrfach ab). Kontext ist die zuletzt begonnene sichtbare, nicht leere Überschrift im
     * Scope, höchstens 80 Zeichen; ein Link oder Bild innerhalb einer Überschrift bekommt diese.
     *
     * @return array{links: list<Link>, images: list<Image>}
     */
    private function linksAndImages(DOMElement $scope): array
    {
        $this->scanCache ??= new \SplObjectStorage();
        if ($this->scanCache->contains($scope)) {
            return $this->scanCache[$scope];
        }

        $links = [];
        $images = [];
        $context = null;
        // getElementsByTagName('*') liefert Dokumentreihenfolge (Vorordnung): eine Überschrift erscheint vor
        // ihrem Inhalt und vor allem, was ihr folgt.
        foreach ($scope->getElementsByTagName('*') as $el) {
            $name = strtolower($el->localName ?? '');
            if (preg_match('/^h[1-6]$/', $name) === 1) {
                if (!$this->isHidden($el)) {
                    $text = $this->textOf($el);
                    if ($text !== '') {
                        $context = mb_strlen($text) > 80 ? rtrim(mb_substr($text, 0, 80)) . '…' : $text;
                    }
                }
            } elseif ($name === 'a') {
                if ($el->hasAttribute('href') && !$this->isHidden($el)) {
                    $links[] = new Link(trim($el->getAttribute('href')), $this->textOf($el), $context, $this->sliceOf($el));
                }
            } elseif ($name === 'img' && !$this->isHidden($el, false)) {
                $images[] = new Image(
                    trim($el->getAttribute('src')),
                    $el->hasAttribute('alt') ? $el->getAttribute('alt') : null,
                    $el->hasAttribute('width') ? $el->getAttribute('width') : null,
                    $el->hasAttribute('height') ? $el->getAttribute('height') : null,
                    $el->hasAttribute('loading') ? $el->getAttribute('loading') : null,
                    $this->isHidden($el),
                    $context,
                    $this->sliceOf($el),
                );
            }
        }

        // Der Scope ist Schlüssel und hält so sein PHP-Objekt am Leben; das Dokument wird nach dem Parsen
        // nicht verändert (textWithout() arbeitet auf einer Kopie).
        $result = ['links' => $links, 'images' => $images];
        $this->scanCache[$scope] = $result;

        return $result;
    }

    /**
     * Slice, in dessen Ausgabe das Element steht: ID der letzten Startmarkierung davor, null nach einer
     * Endmarkierung oder vor der ersten (Template-Inhalt außerhalb der Slices). Die Zuordnung entsteht beim
     * ersten Aufruf in einem Durchgang über Kommentare und Elemente in Dokumentreihenfolge.
     */
    public function sliceOf(DOMNode $node): ?int
    {
        if ($this->sliceMap === null) {
            $this->sliceMap = new \SplObjectStorage();
            $current = null;
            foreach ((new \DOMXPath($this->dom))->query('//comment() | //*') ?: [] as $n) {
                if ($n instanceof \DOMComment) {
                    $marker = SliceMarker::parse($n->data);
                    if ($marker !== null) {
                        $current = $marker['end'] ? null : $marker['slice'];
                    }
                } elseif ($n instanceof DOMElement) {
                    $this->sliceMap[$n] = $current;
                }
            }
        }

        return $this->sliceMap->contains($node) ? $this->sliceMap[$node] : null;
    }

    /**
     * Alle Nachfahren des Geltungsbereichs mit diesem Tag (auch versteckte), in Dokumentreihenfolge.
     *
     * @return list<DOMElement>
     */
    public function elements(DOMElement $scope, string $tag): array
    {
        return $this->descendants($scope, strtolower($tag));
    }

    /** @return list<string> Rohwerte aller itemtype-Attribute (Microdata), je Element einer */
    public function itemTypes(): array
    {
        $out = [];
        foreach ($this->descendants($this->dom->documentElement ?? $this->body()) as $el) {
            if ($el->hasAttribute('itemtype') && trim($el->getAttribute('itemtype')) !== '') {
                $out[] = trim($el->getAttribute('itemtype'));
            }
        }

        return $out;
    }

    /** @return list<DOMElement> */
    private function descendants(DOMElement $scope, string $tag = '*'): array
    {
        $out = [];
        foreach ($scope->getElementsByTagName($tag) as $el) {
            $out[] = $el;
        }

        return $out;
    }

    private function textOf(DOMNode $node): string
    {
        $buf = '';
        $this->collect($node, $buf);

        // Zeilenumbruch nach Silbentrennung ("Frauen-<br>gesundheit"): klein weiter = ein Wort,
        // groß weiter = Bindestrichwort ("Herz-<br>Kreislauf"). Sonst ist <br> ein Leerzeichen.
        $buf = preg_replace('/(\p{L})-\s*\x{E000}\s*(\p{Ll})/u', '$1$2', $buf) ?? $buf;
        $buf = preg_replace('/(\p{L})-\s*\x{E000}\s*(\p{Lu})/u', '$1-$2', $buf) ?? $buf;
        $buf = str_replace("\u{E000}", ' ', $buf);

        return TextNormalizer::clean($buf);
    }

    private function collect(DOMNode $node, string &$buf): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $name = strtolower($child->localName ?? '');
                if (in_array($name, self::SKIP, true)) {
                    continue;
                }
                if ($name === 'br') {
                    $buf .= "\u{E000}";
                    continue;
                }
                $block = in_array($name, self::BLOCK, true);
                if ($block) {
                    $buf .= ' ';
                }
                $this->collect($child, $buf);
                if ($block) {
                    $buf .= ' ';
                }
            } elseif ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $buf .= $child->nodeValue;
            }
        }
    }
}
