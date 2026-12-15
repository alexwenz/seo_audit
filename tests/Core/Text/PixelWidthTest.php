<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Text\PixelWidth;

final class PixelWidthTest extends TestCase
{
    public function testNarrowLettersAreNarrowerThanWideOnes(): void
    {
        self::assertLessThan(PixelWidth::title('WWWWWWWWWW'), PixelWidth::title('iiiiiiiiii'));
    }

    public function testEmptyIsZero(): void
    {
        self::assertSame(0, PixelWidth::title(''));
        self::assertSame(0, PixelWidth::description(''));
    }

    public function testTypicalTitleIsInPlausibleRange(): void
    {
        $w = PixelWidth::title(str_repeat('Beispieltitel ', 5));
        self::assertGreaterThan(500, $w);
        self::assertLessThan(750, $w);
    }

    public function testDescriptionIsSmallerFontThanTitle(): void
    {
        self::assertLessThan(PixelWidth::title('Frauengesundheit'), PixelWidth::description('Frauengesundheit'));
    }

    public function testKnownValue(): void
    {
        // "Hi": H 722 + i 222 = 944 Einheiten, bei 20 px 18,88 -> 19
        self::assertSame(19, PixelWidth::title('Hi'));
    }

    public function testUmlautsAndSharpSAreKnownUnknownFallsBackToN(): void
    {
        self::assertSame(PixelWidth::title('a'), PixelWidth::title('ä'));
        self::assertSame(PixelWidth::title('n'), PixelWidth::title('☃'));
        self::assertGreaterThan(PixelWidth::title('s'), PixelWidth::title('ß'));
    }

    public function testSoftHyphenAndTrailingSpaceDoNotCount(): void
    {
        self::assertSame(PixelWidth::title('Fachkreis'), PixelWidth::title("Fach\u{00AD}kreis "));
    }
}
