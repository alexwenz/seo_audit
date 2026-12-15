<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Check;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\Check\Geo\AnswerFirstCheck;
use SeoAudit\Core\Check\Geo\DateCheck;
use SeoAudit\Core\Check\Geo\InitialHtmlCheck;
use SeoAudit\Core\Check\Geo\JsonLdNodes;
use SeoAudit\Core\Check\Geo\JsonLdTypeCheck;
use SeoAudit\Core\Check\Geo\JsonLdValidCheck;
use SeoAudit\Core\Check\Geo\MarkupHintsCheck;
use SeoAudit\Core\CheckOutcome;
use SeoAudit\Core\Scorer;
use SeoAudit\Core\Check\Geo\ProductOffersCheck;
use SeoAudit\Core\Check\Geo\PublisherCheck;
use SeoAudit\Core\Check\Geo\SelfContainedSectionsCheck;
use SeoAudit\Core\DefaultChecks;
use SeoAudit\Core\Group;
use SeoAudit\Core\Severity;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;

final class GeoChecksTest extends TestCase
{
    private static function words(int $n): string
    {
        return implode(' ', array_fill(0, $n, 'Wort')) . '.';
    }

    private static function ld(string $json): string
    {
        return '<script type="application/ld+json">' . $json . '</script>';
    }

    // --- JsonLdNodes ---

    public function testTruncatedJsonIsInvalid(): void
    {
        $r = JsonLdNodes::parse(['{"@type":"Organization","name":"X"']);
        self::assertSame([0], $r['invalid']);
        self::assertSame([], $r['valid']);
    }

    public function testGraphIsResolved(): void
    {
        $r = JsonLdNodes::parse(['{"@context":"https://schema.org","@graph":[{"@type":"Organization"},{"@type":"WebSite"}]}']);
        self::assertCount(2, $r['valid']);
        self::assertSame([], $r['invalid']);
    }

    public function testTopLevelArrayIsResolved(): void
    {
        $r = JsonLdNodes::parse(['[{"@type":"Organization"},{"@type":"WebSite"}]', '{"@type":"FAQPage"}']);
        self::assertCount(3, $r['valid']);
    }

    public function testTypesAsListAndPrefixes(): void
    {
        self::assertSame(['Product', 'Thing'], JsonLdNodes::types(['@type' => ['Product', 'Thing']]));
        self::assertSame(['Organization'], JsonLdNodes::types(['@type' => 'schema:Organization']));
        self::assertSame(['Organization', 'Person'], JsonLdNodes::types(['@type' => ['https://schema.org/Organization', 'http://schema.org/Person']]));
        self::assertSame([], JsonLdNodes::types(['name' => 'x']));
    }

    public function testNamedGraphContainerIsNoUntypedNode(): void
    {
        $r = JsonLdNodes::parse(['{"@context":"https://schema.org","@id":"#g","@graph":[{"@type":"Organization"}]}']);
        self::assertCount(1, $r['valid']);
    }

    public function testTypesStripWwwAndTrailingSlash(): void
    {
        self::assertSame(['Organization', 'Person'], JsonLdNodes::types(['@type' => ['https://www.schema.org/Organization', 'http://schema.org/Person/']]));
    }

    public function testEmptyBlockAndBom(): void
    {
        $r = JsonLdNodes::parse(["  
", "﻿{\"@type\":\"Thing\"}"]);
        self::assertSame([0], $r['empty']);
        self::assertSame([], $r['invalid']);
        self::assertCount(1, $r['valid']);
    }

    public function testSprogAbbreviationBreaksJson(): void
    {
        $r = JsonLdNodes::parse(['{"@type":"Thing","name":"<abbr title="x">ARD</abbr>"}']);
        self::assertSame([0], $r['invalid']);
    }

    // --- geo.initial_html ---

    public function testInitialHtmlShortUikitPageWithScriptsIsOk(): void
    {
        $body = '<header><nav>Menü Menü</nav></header><main><p>Kurz.</p></main><footer>Fuß</footer><script>x()</script>';
        self::assertSame(Severity::Ok, CheckRunner::run(new InitialHtmlCheck(), $body, null, '', false)[0]->severity);
    }

    public function testOffcanvasAndConsentNotCountedAsBody(): void
    {
        // Wenige Wörter im main, damit nur der Overlay-Text den Zweig (c) auslösen könnte.
        $main = '<p>' . trim(str_repeat('Wort ', 30)) . '</p>';
        $overlay = '<div uk-offcanvas><p>' . trim(str_repeat('Menü ', 400)) . '</p></div>';
        $body = '<main>' . $main . '</main>' . $overlay;
        $f = CheckRunner::run(new InitialHtmlCheck(), $body, null, '', false);
        self::assertSame(Severity::Ok, $f[0]->severity);
    }

    public function testInitialHtmlWarnsOnNoscriptWithText(): void
    {
        $body = '<p>Kurz.</p><noscript>' . self::words(25) . '</noscript><script>x()</script>';
        $f = CheckRunner::run(new InitialHtmlCheck(), $body);
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame('seo_audit_geo_initial_html_noscript', $f[0]->messageKey);
        // Ein kurzer noscript-Hinweis zählt nicht.
        self::assertSame(Severity::Ok, CheckRunner::run(new InitialHtmlCheck(), '<p>Kurz.</p><noscript>Bitte JavaScript aktivieren.</noscript>')[0]->severity);
    }

    public function testInitialHtmlWarnsOnEmptyMountContainer(): void
    {
        foreach (['<div id="app"></div>', '<div id="root"></div>', '<div data-reactroot=""></div>', '<div data-v-app></div>', '<div ng-app="x"></div>'] as $mount) {
            $f = CheckRunner::run(new InitialHtmlCheck(), $mount . '<script>x()</script>', null, '', false);
            self::assertSame(Severity::Warning, $f[0]->severity, $mount);
            self::assertSame('seo_audit_geo_initial_html_mount', $f[0]->messageKey);
        }
        // Gefüllter Container (serverseitig gerendert) ist in Ordnung.
        self::assertSame(Severity::Ok, CheckRunner::run(new InitialHtmlCheck(), '<div id="app"><p>' . self::words(30) . '</p></div>', null, '', false)[0]->severity);
    }

    public function testInitialHtmlWarnsOnThinMainWithLongBody(): void
    {
        $body = '<main><p>Kurz.</p></main><section><p>' . self::words(320) . '</p></section>';
        $f = CheckRunner::run(new InitialHtmlCheck(), $body, null, '', false);
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame('seo_audit_geo_initial_html_warning', $f[0]->messageKey);
        // Der Text von header, nav und footer zählt für den Rest der Seite nicht.
        $chrome = '<header>' . self::words(200) . '</header><nav>' . self::words(200) . '</nav><main><p>Kurz.</p></main><footer>' . self::words(200) . '</footer>';
        self::assertSame(Severity::Ok, CheckRunner::run(new InitialHtmlCheck(), $chrome, null, '', false)[0]->severity);
    }

    public function testInitialHtmlOkWithEnoughText(): void
    {
        $f = CheckRunner::run(new InitialHtmlCheck(), '<p>' . self::words(60) . '</p><script>x()</script>');
        self::assertSame(Severity::Ok, $f[0]->severity);
    }

    public function testInitialHtmlIgnoresJsonLdAndTemplates(): void
    {
        $body = '<p>Kurz.</p>' . self::ld('{"@type":"Thing"}') . '<script type="application/json">{}</script><script type="text/template"><p>x</p></script>';
        self::assertSame(Severity::Ok, CheckRunner::run(new InitialHtmlCheck(), $body)[0]->severity);
    }

    public function testInitialHtmlOkWithoutScript(): void
    {
        self::assertSame(Severity::Ok, CheckRunner::run(new InitialHtmlCheck(), '<p>Kurz.</p>')[0]->severity);
    }

    public function testInitialHtmlExempt(): void
    {
        $c = ContextBuilder::create()->with('lengthExempt', true)->build();
        self::assertSame(Severity::Na, CheckRunner::run(new InitialHtmlCheck(), '<p>Kurz.</p><script>x()</script>', $c)[0]->severity);
    }

    // --- geo.answer_first ---

    public function testAnswerFirstAfterHeroH1(): void
    {
        $body = '<header><h1>Titel der Seite</h1></header><main><p>Dies ist ein ganzer Satz mit genug Wörtern für die Prüfung.</p></main>';
        $f = CheckRunner::run(new AnswerFirstCheck(), $body, null, '', false);
        self::assertSame(Severity::Ok, $f[0]->severity);
    }

    public function testAnswerFirstSkipsParagraphsBeforeH1(): void
    {
        $body = '<p>Kurz.</p><h1>Titel</h1><p>Dies ist ein ganzer Satz mit genug Wörtern für die Prüfung.</p>';
        self::assertSame(Severity::Ok, CheckRunner::run(new AnswerFirstCheck(), $body)[0]->severity);
    }

    public function testAnswerFirstWithoutH1UsesMain(): void
    {
        $body = '<p>Dies ist ein ganzer Satz mit genug Wörtern für die Prüfung.</p>';
        self::assertSame(Severity::Ok, CheckRunner::run(new AnswerFirstCheck(), $body)[0]->severity);
    }

    public function testAnswerFirstTooShort(): void
    {
        $f = CheckRunner::run(new AnswerFirstCheck(), '<h1>T</h1><p>Zu kurz.</p>');
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertNull($f[0]->locator);
    }

    public function testAnswerFirstProductPageSublineThenSentence(): void
    {
        $body = '<h1>Produkt</h1><p>Lösung zum Einnehmen</p><p>Das Mittel hilft bei Husten und wird zweimal täglich eingenommen.</p>';
        self::assertSame(Severity::Ok, CheckRunner::run(new AnswerFirstCheck(), $body)[0]->severity);
    }

    public function testAnswerFirstOnlySublineWarns(): void
    {
        $body = '<h1>Produkt</h1><p>Lösung zum Einnehmen</p><ul><li>Punkt</li></ul>';
        self::assertSame(Severity::Warning, CheckRunner::run(new AnswerFirstCheck(), $body)[0]->severity);
    }

    public function testAnswerFirstIgnoresFooterParagraphs(): void
    {
        $body = '<header><h1>Titel</h1></header><main><p>Kurz.</p></main><footer><p>Dies ist ein ganzer Satz mit genug Wörtern für die Prüfung.</p></footer>';
        self::assertSame(Severity::Warning, CheckRunner::run(new AnswerFirstCheck(), $body, null, '', false)[0]->severity);
    }

    public function testAnswerFirstOnlyFirstThreeParagraphs(): void
    {
        $body = '<h1>T</h1><p>Eins.</p><p>Zwei.</p><p>Drei.</p><p>Dies ist ein ganzer Satz mit genug Wörtern für die Prüfung.</p>';
        self::assertSame(Severity::Warning, CheckRunner::run(new AnswerFirstCheck(), $body)[0]->severity);
    }

    public function testAnswerFirstWithoutSentenceEnd(): void
    {
        $f = CheckRunner::run(new AnswerFirstCheck(), '<h1>T</h1><p>Dies ist ein langer Text mit genug Wörtern aber ohne Satzzeichen am Ende</p>');
        self::assertSame(Severity::Warning, $f[0]->severity);
    }

    public function testAnswerFirstWithoutParagraph(): void
    {
        $f = CheckRunner::run(new AnswerFirstCheck(), '<h1>T</h1><ul><li>Punkt</li></ul>');
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertNull($f[0]->locator);
    }

    // --- geo.sections ---

    public function testNoH2IsNa(): void
    {
        self::assertSame(Severity::Na, CheckRunner::run(new SelfContainedSectionsCheck(), '<h1>T</h1><p>Text.</p>')[0]->severity);
    }

    public function testBackReferenceSection(): void
    {
        $body = '<h2>Wirkung</h2><p>Wie oben beschrieben wirkt das Mittel. ' . self::words(50) . '</p>'
            . '<h2>Anwendung</h2><p>Das Mittel wird täglich genommen. ' . self::words(50) . '</p>';
        $f = CheckRunner::run(new SelfContainedSectionsCheck(), $body);
        self::assertCount(1, $f);
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame('Wirkung', $f[0]->locator);
    }

    public function testDeterminerStartIsNoBackReference(): void
    {
        $body = '<h2>A</h2><p>Diese Salbe enthält Wirkstoffe. ' . self::words(50) . '</p>';
        self::assertSame(Severity::Ok, CheckRunner::run(new SelfContainedSectionsCheck(), $body)[0]->severity);
    }

    public function testDiesStartIsBackReference(): void
    {
        $body = '<h2>A</h2><p>Dies zeigt die Wirkung. ' . self::words(50) . '</p>';
        self::assertSame(Severity::Warning, CheckRunner::run(new SelfContainedSectionsCheck(), $body)[0]->severity);
    }

    public function testSubHeadingIsSkippedForBackReference(): void
    {
        $body = '<h2>A</h2><h3>Wie oben erwähnt</h3><p>Das Mittel hilft. ' . self::words(50) . '</p>';
        self::assertSame(Severity::Ok, CheckRunner::run(new SelfContainedSectionsCheck(), $body)[0]->severity);
    }

    public function testShortSectionIsInfo(): void
    {
        $f = CheckRunner::run(new SelfContainedSectionsCheck(), '<h2>Kurz</h2><p>Nur ein paar Wörter hier.</p>');
        self::assertSame(Severity::Info, $f[0]->severity);
        self::assertSame('Kurz', $f[0]->locator);
    }

    public function testSectionsOk(): void
    {
        $body = '<h2>A</h2><p>Das Mittel hilft. ' . self::words(50) . '</p>';
        self::assertSame(Severity::Ok, CheckRunner::run(new SelfContainedSectionsCheck(), $body)[0]->severity);
    }

    // --- geo.jsonld_valid ---

    public function testNoJsonLdIsInfo(): void
    {
        self::assertSame(Severity::Info, CheckRunner::run(new JsonLdValidCheck(), '<p>x</p>')[0]->severity);
    }

    public function testInvalidBlockIsBlocker(): void
    {
        $body = '<p>x</p>' . self::ld('{"@type":"Thing"}') . self::ld('{"name":"<abbr title="x">ARD</abbr>"}');
        $f = CheckRunner::run(new JsonLdValidCheck(), $body);
        self::assertCount(1, $f);
        self::assertSame(Severity::Blocker, $f[0]->severity);
        self::assertSame(2, $f[0]->params['block']);
    }

    public function testEmptyBlockIsInfoNotBlocker(): void
    {
        $f = CheckRunner::run(new JsonLdValidCheck(), self::ld(' '));
        self::assertCount(1, $f);
        self::assertSame(Severity::Info, $f[0]->severity);
    }

    public function testValidJsonLdOk(): void
    {
        self::assertSame(Severity::Ok, CheckRunner::run(new JsonLdValidCheck(), self::ld('{"@type":"Thing"}'))[0]->severity);
    }

    // --- geo.jsonld_type ---

    public function testTypeCheckCases(): void
    {
        self::assertSame(Severity::Na, CheckRunner::run(new JsonLdTypeCheck(), '<p>x</p>')[0]->severity);
        self::assertSame(Severity::Warning, CheckRunner::run(new JsonLdTypeCheck(), self::ld('{"name":"x"}'))[0]->severity);
        self::assertSame(Severity::Ok, CheckRunner::run(new JsonLdTypeCheck(), self::ld('{"@type":"Thing"}'))[0]->severity);
    }

    // --- geo.product_offers ---

    public function testProductWithoutOffers(): void
    {
        $f = CheckRunner::run(new ProductOffersCheck(), self::ld('{"@type":"Product","name":"Salbe"}'));
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame('Salbe', $f[0]->locator);
    }

    public function testProductWithOffersOrReviewIsOk(): void
    {
        $with = self::ld('{"@graph":[{"@type":"Product","name":"A","offers":{"@type":"Offer","price":"1"}},{"@type":"Product","aggregateRating":{"ratingValue":5}}]}');
        self::assertSame(Severity::Ok, CheckRunner::run(new ProductOffersCheck(), $with)[0]->severity);
    }

    public function testNoProductIsNa(): void
    {
        self::assertSame(Severity::Na, CheckRunner::run(new ProductOffersCheck(), self::ld('{"@type":"Thing"}'))[0]->severity);
    }

    // --- geo.publisher ---

    public function testPublisherOnlyOnStartPage(): void
    {
        $body = self::ld('{"@type":"WebSite"}');
        $other = ContextBuilder::create()->build();
        $start = ContextBuilder::create()->with('isStartPage', true)->build();
        self::assertSame(Severity::Na, CheckRunner::run(new PublisherCheck(), $body, $other)[0]->severity);
        self::assertSame(Severity::Warning, CheckRunner::run(new PublisherCheck(), $body, $start)[0]->severity);
        self::assertSame(Severity::Ok, CheckRunner::run(new PublisherCheck(), self::ld('{"@type":"Organization"}'), $start)[0]->severity);
        self::assertSame(Severity::Ok, CheckRunner::run(new PublisherCheck(), self::ld('{"@type":["Thing","MedicalOrganization"]}'), $start)[0]->severity);
        self::assertSame(Severity::Ok, CheckRunner::run(new PublisherCheck(), self::ld('{"@type":"WebSite","publisher":{"@id":"#org"}}'), $start)[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new PublisherCheck(), self::ld('{"name":"<abbr>x</abbr>"'), $start)[0]->severity);
    }

    // --- geo.date ---

    public function testDateDetection(): void
    {
        $date = new DateCheck();
        self::assertSame('seo_audit_geo_date_found', CheckRunner::run($date, '<p>Stand: 12.03.2026</p>')[0]->messageKey);
        self::assertSame('seo_audit_geo_date_found', CheckRunner::run($date, '<p>Zuletzt aktualisiert am 3. März 2026.</p>')[0]->messageKey);
        self::assertSame('seo_audit_geo_date_found', CheckRunner::run($date, '<p>x <time datetime="2026-03-12">gestern</time></p>')[0]->messageKey);
        self::assertSame('seo_audit_geo_date_found', CheckRunner::run($date, self::ld('{"@type":"Article","dateModified":"2026-03-12"}'))[0]->messageKey);
        foreach (['Stand: 11/2026', 'Stand 03/2026', 'Stand: 2026-03', 'Aktualisiert: 03/2026', 'Last updated: March 3, 2026'] as $text) {
            self::assertSame('seo_audit_geo_date_found', CheckRunner::run($date, '<p>' . $text . '</p>')[0]->messageKey, $text);
        }
        self::assertSame('seo_audit_geo_date_missing', CheckRunner::run($date, '<p>Stand die Frage damals noch offen, bis 2023.</p>')[0]->messageKey);
        self::assertSame('seo_audit_geo_date_missing', CheckRunner::run($date, '<p>Stand der Dinge ist unklar, siehe März 2023.</p>')[0]->messageKey);
        self::assertSame('seo_audit_geo_date_missing', CheckRunner::run($date, '<header><time datetime="2026-03-12">x</time></header><main><p>Text.</p></main>', null, '', false)[0]->messageKey);
        $none = CheckRunner::run($date, '<p>Der Standort ist 12.03.2026 geplant, nichts weiter.</p>')[0];
        self::assertSame('seo_audit_geo_date_missing', $none->messageKey);
        self::assertSame(Severity::Info, $none->severity);
    }

    // --- geo.markup_hints ---

    /** @return list<string> */
    private static function hints(string $body, string $head = '', bool $wrapInMain = true): array
    {
        return array_map(
            static fn ($f): string => $f->messageKey,
            CheckRunner::run(new MarkupHintsCheck(), $body, null, $head, $wrapInMain),
        );
    }

    public function testContactHint(): void
    {
        foreach (['<a href="tel:+49 30 123">Anrufen</a>', '<a href="mailto:a@b.de">Mail</a>', '<address>Musterstr. 1</address>'] as $html) {
            $res = CheckRunner::run(new MarkupHintsCheck(), '<p>Text</p>' . $html);
            self::assertCount(1, $res, $html);
            self::assertSame(Severity::Info, $res[0]->severity);
            self::assertSame('seo_audit_geo_markup_hints_contact', $res[0]->messageKey);
        }
    }

    public function testContactInFooterOnlyIsNoHint(): void
    {
        $res = CheckRunner::run(new MarkupHintsCheck(), '<main><p>Text</p></main><footer><a href="tel:+4930123">Tel</a></footer>', null, '', false);
        self::assertCount(1, $res);
        self::assertSame(Severity::Na, $res[0]->severity);
        self::assertSame('seo_audit_geo_markup_hints_none', $res[0]->messageKey);
    }

    public function testHiddenContactIsNoHint(): void
    {
        self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints('<p>Text</p><div hidden><a href="tel:+4930123">Tel</a></div>'));
    }

    public function testContactHintSkippedWithOrganization(): void
    {
        $tel = '<a href="tel:+4930123">Tel</a>';
        foreach (['MedicalOrganization', 'LocalBusiness', 'ContactPoint', 'PostalAddress', 'Person'] as $type) {
            self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints($tel . self::ld('{"@type":"' . $type . '"}')), $type);
        }
    }

    public function testFaqHint(): void
    {
        $two = '<h2>Was kostet das?</h2><p>a</p><h2>Wie lange dauert es? </h2><p>b</p>';
        self::assertSame(['seo_audit_geo_markup_hints_faq'], self::hints($two));
        self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints('<h2>Was kostet das?</h2><p>a</p><h2>Zeiten</h2>'));
        self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints($two . self::ld('{"@type":"FAQPage"}')));
        self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints($two . self::ld('{"@type":"QAPage"}')));
    }

    public function testDateHint(): void
    {
        foreach (['<time datetime="2026-03-12">gestern</time>', 'Am 12.03.2026 war es', 'Am 12. März 2026 war es'] as $html) {
            self::assertSame(['seo_audit_geo_markup_hints_date'], self::hints('<p>' . $html . '</p>'), $html);
        }
        foreach (['NewsArticle', 'Event', 'MusicEvent', 'Article'] as $type) {
            self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints('<p>Am 12.03.2026 war es</p>' . self::ld('{"@type":"' . $type . '"}')), $type);
        }
        self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints('<header><time datetime="2026-03-12">x</time></header><main><p>Text</p></main>', '', false));
    }

    public function testPriceHint(): void
    {
        foreach (['19,90 €', '€ 19,90', '19.90 EUR', '1.299,00 €'] as $price) {
            self::assertSame(['seo_audit_geo_markup_hints_price'], self::hints('<p>Preis: ' . $price . '</p>'), $price);
        }
        self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints('<p>Preis: 19,90 €</p>' . self::ld('{"@type":"Product"}')));
        self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints('<p>Preis: 19,90 €</p>' . self::ld('{"@type":"Offer"}')));
        self::assertSame(['seo_audit_geo_markup_hints_none'], self::hints('<p>Kein Preis, nur 19 Euro-Zeichen.</p>'));
    }

    public function testSeveralHints(): void
    {
        $res = CheckRunner::run(new MarkupHintsCheck(), '<a href="tel:+4930123">Tel</a><p>Nur 19,90 €</p>');
        self::assertCount(2, $res);
        self::assertSame(Severity::Info, $res[0]->severity);
        self::assertSame(Severity::Info, $res[1]->severity);
        self::assertSame(['seo_audit_geo_markup_hints_contact', 'seo_audit_geo_markup_hints_price'], array_map(static fn ($f): string => $f->messageKey, $res));
    }

    public function testHintsNeverCount(): void
    {
        $check = new MarkupHintsCheck();
        self::assertSame('geo.markup_hints', $check->id());
        self::assertSame(Group::Geo, $check->group());
        self::assertSame(0, $check->weight());
        self::assertFalse($check->statusDependent(ContextBuilder::create()->build()));
        foreach ([Severity::Info, Severity::Na] as $severity) {
            self::assertNull(Scorer::score([new CheckOutcome($check->id(), $check->group(), $check->weight(), $severity)]));
        }
    }

    public function testAllChecksAreGeoAndRegistered(): void
    {
        $geo = array_filter(DefaultChecks::all(), static fn (CheckInterface $c): bool => $c->group() === Group::Geo);
        self::assertCount(9, $geo);
    }

    public function testPublisherAcceptsOrganizationAndBusinessSubtypes(): void
    {
        $start = ContextBuilder::create()->with('isStartPage', true)->build();
        foreach (['GovernmentOrganization', 'EducationalOrganization', 'NewsMediaOrganization', 'NGO', 'Corporation', 'OnlineBusiness', 'MedicalBusiness', 'Pharmacy', 'Hospital', 'Store', 'schema:GovernmentOrganization', 'https://schema.org/Pharmacy'] as $type) {
            self::assertSame(Severity::Ok, CheckRunner::run(new PublisherCheck(), self::ld('{"@type":"' . $type . '"}'), $start)[0]->severity, $type);
        }
        self::assertSame(Severity::Warning, CheckRunner::run(new PublisherCheck(), self::ld('{"@type":"Person"}'), $start)[0]->severity);
    }

    public function testAnswerFirstAndSectionsHonourLengthExempt(): void
    {
        $c = ContextBuilder::create()->with('lengthExempt', true)->build();
        $body = '<h1>T</h1><h2>A</h2><p>Kurz.</p>';
        self::assertSame(Severity::Na, CheckRunner::run(new AnswerFirstCheck(), $body, $c)[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new SelfContainedSectionsCheck(), $body, $c)[0]->severity);
    }
}
