<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\Readability\ReadingEaseCheck;
use SeoAudit\Core\Text\PassiveDetector;
use SeoAudit\Core\Text\SentenceSplitter;
use SeoAudit\Core\Text\Syllables;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;

/** Englische Lesbarkeit: Silben, Satzteilung, Passiv und Flesch-Stufe. */
final class EnglishReadabilityTest extends TestCase
{
    public function testSyllablesKnownWords(): void
    {
        $expected = [
            'the' => 1, 'readable' => 3, 'simple' => 2, 'table' => 2, 'create' => 2,
            'business' => 2, 'every' => 3, 'beautiful' => 3, 'queue' => 1, 'eyedrops' => 2,
        ];
        $off = [];
        foreach ($expected as $word => $syllables) {
            $actual = Syllables::count($word, 'en');
            self::assertLessThanOrEqual(1, abs($actual - $syllables), $word . ': ' . $actual);
            if ($actual !== $syllables) {
                $off[] = $word;
            }
        }
        self::assertLessThanOrEqual(2, count($off), 'abweichend: ' . implode(', ', $off));
    }

    public function testSentenceSplitWithAbbreviations(): void
    {
        $sentences = SentenceSplitter::split('Use the drops e.g. twice a day. Dr. Smith agrees. Approx. 3.5 ml per dose.', 'en');
        self::assertSame(['Use the drops e.g. twice a day.', 'Dr. Smith agrees.', 'Approx. 3.5 ml per dose.'], $sentences);
    }

    public function testPassive(): void
    {
        self::assertTrue(PassiveDetector::isPassive('The bottle is opened.', 'en'));
        self::assertTrue(PassiveDetector::isPassive('The drops were applied by the doctor.', 'en'));
        self::assertFalse(PassiveDetector::isPassive('She opened the bottle.', 'en'));
        self::assertFalse(PassiveDetector::isPassive('He is interested.', 'en'));
    }

    public function testFleschSimpleText(): void
    {
        $level = self::level('<p>The cat sat on the mat. The dog ran to the door.</p>');
        self::assertContains($level, ['very_easy', 'easy']);
    }

    public function testFleschPackageLeaflet(): void
    {
        // Ein Satz, 44 Wörter, Sprache einer Packungsbeilage.
        $level = self::level('<p>If you experience any undesirable effects, including allergic reactions, persistent abdominal discomfort or unusual irritation of the conjunctiva, discontinue administration of this medicinal product immediately and consult your physician or pharmacist, who will evaluate whether alternative therapeutic options are appropriate for your individual circumstances.</p>');
        self::assertContains($level, ['hard', 'very_hard']);
    }

    private static function level(string $body): string
    {
        $c = ContextBuilder::create()->with('language', 'en')->build();
        $f = CheckRunner::run(new ReadingEaseCheck(), $body, $c);

        return substr($f[0]->messageKey, strlen('seo_audit_readability_reading_ease_'));
    }
}
