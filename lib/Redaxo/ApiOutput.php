<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Formt gespeicherte Ergebnisse für die API um: feste englische Feldnamen, Texte als Klartext (kein rex_*).
 * Vorhandene Felder behalten Namen und Bedeutung, neue dürfen dazukommen.
 *
 * @phpstan-import-type Row from Overview
 * @phpstan-import-type PanelEntry from PanelEntries
 */
final class ApiOutput
{
    private const AREAS = ['seo', 'readability', 'geo'];

    /**
     * @param Row $row
     * @param string $backendUrl vollständige Adresse der Detailseite
     * @param ?string $topTitle Titel der Prüfung mit dem größten Gewinn
     * @return array<string, mixed>
     */
    public static function page(array $row, string $backendUrl, ?string $topTitle): array
    {
        $tally = new CategoryTally();
        $tally->add($row['state'], $row['lights']);
        // Zahlen aus einer alten Bewertung oder ohne Ergebnis sind unbekannt, nicht 0.
        $fresh = $row['current'] && $row['state'] === 'ok';

        return [
            'type' => $row['type'],
            'id' => $row['id'],
            'profile' => $row['profile'],
            'clang' => $row['clang'],
            'path' => $row['path'],
            'backend_url' => $backendUrl,
            'online' => !in_array('offline', $row['status'], true),
            'state' => $row['checkedAt'] === '' ? 'never_checked' : $row['state'],
            'stale' => in_array('stale', $row['status'], true),
            'light' => $tally->color(),
            'score' => $row['score'],
            'lights' => array_combine(self::AREAS, array_map(static fn (string $area): string => $row['lights'][$area], self::AREAS)),
            'scores' => array_combine(self::AREAS, array_map(static fn (string $area): ?int => $row['areas'][$area], self::AREAS)),
            'keyword' => $row['keyword'],
            'open_findings' => $fresh ? $row['openCount'] : null,
            'possible_gain' => $row['gain'],
            'top_action' => $row['top'] === null ? null : [
                'check' => $row['top']['checkId'],
                'title' => $topTitle ?? $row['top']['checkId'],
                'possible_gain' => $row['top']['impact'],
            ],
            'checked_at' => self::time($row['checkedAt']),
        ];
    }

    /**
     * @param PanelEntry $entry rot oder gelb
     * @param bool $current false: Ergebnis nach alter Bewertung, der Gewinn ist dann unbekannt und nicht 0
     * @return array<string, mixed>
     */
    public static function finding(array $entry, bool $current): array
    {
        $items = [];
        $example = null;
        foreach ($entry['blocks'] as $block) {
            $example ??= $block['example'];
            $explain = $block['explain'] !== null ? self::text($block['explain']) : null;
            foreach ($block['items'] as $item) {
                $others = array_column($item['pages'], 'label');
                if ($item['pagesMore'] > 0) {
                    $others[] = '…';
                }
                $items[] = [
                    'text' => $item['text'] !== null ? self::text($item['text']) : $explain,
                    'locator' => $others !== [] ? implode(', ', $others) : ($item['name'] !== null ? self::text($item['name']) : null),
                    'context' => $item['context'],
                    'suggestion' => $item['draft'],
                ];
            }
        }

        return [
            'check' => $entry['checkId'],
            'area' => $entry['area'],
            'severity' => $entry['severity'],
            'title' => $entry['title'],
            'possible_gain' => $current ? $entry['impact'] : null,
            'where' => $entry['where'],
            'example' => $example,
            'items' => $items,
        ];
    }

    /** Sicheres HTML der Befundtexte als Klartext. */
    public static function text(string $html): string
    {
        $html = (string) preg_replace('~<br\s*/?>|</(?:p|li|div)>~i', ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[ \t\r\n]+/', ' ', $text));
    }

    /** Zeitpunkt aus der Datenbank nach ISO 8601 mit Zeitzone; null, wenn es keinen gibt. */
    public static function time(?string $dateTime): ?string
    {
        $time = $dateTime === null || $dateTime === '' ? false : strtotime($dateTime);

        return $time === false ? null : date('c', $time);
    }
}
