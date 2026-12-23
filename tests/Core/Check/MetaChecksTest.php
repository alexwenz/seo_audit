<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Check;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\Check\Meta\DescriptionCheck;
use SeoAudit\Core\Check\Meta\DescriptionUniqueCheck;
use SeoAudit\Core\Check\Meta\HtmlLangCheck;
use SeoAudit\Core\Check\Meta\TitleCheck;
use SeoAudit\Core\Check\Meta\TitleUniqueCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\OtherPages;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\PixelWidth;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;
use SeoAudit\Tests\Support\InMemorySiteIndex;

final class MetaChecksTest extends TestCase
{
    private function run1(CheckInterface $check, string $head, ?CheckContext $c = null, string $htmlAttrs = ' lang="de"'): Finding
    {
        $html = '<!doctype html><html' . $htmlAttrs . '><head>' . $head . '</head><body><main><p>x</p></main></body></html>';
        $doc = Document::fromHtml($html);
        $res = $check->run($doc, $doc->main(null), new PageSnapshot('https://example.test/seite', $html, 200), $c ?? ContextBuilder::create()->build());
        self::assertCount(1, $res);
        CheckRunner::assertKeys($res);

        return $res[0];
    }

    public function testTitleMissingIsBlocker(): void
    {
        $f = $this->run1(new TitleCheck(), '');
        self::assertSame(Severity::Blocker, $f->severity);
        self::assertSame(FixTarget::SEO_META, $f->fixTarget);
        self::assertSame('seo_audit_meta_title_missing', $f->messageKey);
    }

    public function testTitleTooLongWarning(): void
    {
        $f = $this->run1(new TitleCheck(), '<title>' . substr(str_repeat('Wort ', 25), 0, 120) . '</title>');
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('seo_audit_meta_title_too_long', $f->messageKey);
        self::assertArrayHasKey('pixel', $f->params);
        self::assertSame(119, $f->params['chars']); // trailing blank is trimmed
    }

    public function testTitleTooShortWarning(): void
    {
        $f = $this->run1(new TitleCheck(), '<title>Hi</title>');
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('seo_audit_meta_title_too_short', $f->messageKey);
    }

    public function testTitleOk(): void
    {
        $f = $this->run1(new TitleCheck(), '<title>Muster Pharma - Arzneimittel aus Erfahrung</title>');
        self::assertSame(Severity::Ok, $f->severity);
    }

    public function testTitleUniqueWarningWithLabels(): void
    {
        $site = new InMemorySiteIndex(titles: ['Gleich' => [new PageRef('article', 2, 1, 'Start'), new PageRef('article', 3, 1, 'Kontakt')]]);
        $f = $this->run1(new TitleUniqueCheck(), '<title>Gleich</title>', ContextBuilder::create()->site($site)->build());
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('Start, Kontakt', $f->locator);
        self::assertSame(2, $f->params['count']);
        self::assertSame(['article:0:2:1', 'article:0:3:1'], $f->pages);
    }

    public function testDuplicatesStoreOnlySomeOfManyPages(): void
    {
        $pages = array_map(static fn (int $id): PageRef => new PageRef(PageRef::TYPE_URL, $id, 1, 'Gleich', 3), range(1, OtherPages::LIMIT + 5));
        $site = new InMemorySiteIndex(titles: ['Gleich' => $pages], descriptions: ['Gleich' => $pages]);
        $c = ContextBuilder::create()->site($site)->build();
        foreach ([$this->run1(new TitleUniqueCheck(), '<title>Gleich</title>', $c), $this->run1(new DescriptionUniqueCheck(), '<meta name="description" content="Gleich">', $c)] as $f) {
            self::assertSame(OtherPages::LIMIT + 5, $f->params['count']);
            self::assertCount(OtherPages::LIMIT, (array) $f->pages);
            self::assertSame('url:3:1:1', $f->pages[0] ?? null);
            self::assertStringEndsWith('Gleich, …', (string) $f->locator);
        }
    }

    public function testTitleUniqueOk(): void
    {
        self::assertSame(Severity::Ok, $this->run1(new TitleUniqueCheck(), '<title>Einmalig</title>')->severity);
    }

    public function testTitleUniqueNaWithoutTitle(): void
    {
        self::assertSame(Severity::Na, $this->run1(new TitleUniqueCheck(), '')->severity);
    }

    public function testDescriptionMissingIsError(): void
    {
        $f = $this->run1(new DescriptionCheck(), '');
        self::assertSame(Severity::Error, $f->severity);
        self::assertSame(FixTarget::SEO_META, $f->fixTarget);
    }

    public function testDescriptionMissingCarriesDraftFromIntro(): void
    {
        $intro = 'Muster Pharma liefert Arzneimittel aus Erfahrung und begleitet Fachkreise bei der Versorgung ihrer Patientinnen und Patienten.';
        $html = '<!doctype html><html lang="de"><head><title>T</title></head><body><main><h1>Start</h1><p>' . $intro . '</p></main></body></html>';
        $doc = Document::fromHtml($html);
        $res = (new DescriptionCheck())->run($doc, $doc->main(null), new PageSnapshot('https://example.test/seite', $html, 200), ContextBuilder::create()->build());
        self::assertSame($intro, $res[0]->draft);
        self::assertSame(FixTarget::SEO_META, $res[0]->fixTarget);
    }

    public function testDescriptionDraftStaysWithinPixelLimit(): void
    {
        $intro = trim(str_repeat('MWMWMWMW ', 25));
        self::assertGreaterThan(155, mb_strlen($intro));
        $html = '<!doctype html><html lang="de"><head><title>T</title></head><body><main><h1>Start</h1><p>' . $intro . '</p></main></body></html>';
        $doc = Document::fromHtml($html);
        $c = ContextBuilder::create()->build();
        $draft = (new DescriptionCheck())->run($doc, $doc->main(null), new PageSnapshot('https://example.test/seite', $html, 200), $c)[0]->draft;
        self::assertNotNull($draft);
        self::assertLessThanOrEqual($c->thresholds->descMaxPx, PixelWidth::description($draft));
        self::assertLessThan(155, mb_strlen($draft));
        self::assertStringStartsWith(rtrim($draft, '…'), $intro);
    }

    public function testDescriptionMissingWithoutIntroHasNoDraft(): void
    {
        self::assertNull($this->run1(new DescriptionCheck(), '')->draft);
    }

    public function testTitleDuplicateCarriesH1Draft(): void
    {
        $site = new InMemorySiteIndex(titles: ['Gleich' => [new PageRef('article', 2, 1, 'Start')]]);
        $html = '<!doctype html><html lang="de"><head><title>Gleich</title></head><body><header><h1> Unsere Leistungen </h1></header><main><p>x</p></main></body></html>';
        $doc = Document::fromHtml($html);
        $res = (new TitleUniqueCheck())->run($doc, $doc->main(null), new PageSnapshot('https://example.test/seite', $html, 200), ContextBuilder::create()->site($site)->build());
        self::assertSame('Unsere Leistungen', $res[0]->draft);
    }

    public function testTitleDraftSkippedWhenH1MatchesTitle(): void
    {
        $site = new InMemorySiteIndex(titles: ['Unsere Leistungen | Muster' => [new PageRef('article', 2, 1, 'Start')]]);
        foreach (['<h1>Unsere  leistungen</h1>', '<h1>Unsere Leistungen</h1>', ''] as $h1) {
            $html = '<!doctype html><html lang="de"><head><title>Unsere Leistungen | Muster</title></head><body><main>' . $h1 . '<p>x</p></main></body></html>';
            $doc = Document::fromHtml($html);
            $res = (new TitleUniqueCheck())->run($doc, $doc->main(null), new PageSnapshot('https://example.test/seite', $html, 200), ContextBuilder::create()->site($site)->build());
            self::assertSame('seo_audit_meta_title_unique_duplicate', $res[0]->messageKey);
            self::assertNull($res[0]->draft, $h1);
        }
    }

    public function testDescriptionTooShortAndTooLong(): void
    {
        $short = $this->run1(new DescriptionCheck(), '<meta name="description" content="Kurz.">');
        self::assertSame('seo_audit_meta_description_too_short', $short->messageKey);
        $long = $this->run1(new DescriptionCheck(), '<meta name="description" content="' . str_repeat('Ein Satz mit Text. ', 30) . '">');
        self::assertSame(Severity::Warning, $long->severity);
        self::assertSame('seo_audit_meta_description_too_long', $long->messageKey);
    }

    public function testDescriptionOk(): void
    {
        $d = str_repeat('Wir erklären, was die Seite bietet. ', 4);
        self::assertSame(Severity::Ok, $this->run1(new DescriptionCheck(), '<meta name="description" content="' . $d . '">')->severity);
    }

    public function testDescriptionUniqueCases(): void
    {
        $site = new InMemorySiteIndex(descriptions: ['Doppelt' => [new PageRef('article', 2, 1, 'Start')]]);
        $c = ContextBuilder::create()->site($site)->build();
        $dup = $this->run1(new DescriptionUniqueCheck(), '<meta name="description" content="Doppelt">', $c);
        self::assertSame(Severity::Warning, $dup->severity);
        self::assertSame('Start', $dup->locator);
        self::assertSame(Severity::Ok, $this->run1(new DescriptionUniqueCheck(), '<meta name="description" content="Eigen">', $c)->severity);
        self::assertSame(Severity::Na, $this->run1(new DescriptionUniqueCheck(), '', $c)->severity);
    }

    public function testDuplicatesOnOfflinePageAreOnlyANote(): void
    {
        $other = [new PageRef('article', 2, 1, 'Original')];
        $site = new InMemorySiteIndex(titles: ['Gleich' => $other], descriptions: ['Doppelt' => $other]);
        $html = '<!doctype html><html lang="de"><head><title>Gleich</title><meta name="description" content="Doppelt"></head><body><main><p>x</p></main></body></html>';
        $doc = Document::fromHtml($html);
        $page = new PageSnapshot('https://example.test/seite', $html, 200);
        $c = ContextBuilder::create()->site($site)->with('offline', true)->build();
        foreach ([new TitleUniqueCheck(), new DescriptionUniqueCheck()] as $check) {
            $res = $check->run($doc, $doc->main(null), $page, $c);
            CheckRunner::assertKeys($res);
            // Das Ok hält das Gewicht in der Rechnung: Die Dublette kostet nichts, auch nicht über einen kleineren Nenner.
            self::assertSame([Severity::Ok, Severity::Info], array_map(static fn (Finding $f): Severity => $f->severity, $res), $check->id());
            self::assertSame('Original', $res[1]->locator);
        }
    }

    public function testOfflinePageWithoutDuplicateIsPlainOk(): void
    {
        $c = ContextBuilder::create()->with('offline', true)->build();
        self::assertSame('seo_audit_meta_title_unique_ok', $this->run1(new TitleUniqueCheck(), '<title>Einmalig</title>', $c)->messageKey);
        self::assertSame('seo_audit_meta_description_unique_ok', $this->run1(new DescriptionUniqueCheck(), '<meta name="description" content="Eigen">', $c)->messageKey);
    }

    public function testHtmlLangMissingIsError(): void
    {
        self::assertSame(Severity::Error, $this->run1(new HtmlLangCheck(), '', null, '')->severity);
    }

    public function testHtmlLangMismatchIsError(): void
    {
        $f = $this->run1(new HtmlLangCheck(), '', ContextBuilder::create()->with('clangCode', 'en')->build(), ' lang="de-DE"');
        self::assertSame(Severity::Error, $f->severity);
        self::assertSame('seo_audit_meta_html_lang_wrong', $f->messageKey);
    }

    public function testHtmlLangRegionVariantOk(): void
    {
        $f = $this->run1(new HtmlLangCheck(), '', ContextBuilder::create()->with('clangCode', 'DE')->build(), ' lang="de_at"');
        self::assertSame(Severity::Ok, $f->severity);
    }

    public function testMetadata(): void
    {
        $c = ContextBuilder::create()->build();
        $expected = [
            'meta.title' => [new TitleCheck(), 5],
            'meta.title_unique' => [new TitleUniqueCheck(), 2],
            'meta.description' => [new DescriptionCheck(), 4],
            'meta.description_unique' => [new DescriptionUniqueCheck(), 2],
            'meta.html_lang' => [new HtmlLangCheck(), 2],
        ];
        foreach ($expected as $id => [$check, $w]) {
            self::assertSame($id, $check->id());
            self::assertSame($w, $check->weight());
            self::assertFalse($check->statusDependent($c));
        }
    }
}
