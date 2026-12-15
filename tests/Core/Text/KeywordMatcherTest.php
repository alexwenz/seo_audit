<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Text\KeywordMatcher;

final class KeywordMatcherTest extends TestCase
{
    private function de(): KeywordMatcher
    {
        return new KeywordMatcher('de');
    }

    public function testCompoundMatches(): void
    {
        self::assertTrue($this->de()->contains('Schwangerschaftsdiabetes erkennen', 'Diabetes'));
    }

    public function testDerivedWordFormMatches(): void
    {
        self::assertTrue($this->de()->contains('bei diabetischen Patientinnen', 'Diabetes'));
    }

    public function testSimilarButDifferentWordDoesNotMatch(): void
    {
        self::assertFalse($this->de()->contains('Inositol hilft', 'Insulin'));
    }

    public function testFemininePluralMatches(): void
    {
        self::assertTrue($this->de()->contains('für Gynäkologinnen', 'Gynäkologin'));
    }

    public function testNonBreakingHyphenMatchesHyphen(): void
    {
        self::assertTrue($this->de()->contains("Myo\u{2011}Inositol täglich", 'Myo-Inositol'));
    }

    public function testSpecialCharactersInKeywordAreHarmless(): void
    {
        self::assertTrue($this->de()->contains('C++ lernen', 'C++'));
        self::assertFalse($this->de()->contains('Cremes lernen', 'C++'));
        self::assertFalse($this->de()->contains('Text', '/(['));
    }

    public function testWordsInDifferentSentencesDoNotMatch(): void
    {
        self::assertFalse($this->de()->contains('Diabetes. In der Schwangerschaft', 'Schwangerschaft Diabetes'));
        self::assertFalse($this->de()->contains("Diabetes\nIn der Schwangerschaft", 'Schwangerschaft Diabetes'));
        self::assertTrue($this->de()->contains('Diabetes in der Schwangerschaft', 'Schwangerschaft Diabetes'));
    }

    public function testCountCountsSentencesWithSynonyms(): void
    {
        self::assertSame(3, $this->de()->count('Diabetes hier. Und Zucker dort. Diabetes.', 'Diabetes', ['Zucker']));
    }

    public function testNoDoubleCountPerSentence(): void
    {
        self::assertSame(1, $this->de()->count('Diabetes und Zucker sind ein Thema.', 'Diabetes', ['Zucker']));
    }

    public function testEmptyKeywordOrTextMatchesNothing(): void
    {
        self::assertFalse($this->de()->contains('Text', ''));
        self::assertFalse($this->de()->contains('', 'Diabetes'));
        self::assertSame(0, $this->de()->count('Text', '  ', ['']));
    }

    public function testEnglishAndUnknownLanguage(): void
    {
        self::assertTrue((new KeywordMatcher('en'))->contains('She was running daily', 'run'));
        self::assertFalse((new KeywordMatcher('fr'))->contains('She was running daily', 'runs'));
        self::assertTrue((new KeywordMatcher('fr'))->contains('Le diabète', 'diabète'));
    }

    public function testShortStemMustBeEqualNotContained(): void
    {
        self::assertFalse($this->de()->contains('Kaffee und Tee', 'Ei'));
        self::assertTrue($this->de()->contains('Ei und Tee', 'Ei'));
    }

    public function testShortKeywordsDoNotHitInsideOtherWords(): void
    {
        self::assertFalse($this->de()->contains('Der Preis ist hoch', 'Eisen'));
        self::assertFalse($this->de()->contains('Eine Reise', 'Eisen'));
        self::assertFalse($this->de()->contains('Zum Beispiel', 'Eisen'));
        self::assertTrue($this->de()->contains('Bei Eisenmangel hilft', 'Eisen'));
        self::assertFalse($this->de()->contains('Es ist warm', 'Arm'));
        self::assertFalse($this->de()->contains('Die Beratung', 'Rat'));
        self::assertFalse($this->de()->contains('Ein Präparat', 'Rat'));
    }

    public function testStopwordsInKeywordPhrases(): void
    {
        self::assertTrue($this->de()->contains('In der Schwangerschaft kann Diabetes auftreten.', 'Diabetes in der Schwangerschaft'));
        self::assertFalse($this->de()->contains('Diabetes oder andere Leiden', 'Diabetes der'));
    }

    public function testHyphenatedKeywordMatchesSpacedAndClosedForms(): void
    {
        self::assertTrue($this->de()->contains('Myo Inositol täglich', 'Myo-Inositol'));
        self::assertTrue($this->de()->contains('Myoinositol täglich', 'Myo-Inositol'));
        self::assertTrue($this->de()->contains('Diabetes-Risiko', 'Diabetes'));
    }

    public function testLocaleStyleLanguageCode(): void
    {
        self::assertTrue((new KeywordMatcher('de_DE'))->contains('diabetischen', 'Diabetes'));
    }
}
