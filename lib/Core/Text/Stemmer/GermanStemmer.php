<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text\Stemmer;

/**
 * Port des Snowball-Algorithmus (German), https://snowballstem.org, BSD-3-Clause.
 * Copyright (c) 2001, Dr Martin Porter; Copyright (c) 2002, Richard Boulton
 *
 * Eigene Umsetzung nach der öffentlichen Algorithmusbeschreibung, ohne
 * Fremdcode. Erwartet Kleinbuchstaben (stem() wandelt sicherheitshalber um).
 */
final class GermanStemmer implements Stemmer
{
    private const VOWELS = 'aeiouyäöü';
    private const S_ENDING = 'bdfghklmnrt';
    private const ST_ENDING = 'bdfghklmnt';

    public function stem(string $word): string
    {
        $w = mb_strtolower($word, 'UTF-8');
        if ($w === '') {
            return '';
        }

        $w = $this->prelude($w);
        [$p1, $p2] = $this->regions($w);

        $w = $this->step1($w, $p1);
        $w = $this->step2($w, $p1);
        $w = $this->step3($w, $p1, $p2);

        return strtr($w, ['Y' => 'y', 'U' => 'u', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u']);
    }

    private function isVowel(string $c): bool
    {
        return $c !== '' && mb_strpos(self::VOWELS, $c, 0, 'UTF-8') !== false;
    }

    private function inGroup(string $group, string $c): bool
    {
        return $c !== '' && mb_strpos($group, $c, 0, 'UTF-8') !== false;
    }

    /**
     * u und y zwischen Vokalen werden zu U/Y (zählen dann als Konsonant), ß wird ss.
     */
    private function prelude(string $w): string
    {
        $c = mb_str_split($w, 1, 'UTF-8');
        $n = count($c);
        for ($i = 0; $i + 2 < $n; $i++) {
            if ($this->isVowel($c[$i]) && ($c[$i + 1] === 'u' || $c[$i + 1] === 'y') && $this->isVowel($c[$i + 2])) {
                $c[$i + 1] = $c[$i + 1] === 'u' ? 'U' : 'Y';
            }
        }

        return str_replace('ß', 'ss', implode('', $c));
    }

    /**
     * @return array{0:int,1:int} R1- und R2-Beginn als Zeichenposition
     */
    private function regions(string $w): array
    {
        $c = mb_str_split($w, 1, 'UTF-8');
        $n = count($c);
        if ($n < 3) {
            return [$n, $n];
        }

        $i = $this->afterVowelNonVowel($c, 0);
        if ($i === null) {
            return [$n, $n];
        }
        $p1 = max($i, 3);
        // Wie im Snowball-Quelltext: Die Suche nach R2 setzt am unkorrigierten R1-Beginn an.
        $p2 = $this->afterVowelNonVowel($c, $i) ?? $n;

        return [$p1, $p2];
    }

    /**
     * Position hinter dem ersten Nicht-Vokal, der auf einen Vokal folgt (ab $from).
     *
     * @param list<string> $c
     */
    private function afterVowelNonVowel(array $c, int $from): ?int
    {
        $n = count($c);
        $i = $from;
        while ($i < $n && !$this->isVowel($c[$i])) {
            $i++;
        }
        while ($i < $n && $this->isVowel($c[$i])) {
            $i++;
        }

        return $i < $n ? $i + 1 : null;
    }

    /**
     * Längstes passendes Suffix aus der Liste (ohne Rückfall auf kürzere).
     *
     * @param list<string> $suffixes
     */
    private function longest(string $w, array $suffixes): ?string
    {
        $best = null;
        foreach ($suffixes as $s) {
            if (str_ends_with($w, $s) && ($best === null || strlen($s) > strlen($best))) {
                $best = $s;
            }
        }

        return $best;
    }

    private function step1(string $w, int $p1): string
    {
        $s = $this->longest($w, ['em', 'ern', 'er', 'e', 'en', 'es', 's']);
        if ($s === null) {
            return $w;
        }
        $start = mb_strlen($w, 'UTF-8') - strlen($s);
        if ($start < $p1) {
            return $w;
        }
        $rest = mb_substr($w, 0, $start, 'UTF-8');

        if ($s === 's') {
            return $this->inGroup(self::S_ENDING, mb_substr($rest, -1, 1, 'UTF-8')) ? $rest : $w;
        }
        if (in_array($s, ['e', 'en', 'es'], true) && str_ends_with($rest, 'niss')) {
            return mb_substr($rest, 0, -1, 'UTF-8');
        }

        return $rest;
    }

    private function step2(string $w, int $p1): string
    {
        $s = $this->longest($w, ['en', 'er', 'est', 'st']);
        if ($s === null) {
            return $w;
        }
        $start = mb_strlen($w, 'UTF-8') - strlen($s);
        if ($start < $p1) {
            return $w;
        }
        $rest = mb_substr($w, 0, $start, 'UTF-8');
        if ($s === 'st') {
            // Gültiges st-Ende, davor mindestens drei Buchstaben.
            if (!$this->inGroup(self::ST_ENDING, mb_substr($rest, -1, 1, 'UTF-8')) || mb_strlen($rest, 'UTF-8') < 4) {
                return $w;
            }
        }

        return $rest;
    }

    private function step3(string $w, int $p1, int $p2): string
    {
        $s = $this->longest($w, ['end', 'ung', 'ig', 'ik', 'isch', 'lich', 'heit', 'keit']);
        if ($s === null) {
            return $w;
        }
        $start = mb_strlen($w, 'UTF-8') - strlen($s);
        if ($start < $p2) {
            return $w;
        }
        $rest = mb_substr($w, 0, $start, 'UTF-8');
        $restLen = $start;

        switch ($s) {
            case 'end':
            case 'ung':
                if (str_ends_with($rest, 'ig') && !str_ends_with($rest, 'eig') && $restLen - 2 >= $p2) {
                    return mb_substr($rest, 0, -2, 'UTF-8');
                }

                return $rest;
            case 'ig':
            case 'ik':
            case 'isch':
                return str_ends_with($rest, 'e') ? $w : $rest;
            case 'lich':
            case 'heit':
                foreach (['er', 'en'] as $e) {
                    if (str_ends_with($rest, $e)) {
                        return $restLen - 2 >= $p1 ? mb_substr($rest, 0, -2, 'UTF-8') : $rest;
                    }
                }

                return $rest;
            default: // keit
                foreach (['lich' => 4, 'ig' => 2] as $e => $l) {
                    if (str_ends_with($rest, $e)) {
                        return $restLen - $l >= $p2 ? mb_substr($rest, 0, -$l, 'UTF-8') : $rest;
                    }
                }

                return $rest;
        }
    }
}
