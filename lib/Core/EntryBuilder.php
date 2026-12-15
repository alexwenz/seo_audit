<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** Gruppiert Findings zu einem Eintrag je Prüfung, sortiert nach Hebel. Rein, ohne REDAXO. */
final class EntryBuilder
{
    /**
     * Nur Prüfungen mit worst Warning, Error oder Blocker ergeben einen Eintrag. `blocks` enthält
     * alle offenen Findings (Warning, Error, Blocker) der Prüfung: zuerst die Meldungen aus dem
     * Bucket des Eintrags, danach die übrigen offenen. Titel und Anzahl kommen nur aus dem Bucket.
     * Ohne Eintrag in $impacts sind Hebel, Gewicht und Anteil 0.
     *
     * @param list<Finding> $findings
     * @param array<string, CheckImpact> $impacts
     * @return list<Entry>
     */
    public static function build(array $findings, array $impacts): array
    {
        /** @var array<string, list<Finding>> $byCheck */
        $byCheck = [];
        foreach ($findings as $f) {
            $byCheck[$f->checkId][] = $f;
        }

        $open = [Severity::Warning, Severity::Error, Severity::Blocker];
        $rows = [];
        foreach ($byCheck as $checkId => $own) {
            $worst = Severity::worst(...array_map(static fn (Finding $f): Severity => $f->severity, $own));
            if (!in_array($worst, $open, true)) {
                continue;
            }
            $bucket = Scorer::bucket($worst);
            $pool = [];
            $rest = [];
            foreach ($own as $f) {
                if (Scorer::bucket($f->severity) === $bucket) {
                    $pool[] = $f;
                } elseif (in_array($f->severity, $open, true)) {
                    $rest[] = $f;
                }
            }
            $blocks = [];
            foreach ([...$pool, ...$rest] as $f) {
                $blocks[$f->messageKey][] = $f;
            }
            $dominant = Scorer::dominantMessage($pool, $worst);
            $impact = $impacts[$checkId] ?? new CheckImpact((string) $checkId, Group::Content, 0, $worst, 0, 0.0);
            $sortKey = new CheckImpact((string) $checkId, $impact->group, $impact->weight, $worst, $impact->impact, $impact->share);

            $rows[] = [
                $sortKey,
                new Entry((string) $checkId, $bucket === 'red' ? 'red' : 'yellow', $worst, $impact->impact, $dominant['messageKey'], $dominant['count'], $blocks),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => Scorer::compareImpacts($a[0], $b[0]));

        return array_map(static fn (array $r): Entry => $r[1], $rows);
    }
}
