<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Text\Syllables;

final class SyllablesTest extends TestCase
{
    public function testGerman(): void
    {
        self::assertSame(5, Syllables::count('Frauengesundheit', 'de'));
        self::assertSame(2, Syllables::count('Eisen', 'de'));
        self::assertSame(3, Syllables::count('Schwangerschaft', 'de'));
        self::assertSame(1, Syllables::count('a', 'de'));
        self::assertSame(2, Syllables::count('Äpfel', 'de'));
    }

    public function testEnglish(): void
    {
        self::assertSame(2, Syllables::count('reading', 'en'));
        self::assertSame(1, Syllables::count('make', 'en'));
        self::assertSame(2, Syllables::count('table', 'en'));
        self::assertSame(1, Syllables::count('the', 'en'));
    }

    public function testMinimumOne(): void
    {
        self::assertSame(1, Syllables::count('', 'de'));
        self::assertSame(1, Syllables::count('Spt', 'de'));
    }
}
