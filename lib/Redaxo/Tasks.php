<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_sql;
use SeoAudit\Core\CheckImpact;
use SeoAudit\Core\Finding;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\Severity;
use Throwable;

/**
 * Aufgabensicht: alle roten und gelben Hinweise der sichtbaren Seiten, gruppiert
 * nach Prüfung. Rechte und Filter wie in der Übersicht.
 *
 * @phpstan-import-type Row from Overview
 */
final class Tasks
{
    private const SEVERITIES = ['blocker', 'error', 'warning'];
    /** Hinweise und Rechnung wiegen je Seite rund 20 KB: nie alle Seiten auf einmal laden. */
    private const CHUNK = 50;
    /** So viele Seiten stehen höchstens unter einer Datei aus dem Medienpool. */
    private const MEDIA_PAGES = 20;

    /**
     * Die Schwere einer Gruppe ist die schlimmste ihrer Hinweise. Ein Eintrag ist ein Hinweis auf
     * einer Seite. Bei Bildern aus dem Medienpool (Behebungsziel "media:<datei>") ist es eine Datei;
     * `pages` nennt dann die ersten Seiten, auf denen sie vorkommt, und `pageTotal` deren Zahl,
     * sonst bleibt `pages` leer.
     * `others` nennt bei Dubletten die anderen Seiten, `locator` ist dann null.
     * `message` ist sicheres HTML. `impact` ist die Summe der Hebel dieser Prüfung über die Seiten
     * der Gruppe mit aktueller Rechnung, `pageCount` die Zahl dieser Seiten (ältere Ergebnisse
     * zählen bis zur nächsten Prüfung weder mit Punkten noch als Seite).
     * Sortiert nach impact absteigend, dann Schwere, Anzahl, checkId. $legacy wird wahr, wenn unter den
     * sichtbaren Seiten eine nach alter Bewertung geprüfte ist (Hinweis auf eine neue Prüfung).
     *
     * `count` zählt alle Einträge der Gruppe, `pages` enthält davon nur $limit ab $offset: Bei einigen
     * tausend Seiten sind es zehntausende Einträge, zu viele für Speicher und Browser.
     *
     * @param array{category: int, clang: int, red: bool, hideOffline: bool, sort: string, dir: string, type?: string} $query
     * @param string $check nur die Gruppe dieser Prüfung; leer: alle
     * @return list<array{checkId: string, severity: string, messageKey: string, message: string, count: int, impact: int, pageCount: int, pages: list<array{label: string, url: string, locator: ?string, fixUrl: ?string, severity: string, message: string, pages: list<array{label: string, url: string}>, pageTotal: int, others: array{pages: list<array{label: string, url: ?string}>, more: int}}>}>
     */
    public static function forUser(array $query, bool &$legacy = false, int $limit = PHP_INT_MAX, int $offset = 0, string $check = ''): array
    {
        $legacy = false;
        $visible = [];
        foreach (Overview::rows([...$query, 'red' => false]) as $row) {
            if ($row['state'] === 'ok') {
                $visible[(string) $row['key']] = $row;
                $legacy = $legacy || $row['legacy'];
            }
        }

        // Erster Durchgang: zählen und merken, wo jeder Eintrag steht (Seite und Nummer des Hinweises).
        $groups = [];
        foreach (self::stored($visible, true) as $pageKey => $record) {
            $row = $visible[$pageKey];
            // Hebel je Prüfung; aus alter Rechnung (score_version veraltet) zählt nichts.
            $outcomes = $row['current'] ? json_decode((string) ($record['outcomes'] ?? ''), true) : null;
            foreach (self::findings((string) $record['findings']) as $index => $finding) {
                $checkId = $finding->checkId;
                if ($check !== '' && $checkId !== $check) {
                    continue;
                }
                $groups[$checkId] ??= [
                    'checkId' => $checkId,
                    'severity' => $finding->severity->value,
                    'messageKey' => $finding->messageKey,
                    'message' => Messages::render($finding, self::ref($row)),
                    'impact' => 0,
                    'pageKeys' => [],
                    'entries' => [],
                    'media' => [],
                ];
                // Je Seite einmal; gezählt werden nur Seiten, deren Hebel in die Summe eingehen.
                if ($row['current'] && !isset($groups[$checkId]['pageKeys'][$pageKey])) {
                    $groups[$checkId]['pageKeys'][$pageKey] = true;
                    $data = is_array($outcomes) ? ($outcomes[$checkId] ?? null) : null;
                    $groups[$checkId]['impact'] += is_array($data) ? max(0, CheckImpact::fromArray($data)->impact) : 0;
                }
                $groups[$checkId]['severity'] = self::worse($groups[$checkId]['severity'], $finding->severity->value);
                $target = (string) $finding->fixTarget;
                if (!self::isMedia($target)) {
                    $groups[$checkId]['entries'][] = [(string) $row['path'], $pageKey, $index, ''];
                } else {
                    if (!isset($groups[$checkId]['media'][$target])) {
                        $groups[$checkId]['media'][$target] = ['severity' => $finding->severity->value, 'pages' => []];
                        $groups[$checkId]['entries'][] = [substr($target, 6), $pageKey, $index, $target];
                    }
                    $severity = $groups[$checkId]['media'][$target]['severity'];
                    $groups[$checkId]['media'][$target]['severity'] = self::worse($severity, $finding->severity->value);
                    $groups[$checkId]['media'][$target]['pages'][$pageKey] = true;
                }
            }
        }

        // Ausschnitt je Gruppe; nur die Seiten darin werden noch einmal gelesen.
        $needed = [];
        $entries = [];
        $media = [];
        $summaries = [];
        foreach ($groups as $checkId => $group) {
            $summaries[$checkId] = [
                'checkId' => $group['checkId'],
                'severity' => $group['severity'],
                'messageKey' => $group['messageKey'],
                'message' => $group['message'],
                'impact' => $group['impact'],
                'count' => count($group['entries']),
                'pageCount' => count($group['pageKeys']),
            ];
            $media[$checkId] = $group['media'];
            // Seite und Nummer zuletzt: Gleichnamige Einträge behalten so beim Blättern ihre Reihenfolge.
            usort($group['entries'], static fn (array $a, array $b): int => strcmp($a[0], $b[0]) ?: strcmp($a[1], $b[1]) ?: $a[2] <=> $b[2]);
            $entries[$checkId] = array_slice($group['entries'], max(0, $offset), $limit);
            foreach ($entries[$checkId] as $position => [, $pageKey, $index]) {
                $needed[$pageKey][$index] = [$group['checkId'], $position];
            }
        }
        // Die vollen Listen können zehntausende Einträge haben.
        unset($groups, $group);

        $pages = [];

        foreach (self::stored(array_intersect_key($visible, $needed), false) as $pageKey => $record) {
            $row = $visible[$pageKey];
            $ref = self::ref($row);
            $findings = self::findings((string) $record['findings']);
            foreach ($needed[$pageKey] as $index => [$checkId, $position]) {
                $finding = $findings[$index] ?? null;
                // Zwischen den Durchgängen neu geprüft: Der Eintrag passt nicht mehr.
                if ($finding === null || $finding->checkId !== $checkId) {
                    continue;
                }
                [$label, , , $target] = $entries[$checkId][$position];
                $file = $media[$checkId][$target] ?? null;
                $others = $file === null ? PageLinks::forFinding($finding) : ['pages' => [], 'more' => 0];
                $pages[$checkId][$position] = [
                    'label' => $label,
                    'url' => $file !== null ? '' : (string) $row['url'],
                    'locator' => $file !== null || $finding->locator === null || $others['pages'] !== [] ? null : Messages::locator($finding->locator),
                    'fixUrl' => $file !== null ? Messages::fixUrl($target, $ref) : Messages::fixUrl($finding->fixTarget, $ref, $finding->slice),
                    'severity' => $file['severity'] ?? $finding->severity->value,
                    'message' => Messages::render($finding, $ref),
                    'pages' => $file !== null ? self::mediaPages(array_intersect_key($visible, $file['pages'])) : [],
                    'pageTotal' => count($file['pages'] ?? []),
                    'others' => $others,
                ];
            }
        }

        $out = [];
        foreach ($summaries as $checkId => $summary) {
            $shown = $pages[$checkId] ?? [];
            ksort($shown);
            $out[] = [...$summary, 'pages' => array_values($shown)];
        }
        usort($out, static function (array $a, array $b): int {
            $rank = static fn (string $s): int => Severity::from($s)->rank();

            return [$b['impact'], $rank($b['severity']), $b['count'], $a['checkId']] <=> [$a['impact'], $rank($a['severity']), $a['count'], $b['checkId']];
        });

        return $out;
    }

    /** @param Row $row */
    private static function ref(array $row): PageRef
    {
        return new PageRef($row['type'], $row['id'], $row['clang'], $row['path'], $row['profile']);
    }

    private static function worse(string $a, string $b): string
    {
        return Severity::from($b)->rank() > Severity::from($a)->rank() ? $b : $a;
    }

    /**
     * @param array<string, Row> $rows
     * @return list<array{label: string, url: string}> die ersten Seiten nach Namen
     */
    private static function mediaPages(array $rows): array
    {
        $pages = array_map(static fn (array $row): array => ['label' => (string) $row['path'], 'url' => (string) $row['url']], array_values($rows));
        usort($pages, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']) ?: strcmp($a['url'], $b['url']));

        return array_slice($pages, 0, self::MEDIA_PAGES);
    }

    /**
     * Zahl der Aufgaben, wie forUser() sie auflistet (Summe aller `count`), ohne die Texte zu bauen.
     *
     * @param list<Row> $rows Zeilen aus Overview::rows()
     */
    public static function count(array $rows): int
    {
        $visible = [];
        foreach ($rows as $row) {
            if ($row['state'] === 'ok') {
                $visible[(string) $row['key']] = $row;
            }
        }
        $count = 0;
        $media = [];
        foreach (self::stored($visible, false) as $record) {
            foreach (self::findings((string) $record['findings']) as $finding) {
                $target = (string) $finding->fixTarget;
                if (self::isMedia($target)) {
                    // Eine Datei ist je Prüfung eine Aufgabe, auch wenn mehrere Seiten sie zeigen.
                    $media[$finding->checkId . '|' . $target] = true;
                } else {
                    ++$count;
                }
            }
        }

        return $count + count($media);
    }

    /**
     * Gespeicherte Ergebnisse in Paketen; im Speicher liegt immer nur eines davon.
     *
     * @param array<string, Row> $visible Zeilen der Übersicht nach Schlüssel der Seite
     * @param bool $outcomes auch die Rechnung je Prüfung laden (zum Zählen unnötig)
     * @return iterable<string, array<string, scalar|null>> gespeicherte Ergebnisse nach demselben Schlüssel
     */
    private static function stored(array $visible, bool $outcomes): iterable
    {
        $ids = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['id'], $visible)));
        sort($ids);
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (rex_sql::factory()->getArray(
                'SELECT type, profile_id, ref_id, clang_id, findings' . ($outcomes ? ', outcomes' : '') . ' FROM ' . rex::getTable('seo_audit_page')
                . ' WHERE state = ? AND ref_id IN (' . implode(',', $chunk) . ')',
                ['ok'],
            ) as $record) {
                $key = $record['type'] . ':' . (int) $record['profile_id'] . ':' . (int) $record['ref_id'] . ':' . (int) $record['clang_id'];
                if (isset($visible[$key])) {
                    yield $key => $record;
                }
            }
        }
    }

    /** @return list<Finding> rote und gelbe Hinweise */
    private static function findings(string $json): array
    {
        $decoded = json_decode($json, true);
        $out = [];
        foreach (is_array($decoded) ? $decoded : [] as $data) {
            if (!is_array($data) || !in_array($data['severity'] ?? null, self::SEVERITIES, true)) {
                continue;
            }
            try {
                $out[] = Finding::fromArray($data);
            } catch (Throwable) {
                continue;
            }
        }

        return $out;
    }

    /** Behebungsziel ist eine Datei aus dem Medienpool. */
    private static function isMedia(string $target): bool
    {
        return str_starts_with($target, 'media:') && strlen($target) > 6;
    }
}
