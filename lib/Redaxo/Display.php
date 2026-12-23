<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Reine Anzeigehelfer (kein rex_*): Ring, Statussymbole, Umbruchstellen, Kurztitel.
 */
final class Display
{
    private const BREAK_AFTER = ['-', '_', '.', '/', '?', '&', '='];

    /** Wörter vor einem Punkt, die kein Satzende sind (klein geschrieben), nach Sprachcode. */
    private const ABBREVIATIONS = [
        'de' => ['ca', 'nr', 'bzw', 'usw', 'vgl', 'ggf', 'evtl', 'inkl', 'max', 'min', 'etc', 'bspw', 'sog', 'ggü', 'str', 'tel', 'dr', 'prof'],
        'en' => ['e.g', 'i.e', 'etc', 'approx', 'no', 'vs', 'dr', 'mr', 'mrs', 'ms', 'prof'],
    ];

    /**
     * Dezimalzahl als Text: Eingaben der Form „12.5“ bekommen in deutschen Sprachen ein Komma,
     * sonst bleibt der Punkt. Ganze Zahlen und anderer Text bleiben unverändert.
     */
    public static function number(string $value, string $locale): string
    {
        if (preg_match('/^-?\d+\.\d+$/', $value) !== 1) {
            return $value;
        }

        return str_starts_with(strtolower($locale), 'de') ? str_replace('.', ',', $value) : $value;
    }

    /** Schlüssel für die Mengenangabe: bei genau 1 die Einzahlform mit der Endung _one. */
    public static function plural(int $n, string $key): string
    {
        return $n === 1 ? $key . '_one' : $key;
    }

    public static function band(?int $score): string
    {
        if ($score === null) {
            return 'grey';
        }
        if ($score < 50) {
            return 'red';
        }
        return $score < 80 ? 'yellow' : 'green';
    }

    public static function symbol(string $color): string
    {
        $glyphs = ['red' => '✕', 'yellow' => '!', 'green' => '✓', 'grey' => '–'];
        if (!isset($glyphs[$color])) {
            $color = 'grey';
        }
        return '<span class="seo-audit-sym seo-audit-sym--' . $color . '" aria-hidden="true">' . $glyphs[$color] . '</span>';
    }

    /** @param int $gain erreichbarer Zuwachs; erscheint als gestrichelter Bogen hinter der Punktzahl */
    public static function ring(?int $score, int $size, int $gain = 0): string
    {
        $band = self::band($score);
        $value = $score === null ? 0 : max(0, min(100, $score));
        $size = max(1, $size);
        $circle = 'cx="18" cy="18" r="15.9155" fill="none" stroke-width="3.5"';

        // Bei 0 kein Wert-Kreis: die runde Linienkappe zeichnete sonst einen Punkt.
        $arc = $value > 0
            ? '<circle class="seo-audit-ring__value" ' . $circle . ' pathLength="100" stroke-dasharray="' . $value
                . ' 100" stroke-linecap="round" transform="rotate(-90 18 18)"/>'
            : '';
        $dashes = $score === null ? '' : self::gainDashes($value, min(100, $value + $gain));
        $gainArc = $dashes === '' ? '' : '<circle class="seo-audit-ring__gain" ' . $circle . ' pathLength="100" stroke-dasharray="' . $dashes
            . '" transform="rotate(-90 18 18)"/>';

        return '<svg class="seo-audit-ring seo-audit-ring--' . $band . '" width="' . $size . '" height="' . $size
            . '" viewBox="0 0 36 36" aria-hidden="true" focusable="false">'
            . '<circle class="seo-audit-ring__track" ' . $circle . '/>'
            . $gainArc
            . $arc
            . '</svg>';
    }

    /**
     * Strichmuster von $from bis $to auf einem Kreis mit pathLength 100. Gerechnet wird vom Ziel zurück,
     * damit der letzte Strich genau dort endet; vorn bleibt Platz für die runde Kappe der Punktzahl.
     */
    private static function gainDashes(int $from, int $to): string
    {
        if ($to <= $from) {
            return '';
        }
        $dash = 1.3;
        $gap = 1.2;
        $count = max(1, (int) floor(($to - $from - 2 + $gap) / ($dash + $gap)));
        $start = $to - $count * $dash - ($count - 1) * $gap;

        return '0 ' . round($start, 2) . str_repeat(' ' . $dash . ' ' . $gap, $count - 1) . ' ' . $dash . ' 100';
    }

    public static function breakable(string $text): string
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        $last = count($chars) - 1;
        $out = '';
        foreach ($chars as $i => $char) {
            $out .= htmlspecialchars($char, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if ($i < $last && in_array($char, self::BREAK_AFTER, true)) {
                $out .= '<wbr>';
            }
        }
        return $out;
    }

    /** Klartext: erster Satz, Platzhalter {n} als „…“, ggf. am Wortende gekürzt. */
    public static function firstSentence(string $text, int $max = 80, string $locale = 'de_de'): string
    {
        $abbreviations = self::ABBREVIATIONS[strtolower(substr($locale, 0, 2))] ?? self::ABBREVIATIONS['de'];
        $text = strip_tags($text);
        $text = (string) preg_replace('/\{\d+\}/', '…', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (preg_match_all('/[.!?][“”"\'’)]*(?= |$)/u', $text, $m, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($m[0] as [$match, $offset]) {
                $before = substr($text, 0, $offset);
                if (preg_match('/(?:^|[\s„“"(])(\p{L}+)$/u', $before, $w) === 1 && $match[0] === '.') {
                    $word = mb_strtolower($w[1]);
                    if (mb_strlen($word) === 1 || in_array($word, $abbreviations, true)) {
                        continue;
                    }
                }
                $text = substr($text, 0, $offset + strlen($match));
                break;
            }
        }

        return self::cut($text, $max);
    }

    /** Kürzt auf höchstens $max Zeichen, wenn möglich am Wortende, und hängt „…“ an. */
    public static function cut(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > 0) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, ' ,;:') . '…';
    }

    /**
     * Balken mit der Verteilung der Seiten nach Ergebnis. Schmuck: Zahlen und Wörter stehen daneben als Text.
     *
     * @param array<string, int> $counts Farbe => Zahl der Seiten
     */
    public static function distribution(array $counts): string
    {
        $total = array_sum($counts);
        $bar = '';
        $x = 0.0;
        foreach ($counts as $color => $count) {
            if ($count > 0) {
                $width = $count / $total * 100;
                $bar .= '<rect class="seo-audit-dist__' . $color . '" x="' . round($x, 3) . '%" width="' . round($width, 3) . '%" height="100%"/>';
                $x += $width;
            }
        }

        return '<svg class="seo-audit-dist" aria-hidden="true" focusable="false">' . $bar . '</svg>';
    }
}
