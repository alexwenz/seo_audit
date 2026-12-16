<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\Kpis;

final class KpisTest extends TestCase
{
    /** @return array<string, mixed> */
    private function row(string $state, ?int $score, array $lights, ?int $gain, int $open, bool $current, ?bool $legacy = null): array
    {
        // Ohne Angabe: nicht aktuell heißt nach alter Bewertung geprüft.
        return ['state' => $state, 'score' => $score, 'lights' => $lights, 'gain' => $gain, 'openCount' => $open, 'current' => $current, 'legacy' => $legacy ?? !$current];
    }

    public function testMixed(): void
    {
        $rows = [
            $this->row('ok', 40, ['a' => 'red', 'b' => 'green'], 10, 3, true),
            $this->row('ok', 90, ['a' => 'green'], 0, 0, true),
            $this->row('redirect', null, [], null, 0, true),
            $this->row('ok', 70, ['a' => 'yellow'], 5, 2, false),
        ];
        // total: 4 Zeilen.
        // red: nur Zeile 1 hat ein rotes Licht = 1.
        // avg: ok + score + current = 40 und 90 -> (40 + 90) / 2 = 65.
        // open: aktuelle Zeilen 3 + 0 + 0 = 3 (die veraltete Zeile 4 zählt nicht).
        // gain: aktuelle ok-Zeilen mit Gewinn 10 und 0 -> 10 / 2 = 5.
        // missing: ok und nicht aktuell = Zeile 4 = 1.
        self::assertSame(
            ['avg' => 65, 'red' => 1, 'yellow' => 1, 'green' => 1, 'grey' => 1, 'total' => 4, 'open' => 3, 'gain' => 5, 'missing' => 1],
            Kpis::compute($rows)
        );
    }

    public function testColorIsTheWorstArea(): void
    {
        self::assertSame('red', Kpis::color('ok', ['green', 'yellow', 'red']));
        self::assertSame('yellow', Kpis::color('ok', ['green', 'yellow', 'grey']));
        self::assertSame('green', Kpis::color('ok', ['green', 'grey']));
        self::assertSame('grey', Kpis::color('ok', ['grey', '']));
        // Nicht abrufbar oder weitergeleitet: ohne Ergebnis, auch mit alten Ampeln.
        self::assertSame('grey', Kpis::color('redirect', ['red']));
    }

    public function testOldRows(): void
    {
        $rows = [
            $this->row('ok', 50, [], 4, 2, false),
            $this->row('ok', 60, [], 6, 1, false),
        ];
        $k = Kpis::compute($rows);
        self::assertNull($k['avg']);
        self::assertNull($k['gain']);
        self::assertSame(2, $k['missing']);
        self::assertSame(0, $k['open']);
    }

    public function testNeverCheckedRowIsNotMissing(): void
    {
        // Nur vorgemerkt oder nur mit Keyword angelegt: state ok, score_version 0, checked_at leer.
        $rows = [
            $this->row('ok', null, [], null, 0, false, false),
            $this->row('ok', 60, [], 6, 1, false, true),
            $this->row('ok', 80, [], 2, 1, true, false),
        ];
        $k = Kpis::compute($rows);
        self::assertSame(1, $k['missing']);
        self::assertSame(3, $k['total']);
        self::assertSame(80, $k['avg']);
        self::assertSame(1, $k['open']);
    }

    public function testEmpty(): void
    {
        $k = Kpis::compute([]);
        self::assertNull($k['avg']);
        self::assertNull($k['gain']);
        self::assertSame(0, $k['total']);
        self::assertSame(0, $k['missing']);
    }
}
