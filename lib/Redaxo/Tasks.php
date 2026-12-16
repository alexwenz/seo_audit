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
 */
final class Tasks
{
    private const SEVERITIES = ['blocker', 'error', 'warning'];

    /**
     * Die Schwere einer Gruppe ist die schlimmste ihrer Hinweise. Ein Eintrag ist ein Hinweis auf
     * einer Seite. Bei Bildern aus dem Medienpool (Behebungsziel "media:<datei>") ist es eine Datei;
     * `pages` nennt dann alle Seiten, auf denen sie vorkommt, sonst bleibt `pages` leer.
     * `message` ist sicheres HTML. `impact` ist die Summe der Hebel dieser Prüfung über die Seiten
     * der Gruppe mit aktueller Rechnung, `pageCount` die Zahl dieser Seiten (ältere Ergebnisse
     * zählen bis zur nächsten Prüfung weder mit Punkten noch als Seite).
     * Sortiert nach impact absteigend, dann Schwere, Anzahl, checkId. $legacy wird wahr, wenn unter den
     * sichtbaren Seiten eine nach alter Bewertung geprüfte ist (Hinweis auf eine neue Prüfung).
     *
     * @param array{category: int, clang: int, red: bool, hideOffline: bool, sort: string, dir: string, type?: string} $query
     * @return list<array{checkId: string, severity: string, messageKey: string, message: string, count: int, impact: int, pageCount: int, pages: list<array{label: string, url: string, locator: ?string, fixUrl: ?string, severity: string, message: string, pages: list<array{label: string, url: string, locator: ?string}>}>}>
     */
    public static function forUser(array $query, bool &$legacy = false): array
    {
        $legacy = false;
        $visible = [];
        foreach (Overview::rows([...$query, 'red' => false]) as $row) {
            if ($row['state'] === 'ok') {
                $visible[(string) $row['key']] = $row;
                $legacy = $legacy || $row['legacy'];
            }
        }
        if ($visible === []) {
            return [];
        }

        $groups = [];
        foreach (self::stored($visible) as $key => $record) {
            $row = $visible[$key];
            $ref = new PageRef((string) $row['type'], $row['id'], $row['clang'], (string) $row['path'], (int) $row['profile']);
            $pageKey = $row['key'];
            // Hebel je Prüfung; aus alter Rechnung (score_version veraltet) zählt nichts.
            $impacts = [];
            $outcomes = $row['current'] ? json_decode((string) ($record['outcomes'] ?? ''), true) : null;
            foreach (is_array($outcomes) ? $outcomes : [] as $checkId => $data) {
                if (is_array($data)) {
                    $impacts[(string) $checkId] = max(0, CheckImpact::fromArray($data)->impact);
                }
            }
            foreach (self::findings((string) $record['findings']) as $finding) {
                $group = &$groups[$finding->checkId];
                $group ??= [
                    'checkId' => $finding->checkId,
                    'severity' => $finding->severity->value,
                    'messageKey' => $finding->messageKey,
                    'message' => Messages::render($finding, $ref),
                    'count' => 0,
                    'impact' => 0,
                    'pageKeys' => [],
                    'pages' => [],
                ];
                // Je Seite einmal; gezählt werden nur Seiten, deren Hebel in die Summe eingehen.
                if ($row['current'] && !isset($group['pageKeys'][$pageKey])) {
                    $group['pageKeys'][$pageKey] = true;
                    $group['impact'] += $impacts[$finding->checkId] ?? 0;
                }
                if ($finding->severity->rank() > Severity::from($group['severity'])->rank()) {
                    $group['severity'] = $finding->severity->value;
                }
                $page = ['label' => (string) $row['path'], 'url' => (string) $row['url'], 'locator' => $finding->locator === null ? null : Messages::locator($finding->locator)];
                $target = (string) $finding->fixTarget;
                if (self::isMedia($target)) {
                    $entry = &$group['pages'][$target];
                    $entry ??= [
                        'label' => substr($target, 6),
                        'url' => '',
                        'locator' => null,
                        'fixUrl' => Messages::fixUrl($target, $ref),
                        'severity' => $finding->severity->value,
                        'message' => Messages::render($finding, $ref),
                        'pages' => [],
                    ];
                    if ($finding->severity->rank() > Severity::from($entry['severity'])->rank()) {
                        $entry['severity'] = $finding->severity->value;
                    }
                    $entry['pages'][$page['label'] . '|' . (string) $page['locator']] = $page;
                    unset($entry);
                } else {
                    $group['pages'][] = [
                        ...$page,
                        'fixUrl' => Messages::fixUrl($finding->fixTarget, $ref, $finding->slice),
                        'severity' => $finding->severity->value,
                        'message' => Messages::render($finding, $ref),
                        'pages' => [],
                    ];
                }
                unset($group);
            }
        }

        $out = [];
        foreach ($groups as $group) {
            $entries = array_values($group['pages']);
            foreach ($entries as &$entry) {
                $entry['pages'] = array_values($entry['pages']);
                usort($entry['pages'], static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));
            }
            unset($entry);
            usort($entries, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));
            $group['pages'] = $entries;
            $group['count'] = count($entries);
            $group['pageCount'] = count($group['pageKeys']);
            unset($group['pageKeys']);
            $out[] = $group;
        }
        usort($out, static function (array $a, array $b): int {
            $rank = static fn (string $s): int => Severity::from($s)->rank();

            return [$b['impact'], $rank($b['severity']), $b['count'], $a['checkId']] <=> [$a['impact'], $rank($a['severity']), $a['count'], $b['checkId']];
        });

        return $out;
    }

    /**
     * Zahl der Aufgaben, wie forUser() sie auflistet (Summe aller `count`), ohne die Texte zu bauen.
     *
     * @param list<array<string, mixed>> $rows Zeilen aus Overview::rows()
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
        foreach (self::stored($visible) as $record) {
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
     * @param array<string, array<string, mixed>> $visible Zeilen der Übersicht nach Schlüssel der Seite
     * @return array<string, array<string, mixed>> gespeicherte Ergebnisse nach demselben Schlüssel
     */
    private static function stored(array $visible): array
    {
        if ($visible === []) {
            return [];
        }
        $ids = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['id'], $visible)));
        $out = [];
        foreach (rex_sql::factory()->getArray(
            'SELECT type, profile_id, ref_id, clang_id, findings, outcomes FROM ' . rex::getTable('seo_audit_page')
            . ' WHERE state = ? AND ref_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            ['ok', ...$ids],
        ) as $record) {
            $key = $record['type'] . ':' . (int) $record['profile_id'] . ':' . (int) $record['ref_id'] . ':' . (int) $record['clang_id'];
            if (isset($visible[$key])) {
                $out[$key] = $record;
            }
        }

        return $out;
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
