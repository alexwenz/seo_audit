<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Setzt eine Spalte vor „Priorität“ in die Kategorie- und Artikelliste der Strukturverwaltung (kein rex_*).
 *
 * Der Core hat dafür keinen Extension Point. Gelesen werden nur die Tags der Tabellen samt Verschachtelung,
 * weil Formularzeilen (Metainfo) eigene Tabellen enthalten können. Jede Zeile muss einem bekannten Aufbau
 * entsprechen; sonst bleibt die ganze Tabelle, wie sie ist.
 *
 * @phpstan-type Cell array{open: int, inner: int, end: int, tag: string}
 */
final class StructureTable
{
    public const CSS_CLASS = 'rex-table-seo-audit';

    // Kommentare, Skripte und Textfelder überspringen: Dort stehende Tags gehören nicht zur Tabelle.
    private const TAGS = '~<!--.*?-->|<(script|style|textarea)\b.*?</\1\s*>|<(/?)(table|tr|td|th)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*+>~is';

    /** @return array{category: list<int>, article: list<int>} IDs der Zeilen, in die eine Zelle kommt */
    public static function ids(string $html): array
    {
        $ids = ['category' => [], 'article' => []];
        foreach (self::tables($html) as $table) {
            foreach ($table['edits'] as $edit) {
                if ($edit['id'] !== null) {
                    $ids[$table['kind']][] = $edit['id'];
                }
            }
        }

        return $ids;
    }

    /**
     * @param string $head Überschrift der Spalte, fertiges HTML ohne Tags
     * @param array{category: array<int, string>, article: array<int, string>} $cells Zellinhalt je ID, fertiges HTML
     */
    public static function insert(string $html, string $head, array $cells): string
    {
        $edits = [];
        foreach (self::tables($html) as $table) {
            foreach ($table['edits'] as $edit) {
                $content = $edit['id'] !== null ? ($cells[$table['kind']][$edit['id']] ?? '') : '';
                $edit['text'] ??= match (true) {
                    $edit['head'] => '<th class="' . self::CSS_CLASS . '">' . $head . '</th>',
                    $content !== '' => '<td class="' . self::CSS_CLASS . '" data-title="' . $head . '">' . $content . '</td>',
                    default => '<td class="' . self::CSS_CLASS . '"></td>',
                };
                $edits[] = $edit;
            }
        }
        // Von hinten nach vorn, damit die Positionen davor gültig bleiben.
        usort($edits, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);
        foreach ($edits as $edit) {
            $html = substr_replace($html, $edit['text'], $edit['at'], $edit['length']);
        }

        return $html;
    }

    /**
     * Die Listen der Strukturverwaltung mit den nötigen Einfügungen.
     *
     * @return list<array{kind: 'category'|'article', edits: list<array{at: int, length: int, text: ?string, head: bool, id: ?int}>}>
     */
    private static function tables(string $html): array
    {
        $out = [];
        foreach (self::parse($html) as $rows) {
            $headRow = array_shift($rows) ?? [];
            $kind = self::kind($headRow);
            $priority = self::find($headRow, 'rex-table-priority');
            if ($kind === null || $priority === null) {
                continue;
            }
            $edits = [['at' => $priority['open'], 'length' => 0, 'text' => null, 'head' => true, 'id' => null]];
            foreach ($rows as $row) {
                $edit = self::edit($html, $row);
                if ($edit === null) {
                    continue 2;
                }
                $edits[] = $edit;
            }
            $out[] = ['kind' => $kind, 'edits' => $edits];
        }

        return $out;
    }

    /**
     * @param list<Cell> $row
     * @return ?array{at: int, length: int, text: ?string, head: bool, id: ?int} null bei unbekanntem Aufbau
     */
    private static function edit(string $html, array $row): ?array
    {
        if ($row === []) {
            return null;
        }
        $priority = self::find($row, 'rex-table-priority');
        if ($priority !== null) {
            $idCell = self::find($row, 'rex-table-id');
            $id = $idCell !== null ? trim(substr($html, $idCell['inner'], $idCell['end'] - $idCell['inner'])) : '';

            // Beim Anlegen steht statt der ID ein „-“.
            return ['at' => $priority['open'], 'length' => 0, 'text' => null, 'head' => false, 'id' => ctype_digit($id) ? (int) $id : null];
        }
        foreach ($row as $cell) {
            if (str_contains($cell['tag'], 'rex-table-')) {
                return null;
            }
        }
        $empty = true;
        foreach ($row as $cell) {
            $empty = $empty && trim(str_replace('&nbsp;', '', substr($html, $cell['inner'], $cell['end'] - $cell['inner']))) === '';
        }
        if ($empty && count($row) > 2 && stripos($row[0]['tag'], 'colspan') === false) {
            // Leerzeile unter einer leeren Liste. Schlichte Zelle: Andere Addons erkennen die Zeile daran.
            return ['at' => $row[1]['open'], 'length' => 0, 'text' => '<td></td>', 'head' => false, 'id' => null];
        }
        // Zusatzzeile (z. B. Metainfo): Die letzte Zelle geht über die neue Spalte mit.
        $last = $row[count($row) - 1];
        if (preg_match('~\bcolspan\s*=\s*["\']?(\d+)~i', $last['tag'], $m, PREG_OFFSET_CAPTURE) === 1) {
            return ['at' => $last['open'] + $m[1][1], 'length' => strlen($m[1][0]), 'text' => (string) ((int) $m[1][0] + 1), 'head' => false, 'id' => null];
        }

        return null;
    }

    /**
     * @param list<Cell> $row
     * @return 'category'|'article'|null
     */
    private static function kind(array $row): ?string
    {
        if (self::find($row, 'rex-table-priority') === null || self::find($row, 'rex-table-id') === null) {
            return null;
        }
        if (self::find($row, 'rex-table-category') !== null) {
            return 'category';
        }

        return self::find($row, 'rex-table-article-name') !== null ? 'article' : null;
    }

    /**
     * @param list<Cell> $row
     * @return ?Cell
     */
    private static function find(array $row, string $class): ?array
    {
        foreach ($row as $cell) {
            if (preg_match('~\bclass\s*=\s*"(?:[^"]*\s)?' . preg_quote($class, '~') . '(?:\s[^"]*)?"~i', $cell['tag']) === 1) {
                return $cell;
            }
        }

        return null;
    }

    /**
     * Alle Tabellen mit ihren Zeilen und Zellen; Zellen verschachtelter Tabellen zählen nur zu diesen.
     *
     * @return list<list<list<Cell>>>
     */
    private static function parse(string $html): array
    {
        if (preg_match_all(self::TAGS, $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return [];
        }
        $done = [];
        $stack = [];
        foreach ($matches as $m) {
            if (!isset($m[2], $m[3])) {
                continue;
            }
            [$tag, $at] = $m[0];
            $name = strtolower($m[3][0]);
            $closing = $m[2][0] === '/';
            if ($name === 'table') {
                if (!$closing) {
                    $stack[] = [];
                } elseif ($stack !== []) {
                    $done[] = array_pop($stack);
                }
                continue;
            }
            $t = count($stack) - 1;
            if ($t < 0) {
                continue;
            }
            if ($name === 'tr') {
                if (!$closing) {
                    $stack[$t][] = [];
                }
                continue;
            }
            $r = count($stack[$t]) - 1;
            if ($r < 0) {
                continue;
            }
            if (!$closing) {
                $stack[$t][$r][] = ['open' => $at, 'inner' => $at + strlen($tag), 'end' => $at + strlen($tag), 'tag' => $tag];
            } elseif ($stack[$t][$r] !== []) {
                $stack[$t][$r][count($stack[$t][$r]) - 1]['end'] = $at;
            }
        }

        return $done;
    }
}
