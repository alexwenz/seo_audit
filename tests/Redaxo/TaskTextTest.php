<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\TaskText;

final class TaskTextTest extends TestCase
{
    /** @return array<string, array{string, array<string, scalar|null>, string, array{string, string, string}}> */
    public static function details(): array
    {
        return [
            'nichts zu sagen' => ['', [], 'Die Seite hat keinen Titel. Mehr.', ['', '', '']],
            'Text der Seite' => ["  Kurzer \n Titel ", ['min' => 30], 'Der Titel ist zu kurz.', ['Kurzer Titel', '', '']],
            'Text aus den Werten geht vor' => ['bild.jpg', ['alt' => 'IMG 1'], 'Der Alternativtext ist der Dateiname.', ['IMG 1', 'bild.jpg', '']],
            'Datei' => ['foto.jpg', [], 'Dem Bild fehlt der Alternativtext.', ['', 'foto.jpg', '']],
            'Adresse' => ['https://example.org/a?b=1', [], 'x', ['', 'https://example.org/a?b=1', '']],
            'Sprachcodes' => ['en, fr', [], 'x', ['', 'en, fr', '']],
            'Datei steht schon in der Zeile' => ['Seite A', ['0' => 'Seite A'], 'Seite A fehlt.', ['Seite A', '', '']],
            'Zahl dieser Seite' => ['', ['0' => 120, 'min' => 300], 'Die Seite hat nur 120 Wörter. Mehr.', ['', '', 'Die Seite hat nur 120 Wörter.']],
            'nur ein Grenzwert' => ['', ['min' => 300], 'Empfohlen sind 300 Wörter. Mehr.', ['', '', '']],
            'Zahl nach Sprache' => ['', ['0' => 3.5], 'Das sind 3,5 Prozent. Mehr.', ['', '', 'Das sind 3,5 Prozent.']],
        ];
    }

    /**
     * @param array<string, scalar|null> $params
     * @param array{string, string, string} $expected
     */
    #[DataProvider('details')]
    public function testDetail(string $locator, array $params, string $message, array $expected): void
    {
        self::assertSame($expected, array_values(TaskText::detail($locator, $params, $message, 'Startseite', 'de_de')));
    }

    public function testPlaceIsNotRepeatedWhenItIsTheLabel(): void
    {
        self::assertSame(['quote' => '', 'place' => '', 'sentence' => ''], TaskText::detail('foto.jpg', ['0' => 'foto.jpg'], 'Dem Bild „foto.jpg“ fehlt der Alternativtext.', 'foto.jpg', 'de_de'));
    }

    public function testLongTextIsCut(): void
    {
        $detail = TaskText::detail(str_repeat('Wort ', 100), [], 'x', '', 'de_de');

        self::assertLessThanOrEqual(TaskText::MAX + 1, mb_strlen($detail['quote']));
        self::assertStringEndsWith('Wort…', $detail['quote']);
    }

    public function testPerPage(): void
    {
        self::assertSame(3, TaskText::perPage(10, 4));
        self::assertSame(0, TaskText::perPage(1, 4));
        self::assertSame(0, TaskText::perPage(10, 0));
        self::assertSame(0, TaskText::perPage(-5, 1));
    }
}
