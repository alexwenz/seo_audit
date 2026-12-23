<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\Display;

final class DisplayTest extends TestCase
{
    public function testBand(): void
    {
        self::assertSame('red', Display::band(49));
        self::assertSame('yellow', Display::band(50));
        self::assertSame('yellow', Display::band(79));
        self::assertSame('green', Display::band(80));
        self::assertSame('grey', Display::band(null));
    }

    public function testSymbol(): void
    {
        self::assertSame('<span class="seo-audit-sym seo-audit-sym--red" aria-hidden="true">✕</span>', Display::symbol('red'));
        self::assertStringContainsString('>!</span>', Display::symbol('yellow'));
        self::assertStringContainsString('>✓</span>', Display::symbol('green'));
        self::assertStringContainsString('>–</span>', Display::symbol('grey'));
        $unknown = Display::symbol('"><script>');
        self::assertStringContainsString('seo-audit-sym--grey', $unknown);
        self::assertStringNotContainsString('script', $unknown);
    }

    public function testRing(): void
    {
        $svg = Display::ring(64, 40);
        self::assertStringContainsString('stroke-dasharray="64 100"', $svg);
        self::assertStringContainsString('seo-audit-ring--yellow', $svg);
        self::assertStringContainsString('aria-hidden="true"', $svg);
        self::assertStringContainsString('focusable="false"', $svg);
        self::assertStringContainsString('width="40"', $svg);
        self::assertStringContainsString('pathLength="100"', $svg);
        self::assertStringContainsString('seo-audit-ring__track', $svg);
        self::assertStringContainsString('seo-audit-ring__value', $svg);
    }

    public function testRingNull(): void
    {
        $svg = Display::ring(null, 24);
        self::assertStringContainsString('--grey', $svg);
        self::assertStringContainsString('seo-audit-ring__track', $svg);
        self::assertStringNotContainsString('seo-audit-ring__value', $svg);
        self::assertStringNotContainsString('stroke-dasharray', $svg);
    }

    public function testRingZeroHasNoValueArc(): void
    {
        $svg = Display::ring(0, 24);
        self::assertStringContainsString('seo-audit-ring--red', $svg);
        self::assertStringContainsString('seo-audit-ring__track', $svg);
        self::assertStringNotContainsString('seo-audit-ring__value', $svg);
        self::assertStringContainsString('stroke-dasharray="1 100"', Display::ring(1, 24));
        self::assertStringContainsString('stroke-dasharray="100 100"', Display::ring(140, 24));
    }

    public function testBreakable(): void
    {
        self::assertSame('augentropfen-<wbr>packung.<wbr>jpg', Display::breakable('augentropfen-packung.jpg'));
        self::assertStringNotContainsString('<b>', Display::breakable('<b>x</b>'));
        self::assertStringContainsString('&lt;b&gt;', Display::breakable('<b>x</b>'));
        self::assertSame(1, substr_count(Display::breakable('BILD20251123ABCDEFGHIJ.JPG'), '<wbr>'));
        self::assertSame('a.', Display::breakable('a.'));
    }

    public function testNumberByLocale(): void
    {
        self::assertSame('12,5', Display::number('12.5', 'de_de'));
        self::assertSame('12,5', Display::number('12.5', 'de_DE'));
        self::assertSame('12.5', Display::number('12.5', 'en_gb'));
        self::assertSame('-0,5', Display::number('-0.5', 'de_de'));
    }

    public function testIntegersUntouched(): void
    {
        self::assertSame('12', Display::number('12', 'de_de'));
        self::assertSame('Seite 1.5 von x', Display::number('Seite 1.5 von x', 'de_de'));
        self::assertSame('1.2.3', Display::number('1.2.3', 'de_de'));
        self::assertSame('', Display::number('', 'de_de'));
    }

    public function testPlural(): void
    {
        self::assertSame('k_one', Display::plural(1, 'k'));
        self::assertSame('k', Display::plural(0, 'k'));
        self::assertSame('k', Display::plural(2, 'k'));
    }

    public function testFirstSentenceUsesAbbreviationsOfLocale(): void
    {
        // „etc.“ ist in beiden Sprachen eine Abkürzung, „bzw.“ nur im Deutschen.
        self::assertSame('Wir bieten A bzw. B an.', Display::firstSentence('Wir bieten A bzw. B an. Rest', 80, 'de_de'));
        self::assertSame('Wir bieten A bzw.', Display::firstSentence('Wir bieten A bzw. B an. Rest', 80, 'en_gb'));
        self::assertSame('Use dr. Smith or approx. ten.', Display::firstSentence('Use dr. Smith or approx. ten. Rest', 80, 'en_gb'));
    }

    public function testFirstSentence(): void
    {
        self::assertSame(
            'Die Seite hat keine Beschreibung.',
            Display::firstSentence('Die Seite hat keine Beschreibung. Fassen Sie sich kurz.')
        );
        self::assertSame(
            'Das Bild „…“ fehlt z. B. hier.',
            Display::firstSentence('Das Bild „{0}“ fehlt z. B. hier. Rest')
        );
        self::assertSame('Ohne Tags.', Display::firstSentence('<p>Ohne <b>Tags</b>.</p> Zweiter.'));

        $long = str_repeat('Wort ', 24); // 120 Zeichen, kein Satzende
        $out = Display::firstSentence($long);
        self::assertLessThanOrEqual(81, mb_strlen($out));
        self::assertStringEndsWith('…', $out);
    }

    public function testCut(): void
    {
        self::assertSame('kurz', Display::cut('kurz', 4));
        self::assertSame('Ein Satz…', Display::cut('Ein Satz, der weitergeht', 12));
        self::assertSame('Zusammen…', Display::cut('Zusammengeschrieben', 8));
        self::assertSame('Über…', Display::cut('Über Äpfel', 7));
    }

    public function testDistribution(): void
    {
        $bar = Display::distribution(['red' => 1, 'yellow' => 0, 'green' => 3]);

        self::assertStringContainsString('aria-hidden="true"', $bar);
        self::assertStringContainsString('class="seo-audit-dist__red" x="0%" width="25%"', $bar);
        self::assertStringContainsString('class="seo-audit-dist__green" x="25%" width="75%"', $bar);
        self::assertStringNotContainsString('yellow', $bar);
        self::assertStringNotContainsString('<rect', Display::distribution([]));
    }

    public function testRingShowsGainAsDashesUpToTheTarget(): void
    {
        self::assertStringNotContainsString('seo-audit-ring__gain', Display::ring(75, 40));
        self::assertStringNotContainsString('seo-audit-ring__gain', Display::ring(null, 40, 10));
        self::assertStringNotContainsString('seo-audit-ring__gain', Display::ring(100, 40, 10));
        foreach ([[75, 17, 92], [0, 60, 60], [90, 1, 91], [95, 20, 100]] as [$score, $gain, $end]) {
            self::assertSame(1, preg_match('/seo-audit-ring__gain"[^>]*stroke-dasharray="([\d. ]+) 100"/', Display::ring($score, 40, $gain), $m));
            self::assertEqualsWithDelta($end, array_sum(array_map(floatval(...), explode(' ', $m[1]))), 0.01);
        }
    }
}
