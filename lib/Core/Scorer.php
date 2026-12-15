<?php

declare(strict_types=1);

namespace SeoAudit\Core;

final class Scorer
{
    /** Version der Rechnung; gespeichertes 0 bedeutet alte Rechnung ohne Hebel. */
    public const VERSION = 3;

    /** Ein Blocker deckelt die Punktzahl hierauf (rot). */
    public const BLOCKER_CAP = 49;

    /** Ein offener Fehler deckelt die Punktzahl hierauf: grün gibt es nur ohne Fehler. */
    public const ERROR_CAP = 79;

    /** Ab so vielen gezählten Prüfungen bekommt ein Bereich eine Zahl; darunter nur die Ampel. */
    public const MIN_AREA_CHECKS = 3;

    /**
     * @param list<CheckOutcome> $outcomes
     * @return array{seo: string, readability: string, geo: string}
     */
    public static function lights(array $outcomes): array
    {
        $worst = [];
        foreach (Area::cases() as $area) {
            $worst[$area->value] = Severity::Na;
        }
        foreach ($outcomes as $o) {
            $key = $o->group->area()->value;
            $worst[$key] = Severity::worst($worst[$key], $o->worst);
        }

        $light = static fn (Severity $s): string => match ($s) {
            Severity::Blocker, Severity::Error => 'red',
            Severity::Warning => 'yellow',
            Severity::Ok => 'green',
            default => 'grey',
        };

        return [
            'seo' => $light($worst[Area::Seo->value]),
            'readability' => $light($worst[Area::Readability->value]),
            'geo' => $light($worst[Area::Geo->value]),
        ];
    }

    /** @param list<CheckOutcome> $outcomes */
    public static function score(array $outcomes): ?int
    {
        $points = 0.0;
        $total = 0;
        $blocker = false;
        $error = false;
        foreach ($outcomes as $o) {
            switch ($o->worst) {
                case Severity::Ok:
                    $points += $o->weight;
                    break;
                case Severity::Warning:
                    $points += $o->weight / 2;
                    break;
                case Severity::Error:
                    $error = $o->weight > 0 || $error;
                    break;
                case Severity::Blocker:
                    $blocker = true;
                    break;
                default:
                    continue 2;
            }
            $total += $o->weight;
        }
        if ($total <= 0) {
            return null;
        }
        $score = (int) round(100 * $points / $total);
        if ($blocker) {
            return min($score, self::BLOCKER_CAP);
        }

        return $error ? min($score, self::ERROR_CAP) : $score;
    }

    /**
     * Pro Bereich: wie viele Prüfungen ein Urteil abgaben (Ok, Warning, Error, Blocker) und wie viele
     * Prüfungen mit Gewicht über 0 es dort gibt.
     *
     * @param list<CheckOutcome> $outcomes
     * @return array{seo: array{counted: int, total: int}, readability: array{counted: int, total: int}, geo: array{counted: int, total: int}}
     */
    public static function areaCounts(array $outcomes): array
    {
        $counts = [];
        foreach (Area::cases() as $area) {
            $counts[$area->value] = ['counted' => 0, 'total' => 0];
        }
        $counting = [Severity::Ok, Severity::Warning, Severity::Error, Severity::Blocker];
        foreach ($outcomes as $o) {
            if ($o->weight <= 0) {
                continue;
            }
            $key = $o->group->area()->value;
            $counts[$key]['total']++;
            if (in_array($o->worst, $counting, true)) {
                $counts[$key]['counted']++;
            }
        }

        return $counts;
    }

    /**
     * @param list<CheckOutcome> $outcomes
     * @param list<Finding> $findings
     */
    public static function report(array $outcomes, array $findings): ScoreReport
    {
        $score = self::score($outcomes);

        $areas = ['seo' => null, 'readability' => null, 'geo' => null];
        $counts = self::areaCounts($outcomes);
        foreach (Area::cases() as $area) {
            $areas[$area->value] = $counts[$area->value]['counted'] < self::MIN_AREA_CHECKS ? null : self::score(array_values(array_filter(
                $outcomes,
                static fn (CheckOutcome $o): bool => $o->group->area() === $area,
            )));
        }

        $counting = [Severity::Ok, Severity::Warning, Severity::Error, Severity::Blocker];
        $open = [Severity::Warning, Severity::Error, Severity::Blocker];

        $blockers = [];
        $errors = [];
        $total = 0;
        foreach ($outcomes as $o) {
            if ($o->worst === Severity::Blocker) {
                $blockers[] = $o->checkId;
            }
            if ($o->worst === Severity::Error) {
                $errors[] = $o->checkId;
            }
            if (in_array($o->worst, $counting, true)) {
                $total += $o->weight;
            }
        }

        /** @param list<string> $ids */
        $withOk = static fn (array $ids): array => array_map(
            static fn (CheckOutcome $o): CheckOutcome => in_array($o->checkId, $ids, true)
                ? new CheckOutcome($o->checkId, $o->group, $o->weight, Severity::Ok)
                : $o,
            $outcomes,
        );

        // Variante A: Hebel rechnen so, als wären die anderen Blocker schon behoben.
        $baseAfterBlockers = (int) self::score($withOk($blockers));
        // Ebenso für Fehler: Bei zwei offenen Fehlern brächte einer allein wegen des Deckels nichts.
        $baseAfterErrors = (int) self::score($withOk([...$blockers, ...$errors]));

        $impacts = [];
        $openCount = 0;
        foreach ($outcomes as $o) {
            $impact = 0;
            if (in_array($o->worst, $open, true)) {
                $openCount++;
                if ($score !== null) {
                    if ($o->worst === Severity::Blocker) {
                        $others = array_values(array_diff($blockers, [$o->checkId]));
                        $impact = $baseAfterBlockers - (int) self::score($withOk($others));
                    } elseif ($o->worst === Severity::Error) {
                        $others = array_values(array_diff($errors, [$o->checkId]));
                        $impact = $baseAfterErrors - (int) self::score($withOk([...$blockers, ...$others]));
                    } elseif ($blockers === [] && $errors === []) {
                        $impact = (int) self::score($withOk([$o->checkId])) - $score;
                    } else {
                        $impact = (int) self::score($withOk([...$blockers, ...$errors, $o->checkId])) - $baseAfterErrors;
                    }
                    $impact = max(0, $impact);
                }
            }

            $credit = match ($o->worst) {
                Severity::Ok => 1.0,
                Severity::Warning => 0.5,
                default => 0.0,
            };
            $share = $total > 0 && in_array($o->worst, $counting, true)
                ? $o->weight * (1 - $credit) / $total * 100
                : 0.0;

            $impacts[$o->checkId] = new CheckImpact($o->checkId, $o->group, $o->weight, $o->worst, $impact, $share);
        }

        $gain = 0;
        if ($score !== null) {
            $fixIds = [];
            foreach ($outcomes as $o) {
                if ($o->worst === Severity::Error || $o->worst === Severity::Blocker) {
                    $fixIds[] = $o->checkId;
                }
            }
            $gain = max(0, (int) self::score($withOk($fixIds)) - $score);
        }

        $best = null;
        foreach ($impacts as $ci) {
            if ($ci->impact > 0 && ($best === null || self::compareImpacts($ci, $best) < 0)) {
                $best = $ci;
            }
        }
        $top = null;
        if ($best !== null) {
            $dominant = self::dominantMessage(
                array_values(array_filter($findings, static fn (Finding $f): bool => $f->checkId === $best->checkId)),
                $best->worst,
            );
            $top = new TopLever($best->checkId, $dominant['messageKey'], $dominant['count'], $best->impact);
        }

        return new ScoreReport($score, $areas, $impacts, $gain, $top, $openCount, $blockers);
    }

    /**
     * Gemeinsame Reihenfolge für „Größter Hebel“ und Einträge: Hebel absteigend, dann schwerere
     * Prüfung, dann höheres Gewicht, dann checkId aufsteigend. Negativ, wenn $a zuerst steht.
     */
    public static function compareImpacts(CheckImpact $a, CheckImpact $b): int
    {
        return [$b->impact, $b->worst->rank(), $b->weight, $a->checkId] <=> [$a->impact, $a->worst->rank(), $a->weight, $b->checkId];
    }

    /** Bucket einer Schwere: Error und Blocker bilden zusammen „red“, sonst die Schwere selbst. */
    public static function bucket(Severity $s): string
    {
        return match ($s) {
            Severity::Blocker, Severity::Error => 'red',
            default => $s->value,
        };
    }

    /**
     * Häufigste Meldung einer Prüfung innerhalb des Buckets von $worst: rot = Error und Blocker,
     * gelb = Warning, jede andere Schwere genau sie selbst. Gleichstand: schwerere Meldung, dann Schlüssel.
     *
     * @param list<Finding> $checkFindings
     * @return array{messageKey: string, count: int}
     */
    public static function dominantMessage(array $checkFindings, Severity $worst): array
    {
        $pool = array_values(array_filter(
            $checkFindings,
            static fn (Finding $f): bool => self::bucket($f->severity) === self::bucket($worst),
        ));

        /** @var array<string, array{int, int}> $stats Schlüssel => [Anzahl, höchster Rang] */
        $stats = [];
        foreach ($pool as $f) {
            $stats[$f->messageKey] ??= [0, 0];
            $stats[$f->messageKey][0]++;
            $stats[$f->messageKey][1] = max($stats[$f->messageKey][1], $f->severity->rank());
        }
        if ($stats === []) {
            return ['messageKey' => '', 'count' => 0];
        }
        $keys = array_map('strval', array_keys($stats));
        usort($keys, static fn (string $x, string $y): int => [$stats[$y][0], $stats[$y][1], $x] <=> [$stats[$x][0], $stats[$x][1], $y]);

        return ['messageKey' => $keys[0], 'count' => $stats[$keys[0]][0]];
    }
}
