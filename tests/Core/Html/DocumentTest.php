<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Html;

use DOMElement;
use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\Heading;

final class DocumentTest extends TestCase
{
    private static function fixture(string $name): string
    {
        $html = file_get_contents(__DIR__ . '/../../fixtures/' . $name);
        self::assertIsString($html);

        return $html;
    }

    /** body-Element des Dokuments (main() liefert bei vorhandenem main nur dieses). */
    private static function body(Document $doc): DOMElement
    {
        $body = $doc->main(null)->element->ownerDocument?->getElementsByTagName('body')->item(0);
        self::assertInstanceOf(DOMElement::class, $body);

        return $body;
    }

    // Fixture home.html (erfundene Startseite): 5 Bilder, 7 Überschriften.
    public function testBrAfterHyphenJoinsWordsByCase(): void
    {
        $doc = Document::fromHtml('<html><body><main><h1>Frauen-<br>gesundheit<br>im Fokus.</h1><h2>Herz-<br> Kreislauf<br>Tipps</h2><h3>Zeile<br>zwei</h3></main></body></html>');
        $h = $doc->headings($doc->main(null)->element);
        self::assertSame('Frauengesundheit im Fokus.', $h[0]->text);
        self::assertSame('Herz-Kreislauf Tipps', $h[1]->text);
        self::assertSame('Zeile zwei', $h[2]->text);
    }

    public function testImagesFound(): void
    {
        $doc = Document::fromHtml(self::fixture('home.html'));
        // Die vier Icons im Fachbereich tragen aria-hidden="true": sie werden geliefert, aber markiert.
        $images = $doc->images(self::body($doc));
        self::assertCount(5, $images);
        self::assertCount(4, array_filter($images, static fn ($i): bool => $i->ariaHidden));
    }

    public function testHeadings(): void
    {
        $doc = Document::fromHtml(self::fixture('home.html'));
        $headings = $doc->headings(self::body($doc));
        self::assertCount(7, $headings);
        self::assertEquals(new Heading(1, 'Gartenberatung im Fokus.'), $headings[0]);
        self::assertEquals(new Heading(3, 'PlanerInnen für Gärten'), $headings[6]);
    }

    public function testTitlePresent(): void
    {
        $doc = Document::fromHtml(self::fixture('home.html'));
        self::assertNotNull($doc->title());
        self::assertSame('Gartenwerk | Ideen für Gartenberatung', $doc->title());
        self::assertNotNull($doc->htmlLang());
    }

    public function testMainFallbackWithoutMain(): void
    {
        $doc = Document::fromHtml(self::fixture('no-main.html'));
        $main = $doc->main(null);
        self::assertTrue($main->usedFallback);
        self::assertFalse($main->isMain);
        self::assertSame('body', $main->element->localName);
    }

    public function testSelectorWithoutMain(): void
    {
        $doc = Document::fromHtml(self::fixture('no-main.html'));
        $main = $doc->main('div.content');
        self::assertFalse($main->usedFallback);
        self::assertSame('div', $main->element->localName);
        self::assertSame('div', $doc->main('.content')->element->localName);
        self::assertTrue($doc->main('#gibtsnicht')->usedFallback);
        self::assertTrue($doc->main('div > p')->usedFallback);
    }

    public function testTwoMains(): void
    {
        $doc = Document::fromHtml(self::fixture('two-mains.html'));
        $main = $doc->main(null);
        self::assertTrue($main->isMain);
        self::assertSame('Erstes', $doc->headings($main->element)[0]->text);
    }

    public function testBrokenMarkup(): void
    {
        $doc = Document::fromHtml(self::fixture('broken.html'));
        $headings = $doc->headings($doc->main(null)->element);
        self::assertCount(2, $headings);
        self::assertSame('Eins', $headings[0]->text);
        self::assertSame('Zwei', $headings[1]->text);
    }

    public function testInvalidUtf8(): void
    {
        $doc = Document::fromHtml("<html><body><p>Kaputt \xC3\x28 ok</p></body></html>");
        $paragraphs = $doc->paragraphs($doc->main(null)->element);
        self::assertCount(1, $paragraphs);
        self::assertStringContainsString('ok', $paragraphs[0]);
    }

    public function testLargeDocument(): void
    {
        $html = '<!DOCTYPE html><html><head><title>Gross</title></head><body><main>';
        $row = '<div class="x"><h2>Überschrift</h2><p>Absatz mit <a href="/a">Link</a> und <img src="a.jpg" alt="x"></p></div>';
        $html .= str_repeat($row, (int) ceil(2_000_000 / strlen($row))) . '</main></body></html>';
        self::assertGreaterThan(2_000_000, strlen($html));

        $start = microtime(true);
        $doc = Document::fromHtml($html);
        $count = count($doc->headings($doc->main(null)->element));
        $elapsed = microtime(true) - $start;

        self::assertGreaterThan(1000, $count);
        // Mit aktivem Xdebug (hier global geladen) ist Masterminds ca. 5x langsamer (8,9 s statt 1,7 s).
        $xdebugActive = extension_loaded('xdebug') && (string) ini_get('xdebug.mode') !== 'off' && ini_get('xdebug.mode') !== '';
        self::assertLessThan($xdebugActive ? 20.0 : 5.0, $elapsed);
    }

    public function testImgWithoutSlash(): void
    {
        $doc = Document::fromHtml('<html><body><img src="a.jpg" alt=""><img src="b.jpg" width="10" height="20" loading="lazy"></body></html>');
        $images = $doc->images($doc->main(null)->element);
        self::assertCount(2, $images);
        self::assertSame('', $images[0]->alt);
        self::assertNull($images[1]->alt);
        self::assertSame('10', $images[1]->width);
        self::assertSame('20', $images[1]->height);
        self::assertSame('lazy', $images[1]->loading);
        self::assertNull($images[0]->loading);
    }

    public function testShyAndBrInHeading(): void
    {
        $doc = Document::fromHtml('<html><body><h2>Muster-Test 50g Pack&shy;ungs&shy;beilage</h2><h1>Zeit für<br>Muster.</h1></body></html>');
        $h = $doc->headings($doc->main(null)->element);
        self::assertSame('Muster-Test 50g Packungsbeilage', $h[0]->text);
        self::assertSame('Zeit für Muster.', $h[1]->text);
    }

    public function testHeadData(): void
    {
        $doc = Document::fromHtml('<!DOCTYPE html><html lang="de"><head><title> Ti&shy;tel </title>'
            . '<meta name="Description" content="Beschr">'
            . '<meta name="robots" content="noindex, follow">'
            . '<meta property="og:title" content="OG">'
            . '<link rel="canonical" href="https://x.test/a">'
            . '<link rel="alternate" hreflang="en" href="https://x.test/en">'
            . '<script type="application/ld+json">{"@type":"Thing"}</script>'
            . '<script>var a = 1;</script></head><body></body></html>');
        self::assertSame('Titel', $doc->title());
        self::assertSame('Beschr', $doc->meta('description'));
        self::assertSame('noindex, follow', $doc->robots());
        self::assertSame('OG', $doc->property('og:title'));
        self::assertSame('https://x.test/a', $doc->canonical());
        self::assertSame('de', $doc->htmlLang());
        self::assertSame(['en' => 'https://x.test/en'], $doc->hreflangs());
        self::assertSame(['{"@type":"Thing"}'], $doc->jsonLd());
        $charset = Document::fromHtml('<html><body><script type="application/ld+json; charset=utf-8">{}</script></body></html>');
        self::assertSame(['{}'], $charset->jsonLd());
        self::assertNull($doc->meta('keywords'));
    }

    public function testEmptyHtml(): void
    {
        foreach (['', "  \n\t "] as $html) {
            $doc = Document::fromHtml($html);
            $main = $doc->main(null);
            self::assertSame('body', $main->element->localName);
            self::assertTrue($main->usedFallback);
            self::assertSame([], $doc->headings($main->element));
            self::assertNull($doc->title());
        }
    }

    public function testSvgTitleIsNotPageTitle(): void
    {
        $doc = Document::fromHtml('<svg><title>SVGT</title></svg><p>a</p>');
        self::assertNull($doc->title());
    }

    public function testSvgTextSkipped(): void
    {
        $doc = Document::fromHtml('<p>a</p><svg><title>X</title></svg><p>b</p>');
        self::assertSame('a b', $doc->text($doc->main(null)->element));
    }

    public function testNoDoubleEntityDecoding(): void
    {
        $doc = Document::fromHtml('<p>Use &amp;nbsp; and &amp;lt;b&amp;gt;</p>');
        self::assertSame(['Use &nbsp; and &lt;b&gt;'], $doc->paragraphs($doc->main(null)->element));
    }

    public function testLinksAndText(): void
    {
        $doc = Document::fromHtml('<html><body><p>Eins</p><p>Zwei <a href="/x">Link&nbsp;Text</a></p><a name="n">kein href</a><script>x()</script></body></html>');
        $scope = $doc->main(null)->element;
        self::assertSame(['Eins', 'Zwei Link Text'], $doc->paragraphs($scope));
        $links = $doc->links($scope);
        self::assertCount(1, $links);
        self::assertSame('/x', $links[0]->href);
        self::assertSame('Link Text', $links[0]->text);
        self::assertSame('Eins Zwei Link Text kein href', $doc->text($scope));
    }

    private const HIDDEN = '<template>%s</template><noscript>%s</noscript><svg>%s</svg><div hidden>%s</div><div aria-hidden="true">%s</div><main>%s</main>';

    private static function hiddenDoc(string $hidden, string $visible): Document
    {
        $args = [$hidden, $hidden, $hidden, $hidden, $hidden, $visible];

        return Document::fromHtml('<html><body>' . vsprintf(self::HIDDEN, $args) . '</body></html>');
    }

    public function testHiddenSubtreesIgnored(): void
    {
        $doc = self::hiddenDoc('<h1>X</h1>', '<h1>M</h1>');
        $headings = $doc->headings($doc->body());
        self::assertCount(1, $headings);
        self::assertSame(1, $headings[0]->level);
        self::assertSame('M', $headings[0]->text);
    }

    public function testHiddenSubtreesIgnoredForImagesAndLinks(): void
    {
        $doc = self::hiddenDoc('<img src="/h.jpg"><a href="/h">H</a><p>H</p><figcaption>H</figcaption>', '<img src="/m.jpg"><a href="/m">M</a><p>M</p><figcaption>M</figcaption>');
        $body = $doc->body();
        $images = $doc->images($body);
        self::assertSame(['/h.jpg', '/m.jpg'], array_map(static fn ($i): string => $i->src, $images));
        self::assertSame([true, false], array_map(static fn ($i): bool => $i->ariaHidden, $images));
        self::assertSame(['/m'], array_map(static fn ($l): string => $l->href, $doc->links($body)));
        self::assertSame(['M'], $doc->paragraphs($body));
        self::assertSame(['M'], $doc->figcaptions($body));
        self::assertSame(['M', 'M'], $doc->blockTexts($body));
    }

    public function testIsHiddenChecksAncestors(): void
    {
        $doc = Document::fromHtml('<html><body><div hidden><p><span id="a">x</span></p></div><p id="b">y</p></body></html>');
        $span = null;
        $p = null;
        foreach ($doc->body()->getElementsByTagName('*') as $el) {
            if ($el->getAttribute('id') === 'a') {
                $span = $el;
            } elseif ($el->getAttribute('id') === 'b') {
                $p = $el;
            }
        }
        self::assertInstanceOf(DOMElement::class, $span);
        self::assertInstanceOf(DOMElement::class, $p);
        self::assertTrue($doc->isHidden($span));
        self::assertFalse($doc->isHidden($p));
    }

    public function testByClassFindsWholeTokensInScopeAndSkipsHidden(): void
    {
        $doc = Document::fromHtml('<html><body><main>'
            . '<article class="card big"><h3 class="card__title">A</h3></article>'
            . '<article class="card-x"><h3 class="card__title">B</h3></article>'
            . '<div hidden><article class="card"><h3 class="card__title">C</h3></article></div>'
            . '<article class="card"><h3 class="card__title">D</h3><p class="card">E</p></article>'
            . '</main></body></html>');
        $scope = $doc->main(null)->element;

        $cards = $doc->byClass($scope, 'card', 'article');
        self::assertCount(2, $cards);
        self::assertSame('A', $doc->text($doc->byClass($cards[0], 'card__title')[0]));
        self::assertSame('D', $doc->text($doc->byClass($cards[1], 'card__title')[0]));
        self::assertCount(3, $doc->byClass($scope, 'card'));
        self::assertSame([], $doc->byClass($scope, 'missing'));
    }

    private const ACCORDION = '<main><ul><li><a href="#"><h3>Frage eins</h3></a><div><p>Antwort eins hier.</p><p>Noch ein Absatz.</p></div></li></ul></main>';

    public function testBlocksAreLeavesInAccordionMarkup(): void
    {
        $doc = Document::fromHtml('<html><body>' . self::ACCORDION . '</body></html>');
        $blocks = $doc->blocks($doc->main(null)->element);

        self::assertSame(
            [['tag' => 'h3', 'text' => 'Frage eins', 'slice' => null], ['tag' => 'p', 'text' => 'Antwort eins hier.', 'slice' => null], ['tag' => 'p', 'text' => 'Noch ein Absatz.', 'slice' => null]],
            $blocks,
        );
    }

    public function testBlocksKeepOwnTextOfLeafListItemsAndBlockquotes(): void
    {
        $doc = Document::fromHtml('<html><body><main><ul><li>Eins</li><li>Zwei</li></ul><blockquote>Zitat ohne p</blockquote><blockquote><p>Zitat mit p</p></blockquote></main></body></html>');
        self::assertSame(['Eins', 'Zwei', 'Zitat ohne p', 'Zitat mit p'], $doc->blockTexts($doc->main(null)->element));
    }

    public function testOrphanTextBecomesBlock(): void
    {
        $doc = Document::fromHtml('<html><body><main><ul><li>Erster Punkt<ul><li>Unterpunkt</li></ul></li></ul></main></body></html>');
        self::assertSame([['tag' => 'li', 'text' => 'Erster Punkt', 'slice' => null], ['tag' => 'li', 'text' => 'Unterpunkt', 'slice' => null]], $doc->blocks($doc->main(null)->element));
        $doc = Document::fromHtml('<html><body><main><table><tr><td>Zelle<p>Absatz</p></td></tr></table></main></body></html>');
        self::assertSame([['tag' => 'td', 'text' => 'Zelle', 'slice' => null], ['tag' => 'p', 'text' => 'Absatz', 'slice' => null]], $doc->blocks($doc->main(null)->element));
    }

    public function testOrphanTextInInlineChildBecomesBlock(): void
    {
        $doc = Document::fromHtml('<html><body><main><ul><li><a href="/x">Erster Punkt</a><ul><li>Unterpunkt</li></ul></li></ul></main></body></html>');
        self::assertSame([['tag' => 'li', 'text' => 'Erster Punkt', 'slice' => null], ['tag' => 'li', 'text' => 'Unterpunkt', 'slice' => null]], $doc->blocks($doc->main(null)->element));
    }

    public function testNoscriptAndMountHelpers(): void
    {
        $doc = Document::fromHtml('<html><body><header>Kopf Kopf Kopf</header><div id="app"></div><noscript>' . str_repeat('Wort ', 25) . '</noscript><main><p>Eins zwei</p></main><footer>Fuß</footer></body></html>');
        self::assertSame(25, $doc->noscriptWords(self::body($doc)));
        self::assertSame([0], $doc->mountContainerWords(5));
        self::assertSame('Eins zwei', $doc->textWithout(self::body($doc), ['header', 'nav', 'footer']));
    }

    public function testImageContext(): void
    {
        $doc = Document::fromHtml('<html><body><header><h2>Menü</h2></header><main><img src="v.jpg"><h2>Anwendung</h2><p><img src="a.jpg"></p><h3 hidden>Versteckt</h3><p><img src="b.jpg"></p></main></body></html>');
        $img = $doc->images($doc->main(null)->element);
        self::assertNull($img[0]->context);
        self::assertSame('Anwendung', $img[1]->context);
        self::assertSame('Anwendung', $img[2]->context);
    }

    public function testImageContextIgnoresOutsideScopeAndTruncates(): void
    {
        $doc = Document::fromHtml('<html><body><header><h2>Menü</h2></header><main><p><img src="a.jpg"></p></main></body></html>');
        self::assertNull($doc->images($doc->main(null)->element)[0]->context);

        $long = str_repeat('Wort ', 30);
        $doc = Document::fromHtml('<html><body><main><h2>  ' . $long . '</h2><img src="a.jpg"></main></body></html>');
        $ctx = $doc->images($doc->main(null)->element)[0]->context;
        self::assertNotNull($ctx);
        self::assertLessThanOrEqual(81, mb_strlen($ctx));
        self::assertStringEndsWith('…', $ctx);
    }

    public function testLinkContext(): void
    {
        $doc = Document::fromHtml('<html><body><header><h2>Menü</h2></header><main><a href="/x">Vor</a><h2>Hinweise <em>zur</em>   Anwendung</h2><p><a href="/y">Hier</a></p></main></body></html>');
        $links = $doc->links($doc->main(null)->element);
        self::assertNull($links[0]->context);
        self::assertSame('Hinweise zur Anwendung', $links[1]->context);
    }

    public function testLinkInsideHeadingGetsThatHeading(): void
    {
        $doc = Document::fromHtml('<html><body><main><h2>Erste</h2><h3><a href="/z">Zum Produkt</a></h3><p><a href="/n">Danach</a></p><h4 aria-hidden="true"><a href="/v">Weg</a></h4></main></body></html>');
        $links = $doc->links($doc->main(null)->element);
        self::assertCount(2, $links);
        self::assertSame('Zum Produkt', $links[0]->context);
        self::assertSame('Zum Produkt', $links[1]->context);
    }

    public function testLinksAndImagesAreStablePerScope(): void
    {
        $doc = Document::fromHtml('<html><body><header><h2>Menü</h2><a href="/m">Menü</a></header><main><h2>Inhalt</h2><a href="/x">X</a><img src="a.jpg"></main></body></html>');
        $main = $doc->main(null)->element;
        self::assertSame($doc->links($main), $doc->links($main));
        self::assertSame($doc->images($main), $doc->images($main));
        $all = $doc->links($doc->body());
        self::assertCount(2, $all);
        self::assertSame('Menü', $all[0]->context);
        self::assertSame('Inhalt', $all[1]->context);
        self::assertCount(1, $doc->links($main));
    }

    public function testElementsInsideMarkersGetSlice(): void
    {
        $doc = Document::fromHtml('<body><main><!--seo-audit:slice:7--><h2>A</h2><p>Text <a href="/x">Link</a></p><img src="a.jpg" alt=""><!--/seo-audit:slice:7--><!--seo-audit:slice:9--><p>B</p><!--/seo-audit:slice:9--></main></body>');
        $main = $doc->main(null)->element;
        self::assertSame(7, $doc->headings($main)[0]->slice);
        self::assertSame(7, $doc->links($main)[0]->slice);
        self::assertSame(7, $doc->images($main)[0]->slice);
        self::assertSame([7, 7, 9], array_column($doc->blocks($main), 'slice'));
    }

    public function testNoMarkersMeansNoSlice(): void
    {
        $doc = Document::fromHtml('<body><main><h2>A</h2><p>Text <a href="/x">Link</a></p><img src="a.jpg" alt=""><p>B</p></main></body>');
        $main = $doc->main(null)->element;
        self::assertNull($doc->headings($main)[0]->slice);
        self::assertNull($doc->links($main)[0]->slice);
        self::assertNull($doc->images($main)[0]->slice);
        self::assertSame([null, null, null], array_column($doc->blocks($main), 'slice'));
    }

    public function testElementAfterEndMarkerHasNoSlice(): void
    {
        $doc = Document::fromHtml('<body><main><!--seo-audit:slice:7--><p>A</p><!--/seo-audit:slice:7--><p>Footer</p></main></body>');
        self::assertSame([7, null], array_column($doc->blocks($doc->main(null)->element), 'slice'));
    }

    public function testElementBeforeFirstMarkerHasNoSlice(): void
    {
        $doc = Document::fromHtml('<body><main><p>Kopf</p><!--seo-audit:slice:7--><p>A</p><!--/seo-audit:slice:7--></main></body>');
        self::assertSame([null, 7], array_column($doc->blocks($doc->main(null)->element), 'slice'));
    }

    public function testForeignCommentsAreIgnored(): void
    {
        $doc = Document::fromHtml('<body><main><!--seo-audit:slice:7--><h2>A</h2><!-- Kommentar --><p>Text <a href="/x">Link</a></p><img src="a.jpg" alt=""><!--/seo-audit:slice:7--><!--seo-audit:slice:9--><p>B</p><!--/seo-audit:slice:9--></main></body>');
        $main = $doc->main(null)->element;
        self::assertSame(7, $doc->headings($main)[0]->slice);
        self::assertSame(7, $doc->links($main)[0]->slice);
        self::assertSame(7, $doc->images($main)[0]->slice);
        self::assertSame([7, 7, 9], array_column($doc->blocks($main), 'slice'));
    }

    public function testNestedMarkersNeverReportWrongSlice(): void
    {
        // Start 7, Start 100, Element, Ende 100, Element: Nach dem inneren Ende ist der Slice nicht mehr sicher, also null.
        $doc = Document::fromHtml('<body><main><!--seo-audit:slice:7--><!--seo-audit:slice:100--><p>A</p><!--/seo-audit:slice:100--><p>B</p><!--/seo-audit:slice:7--></main></body>');
        self::assertSame([100, null], array_column($doc->blocks($doc->main(null)->element), 'slice'));
    }

    public function testBlockWithOwnTextGetsSliceOfItsElement(): void
    {
        $doc = Document::fromHtml('<body><main><!--seo-audit:slice:3--><ul><li>Erster<ul><li>Innen</li></ul></li></ul><!--/seo-audit:slice:3--></main></body>');
        self::assertSame([3, 3], array_column($doc->blocks($doc->main(null)->element), 'slice'));
    }
}
