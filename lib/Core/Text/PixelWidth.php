<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text;

/**
 * Schätzt die Breite eines Textes in Google-Suchergebnissen in Pixeln.
 *
 * Grundlage sind die Zeichenbreiten von Arial (Einheiten je 1000 em),
 * Titel mit 20 px, Beschreibung mit 14 px. Unbekannte Zeichen zählen wie "n".
 * Das ist eine Schätzung: Google misst im Browser und kürzt je nach Gerät.
 */
final class PixelWidth
{
    private const DEFAULT_UNITS = 556;

    /** @var array<int|string, int>|null Ziffern macht PHP zu int-Schlüsseln */
    private static ?array $table = null;

    public static function title(string $s): int
    {
        return self::measure($s, 20);
    }

    public static function description(string $s): int
    {
        return self::measure($s, 14);
    }

    private static function measure(string $s, int $fontSize): int
    {
        $s = TextNormalizer::clean($s);
        if ($s === '') {
            return 0;
        }
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return 0;
        }
        $table = self::table();
        $units = 0;
        foreach ($chars as $c) {
            $units += $table[$c] ?? self::DEFAULT_UNITS;
        }

        return (int) round($units * $fontSize / 1000);
    }

    /**
     * @return array<int|string, int>
     */
    private static function table(): array
    {
        if (self::$table !== null) {
            return self::$table;
        }

        $t = [
            ' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889, '&' => 667,
            "'" => 191, '(' => 333, ')' => 333, '*' => 389, '+' => 584, ',' => 278, '-' => 333,
            '.' => 278, '/' => 278, ':' => 278, ';' => 278, '<' => 584, '=' => 584, '>' => 584,
            '?' => 556, '@' => 1015, '[' => 278, '\\' => 278, ']' => 278, '^' => 469, '_' => 556,
            '`' => 333, '{' => 334, '|' => 260, '}' => 334, '~' => 584,
            'A' => 667, 'B' => 667, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611, 'G' => 778,
            'H' => 722, 'I' => 278, 'J' => 500, 'K' => 667, 'L' => 556, 'M' => 833, 'N' => 722,
            'O' => 778, 'P' => 667, 'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611, 'U' => 722,
            'V' => 667, 'W' => 944, 'X' => 667, 'Y' => 667, 'Z' => 611,
            'a' => 556, 'b' => 556, 'c' => 500, 'd' => 556, 'e' => 556, 'f' => 278, 'g' => 556,
            'h' => 556, 'i' => 222, 'j' => 222, 'k' => 500, 'l' => 222, 'm' => 833, 'n' => 556,
            'o' => 556, 'p' => 556, 'q' => 556, 'r' => 333, 's' => 500, 't' => 278, 'u' => 556,
            'v' => 500, 'w' => 722, 'x' => 500, 'y' => 500, 'z' => 500,
            'ß' => 611, '€' => 556, '–' => 556, '—' => 1000, '‘' => 222, '’' => 222, '‚' => 222,
            '“' => 333, '”' => 333, '„' => 333, '…' => 1000, '•' => 350, '·' => 278, '©' => 737,
            '®' => 737, '™' => 1000, '°' => 400, '±' => 584, '×' => 584, '÷' => 584, '§' => 556,
            '«' => 556, '»' => 556, '²' => 333, '³' => 333, 'µ' => 556,
        ];
        for ($i = 0; $i <= 9; $i++) {
            $t[(string) $i] = 556;
        }

        // Akzentbuchstaben haben die Breite ihres Grundbuchstabens.
        $accented = [
            'AÀÁÂÃÄÅ' => 'A', 'CÇ' => 'C', 'EÈÉÊË' => 'E', 'IÌÍÎÏ' => 'I', 'NÑ' => 'N',
            'OÒÓÔÕÖØ' => 'O', 'UÙÚÛÜ' => 'U', 'YÝ' => 'Y',
            'aàáâãäå' => 'a', 'cç' => 'c', 'eèéêë' => 'e', 'iìíîï' => 'i', 'nñ' => 'n',
            'oòóôõöø' => 'o', 'uùúûü' => 'u', 'yýÿ' => 'y',
        ];
        foreach ($accented as $variants => $base) {
            foreach (mb_str_split($variants, 1, 'UTF-8') as $v) {
                $t[$v] ??= $t[$base];
            }
        }

        return self::$table = $t;
    }
}
