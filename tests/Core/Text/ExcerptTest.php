<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Text\Excerpt;

final class ExcerptTest extends TestCase
{
    public function testShortTextReturnedWhole(): void
    {
        $text = str_repeat('abcde ', 19) . 'Ende!!';
        self::assertSame(120, mb_strlen($text));
        self::assertSame($text, Excerpt::description($text));
    }

    public function testTooShortGivesNull(): void
    {
        self::assertNull(Excerpt::description(str_repeat('a', 39) . '.'));
    }

    public function testCutsAtLastSentenceEnd(): void
    {
        $one = 'Wort ' . str_repeat('wort ', 12) . 'ende.';          // 70 Zeichen, Satzende bei 70
        $two = 'Wort ' . str_repeat('wort ', 12) . 'zwei.';          // Satzende bei 141
        $text = $one . ' ' . $two . ' ' . 'Dritter ' . str_repeat('dritter ', 10) . 'Satz.';
        self::assertGreaterThan(220, mb_strlen($text));
        $result = Excerpt::description($text);
        self::assertSame($one . ' ' . $two, $result);
        self::assertStringEndsNotWith('…', $result);
    }

    public function testCutsAtWordBoundaryWithEllipsis(): void
    {
        $text = trim(str_repeat('Wortkette ', 30));
        $result = Excerpt::description($text);
        self::assertLessThanOrEqual(155, mb_strlen($result));
        self::assertStringEndsWith('Wortkette…', $result);
    }

    public function testTinyFirstSentenceFallsBackToWordBoundary(): void
    {
        $text = 'Kurz gesagt. ' . str_repeat('Wortkette ', 30);
        $result = Excerpt::description($text);
        self::assertStringEndsWith('…', $result);
        self::assertGreaterThan(100, mb_strlen($result));
    }

    public function testCollapsesWhitespace(): void
    {
        $result = Excerpt::description("Erste  Zeile\n\nzweite   Zeile mit genug Text für den Entwurf der Beschreibung.");
        self::assertSame('Erste Zeile zweite Zeile mit genug Text für den Entwurf der Beschreibung.', $result);
    }

    public function testWordBoundaryCutKeepsCyrillicWordEndingValid(): void
    {
        // „вектор“ endet auf „р“ (Bytes D1 80): ein bytebasiertes rtrim() mit dem Gedankenstrich in der Liste würde das Wort zerschneiden.
        $text = trim(str_repeat('вектор ', 30));
        self::assertGreaterThan(155, mb_strlen($text));
        $result = Excerpt::description($text, language: 'ru');
        self::assertNotNull($result);
        self::assertTrue(mb_check_encoding($result, 'UTF-8'));
        self::assertSame('…', mb_substr($result, -1));
        self::assertStringEndsWith('вектор…', $result);
    }

    public function testReturnsNullWhenCutLeavesLessThanMinimum(): void
    {
        self::assertNull(Excerpt::description('Ein ' . str_repeat('x', 160)));
    }

    public function testShortParagraphEndingInColonHasNoDraft(): void
    {
        self::assertNull(Excerpt::description('Mehr zu unseren Präparaten, Wirkstoffen und Lieferbedingungen erfahren Sie hier:'));
    }

    /** @return array<string, array{string}> */
    public static function abbreviationProvider(): array
    {
        $lead = 'Muster Pharma vertreibt seit 2010 Präparate in Deutschland und Österreich, ';
        $tail = ' Antibiotika, Onkologika und Mittel für Kliniken und Apotheken in ganz Europa.';

        return [
            'u. a.' => [$lead . 'u. a.' . $tail],
            'z.B.' => [$lead . 'z.B.' . $tail],
            'ca.' => [$lead . 'ca. 5 mg Wirkstoff je Tablette für' . $tail],
            'Nr. 1.' => [$lead . 'als Nr. 1.' . $tail],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('abbreviationProvider')]
    public function testNeverEndsOnAbbreviation(string $text): void
    {
        self::assertGreaterThan(155, mb_strlen($text));
        $result = Excerpt::description($text);
        self::assertLessThanOrEqual(155, mb_strlen($result));
        self::assertDoesNotMatchRegularExpression('/(u\. a\.|z\.B\.|ca\.|Nr\.|Nr\. 1\.)$/u', $result);
        self::assertTrue(str_ends_with($result, '…') || str_ends_with($result, 'Europa.'), $result);
    }
}
