<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Check;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\Media\AltCheck;
use SeoAudit\Core\Check\Media\AltQualityCheck;
use SeoAudit\Core\Check\Media\DimensionsCheck;
use SeoAudit\Core\Check\Media\LazyFirstCheck;
use SeoAudit\Core\Check\Media\PdfLinkTextCheck;
use SeoAudit\Core\Check\Media\PdfTitleCheck;
use SeoAudit\Core\Check\Media\VideoMarkupCheck;
use SeoAudit\Core\Pdf\PdfInfo;
use SeoAudit\Tests\Support\InMemoryPdfResolver;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\MediaInfo;
use SeoAudit\Core\Severity;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;
use SeoAudit\Tests\Support\InMemoryMediaResolver;

final class MediaChecksTest extends TestCase
{
    private function ctx(?bool $decorative): CheckContext
    {
        return ContextBuilder::create()->media(new InMemoryMediaResolver([
            '/m/a.jpg' => new MediaInfo('a.jpg', '', $decorative, ''),
        ]))->build();
    }

    public function testAltMissingIsErrorWithMediaTarget(): void
    {
        $f = CheckRunner::run(new AltCheck(), '<img src="/m/a.jpg">', $this->ctx(null));
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame('media:a.jpg', $f[0]->fixTarget);
        self::assertSame('a.jpg', $f[0]->locator);
    }

    public function testAltEmptyDecorativeTrueIsOk(): void
    {
        $f = CheckRunner::run(new AltCheck(), '<img src="/m/a.jpg" alt="">', $this->ctx(true));
        self::assertSame(Severity::Ok, $f[0]->severity);
    }

    public function testAltEmptyDecorativeNullIsInfo(): void
    {
        $f = CheckRunner::run(new AltCheck(), '<img src="/m/a.jpg" alt="">', $this->ctx(null));
        self::assertSame(Severity::Info, $f[0]->severity);
    }

    public function testAltEmptyDecorativeFalseIsError(): void
    {
        $f = CheckRunner::run(new AltCheck(), '<img src="/m/a.jpg" alt="">', $this->ctx(false));
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame('seo_audit_media_alt_empty_content', $f[0]->messageKey);
    }

    public function testAltUnresolvableUsesSrcAndContentTarget(): void
    {
        $f = CheckRunner::run(new AltCheck(), '<img src="/x/unbekannt.png" alt="">');
        self::assertSame(Severity::Info, $f[0]->severity);
        self::assertSame('/x/unbekannt.png', $f[0]->locator);
        self::assertSame('content', $f[0]->fixTarget);
    }

    public function testAltFilledInMediapoolButNotOutputted(): void
    {
        $c = ContextBuilder::create()->media(new InMemoryMediaResolver([
            '/m/a.jpg' => new MediaInfo('a.jpg', 'Eine Frau am Tisch', null, ''),
        ]))->build();
        foreach (['<img src="/m/a.jpg">', '<img src="/m/a.jpg" alt="">'] as $html) {
            $f = CheckRunner::run(new AltCheck(), $html, $c);
            self::assertSame(Severity::Error, $f[0]->severity);
            self::assertSame('seo_audit_media_alt_not_output', $f[0]->messageKey);
            self::assertSame('content', $f[0]->fixTarget);
        }
        // Als dekorativ markiert: kein Fund.
        $c2 = ContextBuilder::create()->media(new InMemoryMediaResolver([
            '/m/a.jpg' => new MediaInfo('a.jpg', 'Text', true, ''),
        ]))->build();
        self::assertSame(Severity::Ok, CheckRunner::run(new AltCheck(), '<img src="/m/a.jpg" alt="">', $c2)[0]->severity);
    }

    public function testWhitespaceMediapoolAltCountsAsEmpty(): void
    {
        $c = ContextBuilder::create()->media(new InMemoryMediaResolver([
            '/m/a.jpg' => new MediaInfo('a.jpg', '   ', null, ''),
        ]))->build();
        $f = CheckRunner::run(new AltCheck(), '<img src="/m/a.jpg" alt="">', $c);
        self::assertSame('seo_audit_media_alt_empty_unknown', $f[0]->messageKey);
        self::assertSame('media:a.jpg', $f[0]->fixTarget);
    }

    public function testAltEmptyInMediapoolStillAsksForMediapoolText(): void
    {
        $f = CheckRunner::run(new AltCheck(), '<img src="/m/a.jpg">', $this->ctx(null));
        self::assertSame('seo_audit_media_alt_missing', $f[0]->messageKey);
        self::assertSame('media:a.jpg', $f[0]->fixTarget);
    }

    public function testAltMissingOnImageNotFromMediapoolPointsToTemplate(): void
    {
        $f = CheckRunner::run(new AltCheck(), '<img src="/x/theme.png">');
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame('seo_audit_media_alt_missing_template', $f[0]->messageKey);
        self::assertSame('content', $f[0]->fixTarget);
    }

    public function testAltOkAndNoImages(): void
    {
        self::assertSame(Severity::Ok, CheckRunner::run(new AltCheck(), '<img src="/m/a.jpg" alt="Eine Frau am Tisch">', $this->ctx(null))[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new AltCheck(), '<p>x</p>')[0]->severity);
    }

    public function testAltQualityFilename(): void
    {
        $f = CheckRunner::run(new AltQualityCheck(), '<img src="/m/a.jpg" alt="a.jpg"><img src="/m/a.jpg" alt="A">', $this->ctx(null));
        self::assertCount(2, $f);
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame('media:a.jpg', $f[0]->fixTarget);
    }

    public function testAltQualityEqualsHeadingOrCaption(): void
    {
        $f = CheckRunner::run(
            new AltQualityCheck(),
            '<h2>Unser Team</h2><img src="/m/a.jpg" alt="Unser Team"><figure><img src="/m/b.jpg" alt="Bei der Arbeit"><figcaption>Bei der Arbeit</figcaption></figure><img src="/m/c.jpg" alt="Etwas anderes">',
            $this->ctx(null),
        );
        self::assertCount(2, $f);
        self::assertSame('seo_audit_media_alt_quality_repeats_text', $f[0]->messageKey);
    }

    public function testAltQualityOkAndNa(): void
    {
        self::assertSame(Severity::Ok, CheckRunner::run(new AltQualityCheck(), '<img src="/m/a.jpg" alt="Eine Frau am Tisch">', $this->ctx(null))[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new AltQualityCheck(), '<p>x</p>')[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new AltQualityCheck(), '<img src="/m/a.jpg" alt="">')[0]->severity);
    }

    public function testAriaHiddenImageNeedsNoAlt(): void
    {
        self::assertSame(Severity::Ok, CheckRunner::run(new AltCheck(), '<div aria-hidden="true"><img src="/x/icon.png"></div>')[0]->severity);
        self::assertSame(Severity::Ok, CheckRunner::run(new AltCheck(), '<img src="/x/icon.png" aria-hidden="true">')[0]->severity);
    }

    public function testAriaHiddenImageStillCountedForDimensions(): void
    {
        $f = CheckRunner::run(new DimensionsCheck(), '<img src="/icon.png" aria-hidden="true">');
        self::assertSame(Severity::Info, $f[0]->severity);
        self::assertSame('/icon.png', $f[0]->locator);
    }

    public function testDimensions(): void
    {
        $f = CheckRunner::run(new DimensionsCheck(), '<img src="/a.jpg" width="10"><img src="/b.jpg" width="10" height="5">');
        self::assertCount(1, $f);
        self::assertSame(Severity::Info, $f[0]->severity);
        self::assertSame('/a.jpg', $f[0]->locator);
        self::assertSame(Severity::Ok, CheckRunner::run(new DimensionsCheck(), '<img src="/b.jpg" width="10" height="5">')[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new DimensionsCheck(), '<p>x</p>')[0]->severity);
    }

    public function testLazyFirst(): void
    {
        self::assertSame(Severity::Warning, CheckRunner::run(new LazyFirstCheck(), '<img src="/a.jpg" loading="lazy"><img src="/b.jpg">')[0]->severity);
        self::assertSame(Severity::Ok, CheckRunner::run(new LazyFirstCheck(), '<img src="/a.jpg"><img src="/b.jpg" loading="lazy">')[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new LazyFirstCheck(), '<p>x</p>')[0]->severity);
    }

    public function testPdfLinkText(): void
    {
        $c = ContextBuilder::create()->media(new InMemoryMediaResolver([
            '/media/info_2026.pdf' => new MediaInfo('info_2026.pdf', '', null, ''),
        ]))->build();
        $f = CheckRunner::run(
            new PdfLinkTextCheck(),
            '<a href="/media/info_2026.pdf">info_2026.pdf</a><a href="/media/andere.PDF?x=1">Preisliste</a>',
            $c,
        );
        self::assertCount(1, $f);
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame('info_2026.pdf', $f[0]->locator);
        self::assertSame('media:info_2026.pdf', $f[0]->fixTarget);
        self::assertSame(Severity::Ok, CheckRunner::run(new PdfLinkTextCheck(), '<a href="/a.pdf">Preisliste</a>')[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new PdfLinkTextCheck(), '<a href="/a.html">x_y.pdf</a>')[0]->severity);
    }

    public function testPdfTitleMissingIsInfoWithMediaTarget(): void
    {
        $c = ContextBuilder::create()->with('pdfs', new InMemoryPdfResolver([
            '/media/no-title.pdf' => new PdfInfo(null),
            '/media/ok.pdf' => new PdfInfo('Packungsbeilage'),
        ]))->build();
        $f = CheckRunner::run(new PdfTitleCheck(), '<a href="/media/no-title.pdf">A</a><a href="/media/ok.pdf">B</a><a href="/media/no-title.pdf">C</a>', $c);
        self::assertCount(1, $f);
        self::assertSame(Severity::Info, $f[0]->severity);
        self::assertSame('no-title.pdf', $f[0]->locator);
        self::assertSame('media:no-title.pdf', $f[0]->fixTarget);
        self::assertSame(0, (new PdfTitleCheck())->weight());
    }

    public function testPdfTitleUncheckableIsInfoNotWarning(): void
    {
        foreach ([PdfInfo::ENCRYPTED, PdfInfo::UNREADABLE, PdfInfo::TOO_LARGE] as $status) {
            $c = ContextBuilder::create()->with('pdfs', new InMemoryPdfResolver(['/media/x.pdf' => new PdfInfo(null, $status)]))->build();
            $f = CheckRunner::run(new PdfTitleCheck(), '<a href="/media/x.pdf">A</a>', $c);
            self::assertSame(Severity::Info, $f[0]->severity);
            self::assertSame('seo_audit_media_pdf_title_unchecked_' . $status, $f[0]->messageKey);
        }
    }

    public function testPdfTitleOkAndNa(): void
    {
        $c = ContextBuilder::create()->with('pdfs', new InMemoryPdfResolver(['/media/ok.pdf' => new PdfInfo('Titel')]))->build();
        self::assertSame(Severity::Ok, CheckRunner::run(new PdfTitleCheck(), '<a href="/media/ok.pdf">A</a>', $c)[0]->severity);
        // Resolver null (Feld nicht gesetzt), keine PDF-Links, nur nicht lokale PDFs
        self::assertSame(Severity::Na, CheckRunner::run(new PdfTitleCheck(), '<a href="/media/ok.pdf">A</a>')[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new PdfTitleCheck(), '<a href="/a.html">A</a>', $c)[0]->severity);
        self::assertSame(Severity::Na, CheckRunner::run(new PdfTitleCheck(), '<a href="https://fremd.test/x.pdf">A</a>', $c)[0]->severity);
    }

    public function testPdfTitleToolArtifact(): void
    {
        foreach ([
            ['GYN1117_Produktflyer_UEA_RZ.indd', 'a.pdf'],
            ['Microsoft Word - 2024-09-de-spc', 'a.pdf'],
            ['Microsoft PowerPoint - Folien', 'a.pdf'],
            ['Bericht.DOCX', 'a.pdf'],
            ['a.pdf', 'a.pdf'],
            ['A', 'a.pdf'],
            ['Katalog_v2', 'katalog_v2.pdf'],
        ] as [$title, $file]) {
            self::assertTrue(PdfTitleCheck::isToolArtifact($title, $file), $title);
        }
        self::assertFalse(PdfTitleCheck::isToolArtifact('Packungsbeilage Muster Balance', 'beipackzettel.pdf'));

        $c = ContextBuilder::create()->with('pdfs', new InMemoryPdfResolver(['/media/x.pdf' => new PdfInfo('GYN1.indd')]))->build();
        $f = CheckRunner::run(new PdfTitleCheck(), '<a href="/media/x.pdf">A</a>', $c);
        self::assertSame(Severity::Info, $f[0]->severity);
        self::assertSame('seo_audit_media_pdf_title_artifact', $f[0]->messageKey);
        self::assertSame('media:x.pdf', $f[0]->fixTarget);
    }

    public function testPdfTitleDedupesByFileName(): void
    {
        $info = new PdfInfo(null);
        $c = ContextBuilder::create()->with('pdfs', new InMemoryPdfResolver(['/media/x.pdf' => $info, '/media/foo/x.pdf?a=1' => $info]))->build();
        $f = CheckRunner::run(new PdfTitleCheck(), '<a href="/media/x.pdf">A</a><a href="/media/foo/x.pdf?a=1">B</a>', $c);
        self::assertCount(1, $f);
    }

    public function testAltFindingCarriesHeadingContext(): void
    {
        $f = CheckRunner::run(new AltCheck(), '<h2>Anwendung</h2><p><img src="/m/a.jpg"></p>', $this->ctx(null));
        self::assertSame('Anwendung', $f[0]->context);
    }


    private static function videoLd(string $json): string
    {
        return '<script type="application/ld+json">' . $json . '</script>';
    }

    public function testYoutubeWithoutMarkupWarns(): void
    {
        $f = CheckRunner::run(new VideoMarkupCheck(), '<iframe src="https://www.youtube-nocookie.com/embed/abc"></iframe>')[0];
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('seo_audit_media_video_markup_warning', $f->messageKey);
        self::assertSame(1, $f->params['count']);
    }

    public function testVideoElementAndVimeoCount(): void
    {
        $f = CheckRunner::run(new VideoMarkupCheck(), '<video src="a.mp4"></video><iframe src="https://player.vimeo.com/video/1"></iframe>')[0];
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame(2, $f->params['count']);
    }

    public function testDataSrcIsFound(): void
    {
        $f = CheckRunner::run(new VideoMarkupCheck(), '<iframe data-src="https://www.youtube.com/embed/abc"></iframe>')[0];
        self::assertSame(Severity::Warning, $f->severity);
    }

    public function testNestedVideoObjectIsOk(): void
    {
        $f = CheckRunner::run(new VideoMarkupCheck(), '<video src="a.mp4"></video>', null, self::videoLd('{"@type":"WebPage","video":{"@type":"VideoObject"}}'))[0];
        self::assertSame(Severity::Ok, $f->severity);
    }

    public function testHiddenVideoIsNa(): void
    {
        self::assertSame(Severity::Na, CheckRunner::run(new VideoMarkupCheck(), '<div hidden><video src="a.mp4"></video></div>')[0]->severity);
    }

    public function testNoVideoIsNa(): void
    {
        self::assertSame(Severity::Na, CheckRunner::run(new VideoMarkupCheck(), '<iframe src="https://example.test/karte"></iframe>')[0]->severity);
    }

    public function testVideoOutsideMainIsNa(): void
    {
        $body = '<main><p>x</p></main><footer><video src="a.mp4"></video></footer>';
        self::assertSame(Severity::Na, CheckRunner::run(new VideoMarkupCheck(), $body, null, '', false)[0]->severity);
    }
    public function testRestrictedPageIsNa(): void
    {
        $c = ContextBuilder::create()->with('restricted', true)->build();
        $f = CheckRunner::run(new VideoMarkupCheck(), '<video src="a.mp4"></video>', $c)[0];
        self::assertSame(Severity::Na, $f->severity);
        self::assertSame('seo_audit_na_restricted', $f->messageKey);
    }

    public function testBackgroundVideoIsIgnored(): void
    {
        $body = '<video src="a.mp4" autoplay muted loop></video>';
        self::assertSame(Severity::Na, CheckRunner::run(new VideoMarkupCheck(), $body)[0]->severity);
        self::assertSame(Severity::Warning, CheckRunner::run(new VideoMarkupCheck(), '<video src="a.mp4" autoplay muted controls></video>')[0]->severity);
    }

    public function testInvalidJsonLdBlockIsNa(): void
    {
        $f = CheckRunner::run(new VideoMarkupCheck(), '<video src="a.mp4"></video>', null, self::videoLd('{"@type": '))[0];
        self::assertSame(Severity::Na, $f->severity);
        self::assertSame('seo_audit_media_video_markup_invalid_block', $f->messageKey);
    }
}
