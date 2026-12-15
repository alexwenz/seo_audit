<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Check;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\Check\Readability\LongParagraphsCheck;
use SeoAudit\Core\Check\Readability\LongSentencesCheck;
use SeoAudit\Core\Check\Readability\PassiveCheck;
use SeoAudit\Core\Check\Readability\ReadingEaseCheck;
use SeoAudit\Core\Check\Readability\SubheadingDistributionCheck;
use SeoAudit\Core\Group;
use SeoAudit\Core\Severity;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;

final class ReadabilityChecksTest extends TestCase
{
    /** Satz mit genau $n Wörtern. */
    private static function sentence(int $n): string
    {
        return 'Das ' . implode(' ', array_fill(0, $n - 1, 'Wort')) . '.';
    }

    private static function words(int $n): string
    {
        return implode(' ', array_fill(0, $n, 'Wort')) . '.';
    }

    public function testLongSentencesWarning(): void
    {
        $body = '<p>' . self::sentence(25) . ' ' . self::sentence(25) . ' Kurz hier. Auch kurz.</p>';
        $f = CheckRunner::run(new LongSentencesCheck(), $body);
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame('50', $f[0]->params['share']);
        self::assertNotNull($f[0]->locator);
        self::assertLessThanOrEqual(81, mb_strlen((string) $f[0]->locator));
    }

    public function testShortTextOk(): void
    {
        $body = '<p>Das ist kurz. Das auch. Und noch ein Satz hier.</p>';
        foreach ([new LongSentencesCheck(), new LongParagraphsCheck(), new SubheadingDistributionCheck(), new PassiveCheck()] as $check) {
            self::assertSame(Severity::Ok, CheckRunner::run($check, $body)[0]->severity, $check->id());
        }
    }

    public function testLongParagraph(): void
    {
        $f = CheckRunner::run(new LongParagraphsCheck(), '<p>' . self::words(160) . '</p><p>Kurz.</p>');
        self::assertCount(1, $f);
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame(160, $f[0]->params['words']);
    }

    public function testHeadingsAreNotParagraphs(): void
    {
        $f = CheckRunner::run(new LongParagraphsCheck(), '<h2>' . self::words(200) . '</h2><p>Kurz.</p>');
        self::assertSame(Severity::Ok, $f[0]->severity);
    }

    public function testSubheadingsWarning(): void
    {
        $f = CheckRunner::run(new SubheadingDistributionCheck(), '<h1>Titel</h1><p>' . self::words(320) . '</p>');
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame('Titel', $f[0]->locator);

        $none = CheckRunner::run(new SubheadingDistributionCheck(), '<p>' . self::words(320) . '</p>');
        self::assertSame(SubheadingDistributionCheck::START_LOCATOR, $none[0]->locator);
    }

    public function testStartLocatorIsMarker(): void
    {
        $none = CheckRunner::run(new SubheadingDistributionCheck(), '<p>' . self::words(320) . '</p>');
        self::assertSame('@start', $none[0]->locator);
    }

    public function testSubheadingsOkWithH2(): void
    {
        $body = '<p>' . self::words(200) . '</p><h2>Zwischen</h2><p>' . self::words(120) . '</p>';
        self::assertSame(Severity::Ok, CheckRunner::run(new SubheadingDistributionCheck(), $body)[0]->severity);
    }

    public function testSubheadingsLocatorIsHeadingBefore(): void
    {
        $body = '<h2>Erster</h2><p>' . self::words(310) . '</p><h2>Zweiter</h2><p>Kurz.</p>';
        $f = CheckRunner::run(new SubheadingDistributionCheck(), $body);
        self::assertCount(1, $f);
        self::assertSame('Erster', $f[0]->locator);
    }

    public function testPassiveShare(): void
    {
        $body = '<p>Der Termin wurde abgesagt. Das Formular wird geprüft. Wir beraten Sie gern. '
            . 'Sie erreichen uns täglich. Die Praxis liegt im Zentrum.</p>';
        $f = CheckRunner::run(new PassiveCheck(), $body);
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame('40', $f[0]->params['share']);
    }

    public function testReadingEaseUsesPoint(): void
    {
        $f = CheckRunner::run(new ReadingEaseCheck(), '<p>Wir beraten Sie gern. Rufen Sie uns an. Die Praxis liegt im Zentrum.</p>');
        self::assertSame(Severity::Info, $f[0]->severity);
        $score = (string) $f[0]->params['score'];
        self::assertMatchesRegularExpression('/^\d{1,3}\.\d$/', $score);
        $value = (float) $score;
        self::assertGreaterThanOrEqual(0, $value);
        self::assertLessThanOrEqual(100, $value);
        self::assertSame(0, (new ReadingEaseCheck())->weight());
    }

    public function testReadingEaseEnglishAndLevels(): void
    {
        $c = ContextBuilder::create()->with('language', 'en')->build();
        $f = CheckRunner::run(new ReadingEaseCheck(), '<p>We help you. Call us today. It is easy.</p>', $c);
        self::assertSame('seo_audit_readability_reading_ease_very_easy', $f[0]->messageKey);
    }

    public function testUnsupportedLanguage(): void
    {
        $c = ContextBuilder::create()->with('language', 'fr')->build();
        foreach (self::checks() as $check) {
            $f = CheckRunner::run($check, '<p>' . self::sentence(30) . '</p>', $c);
            self::assertSame(Severity::Na, $f[0]->severity, $check->id());
            self::assertSame('seo_audit_na_language', $f[0]->messageKey, $check->id());
        }
    }

    public function testNoTextIsNa(): void
    {
        $f = CheckRunner::run(new LongSentencesCheck(), '<img src="a.jpg" alt="">');
        self::assertSame(Severity::Na, $f[0]->severity);
        self::assertSame('seo_audit_na_no_text', $f[0]->messageKey);
    }

    public function testOnlyHeadingTextIsNaForSentenceChecks(): void
    {
        $f = CheckRunner::run(new PassiveCheck(), '<h2>Wurde verschoben</h2>');
        self::assertSame(Severity::Na, $f[0]->severity);
    }

    public function testGroupAndStatusIndependence(): void
    {
        $c = ContextBuilder::create()->build();
        foreach (self::checks() as $check) {
            self::assertSame(Group::Readability, $check->group());
            self::assertFalse($check->statusDependent($c));
        }
    }

    /** @return list<CheckInterface> */
    private static function checks(): array
    {
        return [new LongSentencesCheck(), new LongParagraphsCheck(), new SubheadingDistributionCheck(), new PassiveCheck(), new ReadingEaseCheck()];
    }

    private const ACCORDION_ITEM = '<li><a href="#"><h3>Frage</h3></a><div><p>%s</p><p>%s</p></div></li>';

    public function testLongParagraphsMeasureEachParagraphInAccordionItems(): void
    {
        $body = '<ul>' . sprintf(self::ACCORDION_ITEM, self::words(100), self::words(100)) . '</ul>';
        // Zwei Absätze zu je 100 Wörtern: als ein li-Block wären es 200 Wörter und eine Warnung.
        self::assertSame(Severity::Ok, CheckRunner::run(new LongParagraphsCheck(), $body)[0]->severity);

        $long = '<ul>' . sprintf(self::ACCORDION_ITEM, self::words(160), 'Kurz.') . '</ul>';
        $f = CheckRunner::run(new LongParagraphsCheck(), $long);
        self::assertCount(1, $f);
        self::assertSame(160, $f[0]->params['words']);
    }

    public function testNestedHeadingSplitsSubheadingStretch(): void
    {
        $body = '<h2>Oben</h2><p>' . self::words(200) . '</p><ul><li><a href="#"><h3>Frage</h3></a><div><p>' . self::words(200) . '</p></div></li></ul>';
        // Die verschachtelte h3 beendet den Abschnitt unter der h2: Jeder Abschnitt hat nur 200 Wörter.
        self::assertSame(Severity::Ok, CheckRunner::run(new SubheadingDistributionCheck(), $body)[0]->severity);

        $long = '<h2>Oben</h2><ul><li><a href="#"><h3>Frage</h3></a><div><p>' . self::words(200) . '</p><p>' . self::words(200) . '</p></div></li></ul>';
        $f = CheckRunner::run(new SubheadingDistributionCheck(), $long);
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame('Frage', $f[0]->locator);
    }

    public function testPassiveComparesRoundedShare(): void
    {
        $passive = 'Der Termin wurde abgesagt. ';
        $active = 'Wir beraten Sie gern. ';
        // 2 von 13 = 15,4 %: gerundet 15, erlaubt sind 15, keine Warnung.
        $f = CheckRunner::run(new PassiveCheck(), '<p>' . str_repeat($passive, 2) . str_repeat($active, 11) . '</p>');
        self::assertSame(Severity::Ok, $f[0]->severity);
        // 2 von 12 = 16,7 %: gerundet 17, Warnung.
        $w = CheckRunner::run(new PassiveCheck(), '<p>' . str_repeat($passive, 2) . str_repeat($active, 10) . '</p>');
        self::assertSame(Severity::Warning, $w[0]->severity);
        self::assertSame('17', $w[0]->params['share']);
    }

    public function testLongSentencesComparesRoundedShare(): void
    {
        $long = self::sentence(21) . ' ';
        $short = 'Das ist kurz. ';
        // 19 von 75 = 25,3 %: gerundet 25, erlaubt sind 25, keine Warnung.
        $ok = CheckRunner::run(new LongSentencesCheck(), '<p>' . str_repeat($long, 19) . str_repeat($short, 56) . '</p>');
        self::assertSame(Severity::Ok, $ok[0]->severity);
        // 20 von 75 = 26,7 %: Warnung mit 27.
        $w = CheckRunner::run(new LongSentencesCheck(), '<p>' . str_repeat($long, 20) . str_repeat($short, 55) . '</p>');
        self::assertSame(Severity::Warning, $w[0]->severity);
        self::assertSame('27', $w[0]->params['share']);
    }
}
