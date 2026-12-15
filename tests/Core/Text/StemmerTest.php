<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Text\Stemmer\EnglishStemmer;
use SeoAudit\Core\Text\Stemmer\GermanStemmer;
use SeoAudit\Core\Text\Stemmer\NullStemmer;

final class StemmerTest extends TestCase
{
    /**
     * @return array<string,array{string,string}>
     */
    public static function german(): array
    {
        $pairs = [
            'aufeinanderfolgenden' => 'aufeinanderfolg',
            'kategorien' => 'kategori',
            'häuser' => 'haus',
            'kinder' => 'kind',
            'diabetes' => 'diabet',
            'diabetischen' => 'diabet',
            'gesundheit' => 'gesund',
            'frauen' => 'frau',
            'straße' => 'strass',
            'ergebnisse' => 'ergebnis',
            'erkenntnisse' => 'erkenntnis',
            'wissenschaftlich' => 'wissenschaft',
            'übung' => 'ubung',
            'mädchen' => 'madch',
            'gynäkologinnen' => 'gynakologinn',
        ];
        $out = [];
        foreach ($pairs as $in => $expected) {
            $out[$in] = [$in, $expected];
        }

        return $out;
    }

    #[DataProvider('german')]
    public function testGerman(string $word, string $expected): void
    {
        self::assertSame($expected, (new GermanStemmer())->stem($word));
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function english(): array
    {
        $pairs = [
            'running' => 'run',
            'generously' => 'generous',
            'caresses' => 'caress',
            'ponies' => 'poni',
            'ties' => 'tie',
            'cats' => 'cat',
            'agreed' => 'agre',
            'plastered' => 'plaster',
            'motoring' => 'motor',
            'happy' => 'happi',
            'cry' => 'cri',
            'relational' => 'relat',
            'rational' => 'ration',
            'hoping' => 'hope',
            'hopping' => 'hop',
            'skies' => 'sky',
            'dying' => 'die',
            'news' => 'news',
            'agreement' => 'agreement',
            'replacement' => 'replac',
            'hopefulness' => 'hope',
            'generate' => 'generat',
        ];
        $out = [];
        foreach ($pairs as $in => $expected) {
            $out[$in] = [$in, $expected];
        }

        return $out;
    }

    #[DataProvider('english')]
    public function testEnglish(string $word, string $expected): void
    {
        self::assertSame($expected, (new EnglishStemmer())->stem($word));
    }

    public function testNullStemmerKeepsWord(): void
    {
        self::assertSame('diabetes', (new NullStemmer())->stem('diabetes'));
    }

    public function testShortAndEmptyInput(): void
    {
        self::assertSame('', (new GermanStemmer())->stem(''));
        self::assertSame('c', (new GermanStemmer())->stem('c'));
        self::assertSame('is', (new EnglishStemmer())->stem('is'));
    }
}
