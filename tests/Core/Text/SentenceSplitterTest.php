<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Text\SentenceSplitter;

final class SentenceSplitterTest extends TestCase
{
    public function testAbbreviationDoesNotSplit(): void
    {
        $s = SentenceSplitter::split('Das ist z. B. ein Test. Und hier der zweite Satz!', 'de');
        self::assertSame(['Das ist z. B. ein Test.', 'Und hier der zweite Satz!'], $s);
    }

    public function testDatesAndNumbers(): void
    {
        self::assertCount(2, SentenceSplitter::split('Am 28.11.2026 um 3.5 Uhr. Dann weiter.', 'de'));
    }

    public function testTitles(): void
    {
        self::assertSame(['Dr. Meier kommt.', 'Prof. Kunz auch.'], SentenceSplitter::split('Dr. Meier kommt. Prof. Kunz auch.', 'de'));
    }

    public function testOrdinalBeforeMonthAndInitials(): void
    {
        self::assertCount(1, SentenceSplitter::split('Am 28. November war es kalt.', 'de'));
        self::assertCount(1, SentenceSplitter::split('Das sagte J. Meier gestern.', 'de'));
    }

    /**
     * @return array<string,array{string}>
     */
    public static function oneSentence(): array
    {
        return [
            ['Nehmen Sie max. 4 Tabletten täglich.'],
            ['Gemäß Art. 6 Abs. 1 lit. a DSGVO ist das erlaubt.'],
            ['Das sagt Dr. med. Anna Schmidt.'],
            ['Der Preis beträgt 10 Euro zzgl. 19 % Steuer.'],
            ['Rufen Sie an unter Tel. 0123 456.'],
            ['Das sagte Hr. Müller gestern.'],
            ['Am 3. Tag der 2. Phase wirkt es.'],
            ['Im 3. Quartal stieg der Umsatz.'],
            ['1. Platz für das Team.'],
            ['Das gilt z. T. auch hier, i. d. R. aber nicht.'],
        ];
    }

    #[DataProvider('oneSentence')]
    public function testStaysOneSentence(string $text): void
    {
        self::assertCount(1, SentenceSplitter::split($text, 'de'));
    }

    public function testControlStillSplits(): void
    {
        self::assertSame(['Das ist gut.', 'Dann weiter.'], SentenceSplitter::split('Das ist gut. Dann weiter.', 'de'));
    }

    public function testNoTerminatorAndEmpty(): void
    {
        self::assertSame(['Liste ohne Punkt'], SentenceSplitter::split('Liste ohne Punkt', 'de'));
        self::assertSame([], SentenceSplitter::split('', 'de'));
        self::assertSame([], SentenceSplitter::split('  ', 'de'));
    }

    public function testQuestionAndEllipsis(): void
    {
        self::assertCount(3, SentenceSplitter::split('Wirklich? Ja… Dann los.', 'de'));
    }

    public function testEnglish(): void
    {
        self::assertCount(2, SentenceSplitter::split('Take e.g. two tablets. Mr. Smith agrees.', 'en'));
    }
}
