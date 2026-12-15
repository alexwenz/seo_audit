<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Kennzahlen der Übersicht (kein rex_*).
 */
final class Kpis
{
    /**
     * @param list<array{state: string, score: ?int, lights: array<string, string>, gain: ?int, openCount: int, current: bool, legacy: bool}> $rows
     *        legacy: geprüft, aber nach alter Bewertung; nur diese zählen als missing
     * @return array{avg: ?int, red: int, total: int, open: int, gain: ?int, missing: int}
     */
    public static function compute(array $rows): array
    {
        $red = 0;
        $open = 0;
        $missing = 0;
        $scores = [];
        $gains = [];
        foreach ($rows as $row) {
            if (in_array('red', $row['lights'], true)) {
                $red++;
            }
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
            'red' => $red,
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
