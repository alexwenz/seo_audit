<?php

declare(strict_types=1);

namespace SeoAudit\Core\Pdf;

/**
 * Liest den Titel einer PDF-Datei ohne Bibliothek. Reihenfolge: Info-Wörterbuch
 * (/Title), dann das XMP-Paket, auf das der Katalog per /Metadata verweist.
 * Eingebettete Grafiken mit eigenem dc:title zählen nie.
 *
 * Alle Suchen sind in Speicher und Schritten begrenzt, damit auch absichtlich
 * gebaute Dateien nur einen Status ergeben (kein Memory-Fatal, kein Notice).
 *
 * Zwischenstand (State): index nennt je Objektnummer Strom, Anfang und Länge in data.
 *
 * @phpstan-type State array{used: int, index: ?array<int, array{int, int, int}>, data: list<string>, exhausted: bool}
 */
final class PdfInfoReader
{
    /** Summe aller entpackten Strom-Bytes. */
    private const MAX_INFLATED = 8_000_000;
    private const MAX_OBJ_STREAMS = 50;
    private const MAX_CANDIDATES = 600_000;
    private const MAX_PAIRS = 10_000;
    private const MAX_HEADER = 65_536;

    public static function fromBytes(string $bytes): PdfInfo
    {
        try {
            if (!str_contains(substr($bytes, 0, 1024), '%PDF-')) {
                return new PdfInfo(null, PdfInfo::UNREADABLE);
            }
            if (preg_match('~/Encrypt(?![A-Za-z0-9])~', $bytes) === 1) {
                return new PdfInfo(null, PdfInfo::ENCRYPTED);
            }
            $st = ['used' => 0, 'index' => null, 'data' => [], 'exhausted' => false];

            return new PdfInfo(self::infoTitle($bytes, $st) ?? self::xmpTitle($bytes, $st));
        } catch (\Throwable) {
            return new PdfInfo(null, PdfInfo::UNREADABLE);
        }
    }

    /** @param State $st */
    private static function infoTitle(string $bytes, array &$st): ?string
    {
        $num = self::lastRef($bytes, 'Info');
        $dict = $num === null ? null : self::objectText($bytes, $num, $st);
        if ($dict === null) {
            return null;
        }
        $raw = self::titleString($dict, $bytes, $st);

        return $raw === null ? null : self::clean(self::decodeText($raw));
    }

    /**
     * dc:title des Dokument-XMP (Katalog /Metadata), nie des ersten im Dateiinhalt.
     *
     * @param State $st
     */
    private static function xmpTitle(string $bytes, array &$st): ?string
    {
        $root = self::lastRef($bytes, 'Root');
        $catalog = $root === null ? null : self::objectText($bytes, $root, $st);
        if ($catalog === null || preg_match('~/Metadata\s+(\d+)\s+\d+\s+R~', $catalog, $m) !== 1) {
            return null;
        }
        $obj = self::objectText($bytes, (int) $m[1], $st);
        $xml = $obj === null ? null : self::streamBody($obj, $st);
        if ($xml === null) {
            return null;
        }
        $start = strpos($xml, '<dc:title');
        $end = $start === false ? false : strpos($xml, '</dc:title>', $start);
        if ($start === false || $end === false) {
            return null;
        }
        $block = preg_replace('~<rdf:li\b[^>]*/>~', '', substr($xml, $start, $end - $start)) ?? '';
        if (preg_match('~<rdf:li\b[^>]*>(.*?)</rdf:li>~s', $block, $li) !== 1) {
            return null;
        }

        return self::clean(html_entity_decode($li[1], ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    /** Objektnummer hinter dem letzten `/<key> n g R`. */
    private static function lastRef(string $bytes, string $key): ?int
    {
        $needle = '/' . $key;
        $found = null;
        $off = 0;
        for ($i = 0; $i < self::MAX_CANDIDATES && ($p = strpos($bytes, $needle, $off)) !== false; $i++) {
            $off = $p + strlen($needle);
            if (preg_match('~\G\s+(\d+)\s+\d+\s+R~', $bytes, $m, 0, $off) === 1) {
                $found = (int) $m[1];
            }
        }

        return $found;
    }

    /** @param State $st */
    private static function objectText(string $bytes, int $num, array &$st): ?string
    {
        return self::findObject($bytes, $num) ?? self::findInObjectStreams($bytes, $num, $st);
    }

    /** Text eines direkten Objekts (letzte Fassung gewinnt). */
    private static function findObject(string $bytes, int $num): ?string
    {
        $last = null;
        $off = 0;
        for ($i = 0; $i < self::MAX_CANDIDATES; $i++) {
            $p = strpos($bytes, 'obj', $off);
            if ($p === false) {
                break;
            }
            $off = $p + 3;
            $from = max(0, $p - 40);
            $window = substr($bytes, $from, $p - $from);
            if (preg_match('~(?<![0-9])' . $num . '\s+\d+\s+$~', $window) === 1) {
                $last = $off;
            }
        }
        if ($i === self::MAX_CANDIDATES) {
            throw new \RuntimeException('too many objects');
        }
        if ($last === null) {
            return null;
        }
        $end = strpos($bytes, 'endobj', $last);

        return substr($bytes, $last, $end === false ? 65_536 : $end - $last);
    }

    /**
     * Inhalt des Stroms hinter dem Objekt-Wörterbuch, bei Flate entpackt.
     *
     * @param State $st
     */
    private static function streamBody(string $obj, array &$st): ?string
    {
        $at = strpos($obj, 'stream');
        if ($at === false) {
            return null;
        }
        $dict = substr($obj, 0, $at);
        $from = $at + 6;
        if (($obj[$from] ?? '') === "\r") {
            $from++;
        }
        if (($obj[$from] ?? '') === "\n") {
            $from++;
        }
        $end = strpos($obj, 'endstream', $from);
        $data = substr($obj, $from, $end === false ? null : $end - $from);
        if (str_contains($dict, '/FlateDecode')) {
            return self::inflate($data, $st);
        }

        return str_contains($dict, '/Filter') ? null : $data;
    }

    /** @param State $st */
    private static function inflate(string $data, array &$st): ?string
    {
        $limit = self::MAX_INFLATED - $st['used'];
        if ($limit <= 0) {
            $st['exhausted'] = true;

            return null;
        }
        $out = @gzuncompress($data, $limit);
        if ($out === false) {
            // Schrott oder über dem Limit: pauschal 1 MB anrechnen, damit viele Fehlversuche das Budget aufbrauchen.
            $st['used'] += 1_000_000;
            $st['exhausted'] = $st['used'] >= self::MAX_INFLATED;

            return null;
        }
        $st['used'] += strlen($out);

        return $out;
    }

    /**
     * Objekte aus Objekt-Strömen, einmal indiziert: höchstens 50 Ströme, 8 MB entpackt.
     *
     * @param State $st
     */
    private static function findInObjectStreams(string $bytes, int $num, array &$st): ?string
    {
        if ($st['index'] === null) {
            self::indexObjectStreams($bytes, $st);
        }
        $hit = $st['index'][$num] ?? null;
        if ($hit === null) {
            if ($st['exhausted']) {
                throw new \RuntimeException('object stream budget exhausted');
            }

            return null;
        }

        return substr($st['data'][$hit[0]], $hit[1], $hit[2]);
    }

    /** @param State $st */
    private static function indexObjectStreams(string $bytes, array &$st): void
    {
        $st['index'] = [];
        $streams = 0;
        $off = 0;
        for ($cand = 0; $cand < 5000 && ($pos = strpos($bytes, '/ObjStm', $off)) !== false; $cand++) {
            $off = $pos + 7;
            $lo = max(0, $pos - 300);
            $window = substr($bytes, $lo, $pos - $lo + 2000);
            $rel = strpos($window, 'stream', $pos - $lo);
            if ($rel === false) {
                continue;
            }
            $dict = substr($window, 0, $rel);
            if (preg_match('~/N\s+(\d+)~', $dict, $n) !== 1 || preg_match('~/First\s+(\d+)~', $dict, $f) !== 1) {
                continue;
            }
            if (++$streams > self::MAX_OBJ_STREAMS) {
                $st['exhausted'] = true;

                return;
            }
            $dataAt = $lo + $rel + 6;
            if (($bytes[$dataAt] ?? '') === "\r") {
                $dataAt++;
            }
            if (($bytes[$dataAt] ?? '') === "\n") {
                $dataAt++;
            }
            $dataEnd = strpos($bytes, 'endstream', $dataAt);
            if ($dataEnd === false) {
                continue;
            }
            $data = substr($bytes, $dataAt, $dataEnd - $dataAt);
            if (str_contains($dict, '/FlateDecode')) {
                $data = self::inflate($data, $st);
                if ($data === null) {
                    if ($st['exhausted']) {
                        return;
                    }
                    continue;
                }
            } elseif (str_contains($dict, '/Filter')) {
                continue;
            }
            $count = min((int) $n[1], self::MAX_PAIRS);
            $first = (int) $f[1];
            $header = substr($data, 0, min($first, $count * 24, self::MAX_HEADER));
            if (preg_match_all('~(\d+)\s+(\d+)~', $header, $p, PREG_SET_ORDER) < 1) {
                continue;
            }
            $pairs = array_map(static fn (array $x): array => [(int) $x[1], (int) $x[2]], array_slice($p, 0, $count));
            $st['data'][] = $data;
            $di = count($st['data']) - 1;
            foreach ($pairs as $i => [$objNum, $o]) {
                $start = $first + $o;
                $len = isset($pairs[$i + 1]) ? $first + $pairs[$i + 1][1] - $start : strlen($data) - $start;
                if ($len > 0 && $start < strlen($data)) {
                    $st['index'][$objNum] = [$di, $start, $len];
                }
            }
        }
    }

    /**
     * Roher String-Inhalt hinter /Title (direkt oder als Verweis), Escapes bei Klammer-Strings aufgelöst.
     *
     * @param State $st
     */
    private static function titleString(string $dict, string $bytes, array &$st): ?string
    {
        if (preg_match('~/Title(?![A-Za-z0-9])\s+(\d+)\s+\d+\s+R~', $dict, $r) === 1) {
            $target = self::objectText($bytes, (int) $r[1], $st);
            if ($target === null) {
                throw new \RuntimeException('unresolved /Title reference');
            }
            $dict = '/Title ' . ltrim($target);
        }
        if (preg_match('~/Title(?![A-Za-z0-9])\s*([(<])(?!<)~', $dict, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $at = $m[1][1];
        if ($m[1][0] === '<') {
            $end = strpos($dict, '>', $at);
            if ($end === false) {
                return null;
            }
            $hex = preg_replace('~[^0-9A-Fa-f]~', '', substr($dict, $at + 1, $end - $at - 1)) ?? '';
            if (strlen($hex) % 2 === 1) {
                $hex .= '0';
            }
            $bin = hex2bin($hex);

            return $bin === false ? null : $bin;
        }

        return self::literal($dict, $at + 1);
    }

    private static function literal(string $s, int $i): ?string
    {
        $depth = 1;
        $out = '';
        $len = strlen($s);
        for (; $i < $len; $i++) {
            $ch = $s[$i];
            if ($ch === '\\') {
                $i++;
                $n = $s[$i] ?? '';
                if ($n === '') {
                    break;
                }
                if ($n >= '0' && $n <= '7') {
                    $oct = $n;
                    while (strlen($oct) < 3 && isset($s[$i + 1]) && $s[$i + 1] >= '0' && $s[$i + 1] <= '7') {
                        $oct .= $s[++$i];
                    }
                    $out .= chr(octdec($oct) & 0xFF);
                } elseif ($n === "\r" || $n === "\n") {
                    if ($n === "\r" && ($s[$i + 1] ?? '') === "\n") {
                        $i++;
                    }
                } else {
                    $out .= match ($n) {
                        'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0C",
                        default => $n,
                    };
                }
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')' && --$depth === 0) {
                return $out;
            }
            $out .= $ch;
        }

        return null;
    }

    /** UTF-16BE mit BOM, UTF-8 mit BOM, sonst PDFDocEncoding als Latin-1-Näherung. */
    private static function decodeText(string $s): string
    {
        if (str_starts_with($s, "\xFE\xFF")) {
            return mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16BE');
        }
        if (str_starts_with($s, "\xEF\xBB\xBF")) {
            return substr($s, 3);
        }

        return mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
    }

    private static function clean(string $text): ?string
    {
        $text = trim(str_replace("\0", '', $text));

        return $text === '' ? null : $text;
    }
}
