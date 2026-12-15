<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Check;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\Content\AbsoluteInternalCheck;
use SeoAudit\Core\Check\Content\BrokenInternalCheck;
use SeoAudit\Core\Check\Content\FilenameTextCheck;
use SeoAudit\Core\Check\Content\H1Check;
use SeoAudit\Core\Check\Content\HeadingOrderCheck;
use SeoAudit\Core\Check\Content\LinkTextCheck;
use SeoAudit\Core\Check\Geo\AnswerFirstCheck;
use SeoAudit\Core\Check\Geo\SelfContainedSectionsCheck;
use SeoAudit\Core\Check\Media\AltCheck;
use SeoAudit\Core\Check\Media\AltQualityCheck;
use SeoAudit\Core\Check\Media\DimensionsCheck;
use SeoAudit\Core\Check\Media\LazyFirstCheck;
use SeoAudit\Core\Check\Media\PdfLinkTextCheck;
use SeoAudit\Core\Check\Media\PdfTitleCheck;
use SeoAudit\Core\Check\Readability\LongParagraphsCheck;
use SeoAudit\Core\Check\Readability\LongSentencesCheck;
use SeoAudit\Core\Check\Readability\PassiveCheck;
use SeoAudit\Core\Check\Readability\SubheadingDistributionCheck;
use SeoAudit\Core\LinkKind;
use SeoAudit\Core\LinkTarget;
use SeoAudit\Core\MediaInfo;
use SeoAudit\Core\Pdf\PdfInfo;
use SeoAudit\Core\Severity;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;
use SeoAudit\Tests\Support\InMemoryLinkResolver;
use SeoAudit\Tests\Support\InMemoryMediaResolver;
use SeoAudit\Tests\Support\InMemoryPdfResolver;

/** Befunde tragen den Slice ihrer Fundstelle (Markierungen aus dem Prüfabruf). */
final class SliceAssignmentTest extends TestCase
{
    private static function s(string $html, int $id = 5): string
    {
        return '<!--seo-audit:slice:' . $id . '-->' . $html . '<!--/seo-audit:slice:' . $id . '-->';
    }

    private static function words(int $n): string
    {
        return implode(' ', array_fill(0, $n, 'Wort')) . '.';
    }

    private static function sentence(int $n): string
    {
        return 'Das ' . implode(' ', array_fill(0, $n - 1, 'Wort')) . '.';
    }

    public function testH1SingleWordAndShort(): void
    {
        self::assertSame(5, CheckRunner::run(new H1Check(), self::s('<h1>Schwangerschaftsdiabetes-Ratgeber</h1>'))[0]->slice);
        self::assertSame(5, CheckRunner::run(new H1Check(), self::s('<h1>Kurz und knapp</h1>'))[0]->slice);
    }

    public function testH1MultipleAndMissingHaveNoSlice(): void
    {
        $f = CheckRunner::run(new H1Check(), self::s('<h1>Erste Hauptüberschrift hier</h1>') . self::s('<h1>Zweite Hauptüberschrift</h1>', 6));
        self::assertSame('seo_audit_content_h1_multiple', $f[0]->messageKey);
        self::assertNull($f[0]->slice);
        $m = CheckRunner::run(new H1Check(), self::s('<h2>Etwas</h2>'));
        self::assertNull($m[0]->slice);
    }

    public function testHeadingOrderFirstAndJump(): void
    {
        $f = CheckRunner::run(new HeadingOrderCheck(), self::s('<h2>Start</h2>'));
        self::assertSame('seo_audit_content_heading_order_first', $f[0]->messageKey);
        self::assertSame(5, $f[0]->slice);

        $j = CheckRunner::run(new HeadingOrderCheck(), self::s('<h1>Haupt</h1><h2>Zwei</h2>', 4) . self::s('<h4>Vier</h4>'));
        self::assertSame('seo_audit_content_heading_order_jump', $j[0]->messageKey);
        self::assertSame(5, $j[0]->slice);
    }

    public function testLinkText(): void
    {
        self::assertSame(5, CheckRunner::run(new LinkTextCheck(), self::s('<a href="/a">Hier</a>'))[0]->slice);
    }

    public function testFilenameTextHeadingAndLink(): void
    {
        $f = CheckRunner::run(new FilenameTextCheck(), self::s('<h2>img1006_website_teaser-klein.png</h2>') . self::s('<a href="/x">mein_text</a>', 6));
        self::assertSame(5, $f[0]->slice);
        self::assertSame(6, $f[1]->slice);
    }

    public function testBrokenInternal(): void
    {
        $links = new InMemoryLinkResolver(['/gone' => new LinkTarget(LinkKind::InternalMissing)]);
        $f = CheckRunner::run(new BrokenInternalCheck(), self::s('<a href="/gone">B</a>'), ContextBuilder::create()->links($links)->build());
        self::assertSame(5, $f[0]->slice);
    }

    public function testAbsoluteInternal(): void
    {
        $c = ContextBuilder::create()->with('ownHosts', ['example.test', 'www.example.test'])->build();
        $f = CheckRunner::run(new AbsoluteInternalCheck(), self::s('<a href="https://example.test/a">A</a>') . self::s('<a href="https://www.example.test/b">B</a>', 6), $c);
        self::assertSame(5, $f[0]->slice);
        self::assertSame(6, $f[1]->slice);
    }

    private function media(?bool $decorative = null): \SeoAudit\Core\CheckContext
    {
        return ContextBuilder::create()->media(new InMemoryMediaResolver([
            '/m/a.jpg' => new MediaInfo('a.jpg', '', $decorative, ''),
        ]))->build();
    }

    public function testAlt(): void
    {
        $f = CheckRunner::run(new AltCheck(), self::s('<img src="/m/a.jpg">'), $this->media());
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testAltQuality(): void
    {
        $f = CheckRunner::run(new AltQualityCheck(), self::s('<img src="/m/a.jpg" alt="a.jpg">'), $this->media());
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testDimensions(): void
    {
        $f = CheckRunner::run(new DimensionsCheck(), self::s('<img src="/a.jpg" width="10">'));
        self::assertSame(Severity::Info, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testLazyFirst(): void
    {
        $f = CheckRunner::run(new LazyFirstCheck(), self::s('<img src="/a.jpg" loading="lazy">') . self::s('<img src="/b.jpg">', 6));
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testPdfLinkText(): void
    {
        $f = CheckRunner::run(new PdfLinkTextCheck(), self::s('<a href="/media/info_2026.pdf">info_2026.pdf</a>'));
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testPdfTitle(): void
    {
        $c = ContextBuilder::create()->with('pdfs', new InMemoryPdfResolver(['/media/no-title.pdf' => new PdfInfo(null)]))->build();
        $f = CheckRunner::run(new PdfTitleCheck(), self::s('<a href="/media/no-title.pdf">A</a>'), $c);
        self::assertSame(5, $f[0]->slice);
    }

    public function testLongParagraphs(): void
    {
        $f = CheckRunner::run(new LongParagraphsCheck(), self::s('<p>Kurz.</p>', 4) . self::s('<p>' . self::words(160) . '</p>'));
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testLongSentencesUsesSliceOfExample(): void
    {
        $long = self::sentence(21) . ' ';
        $short = 'Das ist kurz. ';
        $f = CheckRunner::run(new LongSentencesCheck(), self::s('<p>' . $short . '</p>', 4) . self::s('<p>' . str_repeat($long, 20) . str_repeat($short, 55) . '</p>'));
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testPassiveUsesSliceOfExample(): void
    {
        $passive = 'Der Termin wurde abgesagt. ';
        $active = 'Wir beraten Sie gern. ';
        $f = CheckRunner::run(new PassiveCheck(), self::s('<p>' . str_repeat($active, 10) . '</p>', 4) . self::s('<p>' . str_repeat($passive, 2) . '</p>'));
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testSubheadingDistribution(): void
    {
        $f = CheckRunner::run(new SubheadingDistributionCheck(), self::s('<h2>Abschnitt</h2>') . self::s('<p>' . self::words(320) . '</p>', 6));
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);

        $none = CheckRunner::run(new SubheadingDistributionCheck(), self::s('<p>' . self::words(320) . '</p>', 6));
        self::assertSame(SubheadingDistributionCheck::START_LOCATOR, $none[0]->locator);
        self::assertNull($none[0]->slice);
    }

    public function testSelfContainedSectionsBackrefUsesSliceOfLeadBlock(): void
    {
        $f = CheckRunner::run(new SelfContainedSectionsCheck(), self::s('<h2>Wirkung</h2>') . self::s('<p>Wie oben beschrieben wirkt das Mittel. ' . self::words(50) . '</p>', 6));
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(6, $f[0]->slice);
    }

    public function testSelfContainedSectionsBackrefFallsBackToHeadingSlice(): void
    {
        // Textblock außerhalb jeder Markierung: kein Slice, dann zählt die Überschrift.
        $f = CheckRunner::run(new SelfContainedSectionsCheck(), self::s('<h2>Wirkung</h2>') . '<p>Wie oben beschrieben wirkt das Mittel. ' . self::words(50) . '</p>');
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testSelfContainedSectionsShortUsesHeadingSlice(): void
    {
        $f = CheckRunner::run(new SelfContainedSectionsCheck(), self::s('<h2>Wirkung</h2>') . self::s('<p>Kurz.</p>', 6));
        self::assertSame(Severity::Info, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testAnswerFirstUsesFirstFlowBlock(): void
    {
        $f = CheckRunner::run(new AnswerFirstCheck(), '<h1>T</h1>' . self::s('<p>Zu kurz.</p>'));
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testAnswerFirstReportsSliceOfFirstEvaluatedParagraph(): void
    {
        // Liste in Slice 4 vor der H1; H1 und Einleitung in Slice 5.
        $f = CheckRunner::run(new AnswerFirstCheck(), self::s('<ul><li>Eins</li><li>Zwei</li></ul>', 4) . self::s('<h1>T</h1><p>Zu kurz.</p>'));
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(5, $f[0]->slice);
    }

    public function testAnswerFirstWithoutCandidateHasNoSlice(): void
    {
        $f = CheckRunner::run(new AnswerFirstCheck(), self::s('<h1>T</h1><ul><li>Eins</li></ul>', 4));
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertNull($f[0]->slice);
    }
}
