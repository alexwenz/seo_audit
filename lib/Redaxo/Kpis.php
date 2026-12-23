<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Kennzahlen der Übersicht (kein rex_*).
 */
final class Kpis
{
    /** Ergebnis einer Seite, das Schlechteste zuerst */
    public const COLORS = ['red', 'yellow', 'green', 'grey'];

    /**
     * Ergebnis einer Seite über alle Bereiche: Das Schlechteste zählt. Grau heißt ohne Ergebnis.
     * Gleiche Regel wie in CategoryTally, damit Strukturverwaltung und Übersicht dasselbe zählen.
     *
     * @param array<string> $lights
     * @return value-of<self::COLORS>
     */
    public static function color(string $state, array $lights): string
    {
        if ($state === 'ok') {
            foreach (self::COLORS as $color) {
                if (in_array($color, $lights, true)) {
                    return $color;
                }
            }
        }

        return 'grey';
    }

    /**
     * @param list<array{state: string, score: ?int, lights: array<string, string>, gain: ?int, openCount: int, current: bool, legacy: bool}> $rows
     *        legacy: geprüft, aber nach alter Bewertung; nur diese zählen als missing
     * @return array{avg: ?int, red: int, yellow: int, green: int, grey: int, total: int, open: int, gain: ?int, missing: int}
     */
    public static function compute(array $rows): array
    {
        $colors = array_fill_keys(self::COLORS, 0);
        $open = 0;
        $missing = 0;
        $scores = [];
        $gains = [];
        foreach ($rows as $row) {
            $colors[self::color($row['state'], $row['lights'])]++;
            $ok = $row['state'] === 'ok';
            if ($row['current']) {
                $open += $row['openCount'];
                if ($ok && $row['score'] !== null) {
                    $scores[] = $row['score'];
                }
                if ($ok && $row['gain'] !== null) {
                    $gains[] = $row['gain'];
                }
            } elseif ($ok && $row['legacy']) {
                $missing++;
            }
        }

        return [
            'avg' => self::mean($scores),
            'red' => $colors['red'],
            'yellow' => $colors['yellow'],
            'green' => $colors['green'],
            'grey' => $colors['grey'],
            'total' => count($rows),
            'open' => $open,
            'gain' => self::mean($gains),
            'missing' => $missing,
        ];
    }

    /** @param list<int> $values */
    private static function mean(array $values): ?int
    {
        return $values === [] ? null : (int) round(array_sum($values) / count($values));
    }
}
