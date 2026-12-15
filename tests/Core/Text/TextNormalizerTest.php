<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Text\TextNormalizer;
use SeoAudit\Core\Text\Tokenizer;

final class TextNormalizerTest extends TestCase
{
    public function testSoftHyphenEntityRemoved(): void
    {
        self::assertSame('Fachkreis', TextNormalizer::normalize('Fach&shy;kreis'));
        self::assertSame('Fachkreis', TextNormalizer::normalize("Fach\u{00AD}kreis"));
    }

    public function testNonBreakingHyphenBecomesHyphen(): void
    {
        self::assertSame('Myo-Inositol', TextNormalizer::normalize("Myo\u{2011}Inositol"));
    }

    public function testNbspAndWhitespaceCollapsed(): void
    {
        self::assertSame('a b', TextNormalizer::normalize('a&nbsp; b'));
        self::assertSame('a b c', TextNormalizer::normalize("  a \n\t b\u{00A0}c  "));
    }

    public function testCleanDoesNotDecodeEntities(): void
    {
        self::assertSame('a &lt;b&gt;', TextNormalizer::clean("a &lt;b&gt;\u{00AD}"));
        self::assertSame('a <b>', TextNormalizer::normalize('a &lt;b&gt;'));
    }

    public function testTokenizer(): void
    {
        self::assertSame(['myo-inositol', 'für', 'frauen', 'b12'], Tokenizer::words('Myo-Inositol für Frauen, 2024 - B12!'));
        self::assertSame([], Tokenizer::words('123 - 456'));
    }
}
