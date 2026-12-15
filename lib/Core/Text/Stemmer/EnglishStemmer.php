<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text\Stemmer;

/**
 * Port des Snowball-Algorithmus (English, "Porter2"), https://snowballstem.org, BSD-3-Clause.
 * Copyright (c) 2001, Dr Martin Porter; Copyright (c) 2002, Richard Boulton
 *
 * Eigene Umsetzung nach der öffentlichen Algorithmusbeschreibung, ohne
 * Fremdcode. Arbeitet auf ASCII-Kleinbuchstaben; andere Bytes (z. B. Umlaute)
 * zählen als Nicht-Vokale und bleiben unverändert.
 */
final class EnglishStemmer implements Stemmer
{
    private const EXCEPTIONS = [
        'skis' => 'ski', 'skies' => 'sky', 'dying' => 'die', 'lying' => 'lie', 'tying' => 'tie',
        'idly' => 'idl', 'gently' => 'gentl', 'ugly' => 'ugli', 'early' => 'earli', 'only' => 'onli',
        'singly' => 'singl',
        'sky' => 'sky', 'news' => 'news', 'howe' => 'howe', 'atlas' => 'atlas', 'cosmos' => 'cosmos',
        'bias' => 'bias', 'andes' => 'andes',
    ];

    private const STOP_AFTER_1A = [
        'inning', 'outing', 'canning', 'herring', 'earring', 'proceed', 'exceed', 'succeed',
    ];

    private const STEP2 = [
        'tional' => 'tion', 'enci' => 'ence', 'anci' => 'ance', 'abli' => 'able', 'entli' => 'ent',
        'izer' => 'ize', 'ization' => 'ize', 'ational' => 'ate', 'ation' => 'ate', 'ator' => 'ate',
        'alism' => 'al', 'aliti' => 'al', 'alli' => 'al', 'fulness' => 'ful', 'ousli' => 'ous',
        'ousness' => 'ous', 'iveness' => 'ive', 'iviti' => 'ive', 'biliti' => 'ble', 'bli' => 'ble',
        'fulli' => 'ful', 'lessli' => 'less',
    ];

    private const STEP3 = [
        'tional' => 'tion', 'ational' => 'ate', 'alize' => 'al', 'icate' => 'ic', 'iciti' => 'ic',
        'ical' => 'ic', 'ful' => '', 'ness' => '',
    ];

    private const STEP4 = [
        'al', 'ance', 'ence', 'er', 'ic', 'able', 'ible', 'ant', 'ement', 'ment', 'ent', 'ism',
        'ate', 'iti', 'ous', 'ive', 'ize',
    ];

    public function stem(string $word): string
    {
        $w = strtolower($word);
        if (isset(self::EXCEPTIONS[$w])) {
            return self::EXCEPTIONS[$w];
        }
        if (strlen($w) < 3) {
            return $w;
        }

        // Prelude: führenden Apostroph entfernen, y am Anfang oder nach Vokal wird Y.
        if ($w[0] === "'") {
            $w = substr($w, 1);
        }
        if ($w !== '' && $w[0] === 'y') {
            $w[0] = 'Y';
        }
        for ($i = 1, $n = strlen($w); $i < $n; $i++) {
            if ($w[$i] === 'y' && $this->isVowel($w[$i - 1])) {
                $w[$i] = 'Y';
            }
        }

        [$p1, $p2] = $this->regions($w);

        $w = $this->step0($w);
        $w = $this->step1a($w);
        if (!in_array($w, self::STOP_AFTER_1A, true)) {
            $w = $this->step1b($w, $p1);
            $w = $this->step1c($w);
            $w = $this->step2($w, $p1);
            $w = $this->step3($w, $p1, $p2);
            $w = $this->step4($w, $p2);
            $w = $this->step5($w, $p1, $p2);
        }

        return str_replace('Y', 'y', $w);
    }

    private function isVowel(string $c): bool
    {
        return $c !== '' && strpos('aeiouy', $c) !== false;
    }

    /**
     * @return array{0:int,1:int}
     */
    private function regions(string $w): array
    {
        $n = strlen($w);
        $start = null;
        foreach (['gener', 'commun', 'arsen'] as $prefix) {
            if (str_starts_with($w, $prefix)) {
                $start = strlen($prefix);
                break;
            }
        }
        $p1 = ($start ?? $this->afterVowelNonVowel($w, 0)) ?? $n;
        $p2 = $this->afterVowelNonVowel($w, $p1) ?? $n;

        return [$p1, $p2];
    }

    private function afterVowelNonVowel(string $w, int $from): ?int
    {
        $n = strlen($w);
        $i = $from;
        while ($i < $n && !$this->isVowel($w[$i])) {
            $i++;
        }
        while ($i < $n && $this->isVowel($w[$i])) {
            $i++;
        }

        return $i < $n ? $i + 1 : null;
    }

    /**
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

    /**
     * Endet das Wort auf eine kurze Silbe?
     */
    private function endsShortSyllable(string $w): bool
    {
        $n = strlen($w);
        if ($n >= 3) {
            $a = $w[$n - 3];
            $b = $w[$n - 2];
            $c = $w[$n - 1];
            if (!$this->isVowel($a) && $this->isVowel($b) && !$this->isVowel($c) && !in_array($c, ['w', 'x', 'Y'], true)) {
                return true;
            }
        }

        return $n === 2 && $this->isVowel($w[0]) && !$this->isVowel($w[1]);
    }

    private function step0(string $w): string
    {
        $s = $this->longest($w, ["'", "'s", "'s'"]);

        return $s === null ? $w : substr($w, 0, -strlen($s));
    }

    private function step1a(string $w): string
    {
        $s = $this->longest($w, ['sses', 'ied', 'ies', 's', 'us', 'ss']);
        if ($s === null) {
            return $w;
        }
        $rest = substr($w, 0, -strlen($s));

        switch ($s) {
            case 'sses':
                return $rest . 'ss';
            case 'ied':
            case 'ies':
                return $rest . (strlen($rest) >= 2 ? 'i' : 'ie');
            case 's':
                // Ein Vokal davor, aber nicht unmittelbar vor dem s.
                $before = substr($rest, 0, -1);
                for ($i = 0, $n = strlen($before); $i < $n; $i++) {
                    if ($this->isVowel($before[$i])) {
                        return $rest;
                    }
                }

                return $w;
            default:
                return $w;
        }
    }

    private function hasVowel(string $s): bool
    {
        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            if ($this->isVowel($s[$i])) {
                return true;
            }
        }

        return false;
    }

    private function step1b(string $w, int $p1): string
    {
        $s = $this->longest($w, ['eed', 'eedly', 'ed', 'edly', 'ing', 'ingly']);
        if ($s === null) {
            return $w;
        }
        $start = strlen($w) - strlen($s);
        $rest = substr($w, 0, $start);
        if ($s === 'eed' || $s === 'eedly') {
            return $start >= $p1 ? $rest . 'ee' : $w;
        }
        if (!$this->hasVowel($rest)) {
            return $w;
        }
        if (str_ends_with($rest, 'at') || str_ends_with($rest, 'bl') || str_ends_with($rest, 'iz')) {
            return $rest . 'e';
        }
        foreach (['bb', 'dd', 'ff', 'gg', 'mm', 'nn', 'pp', 'rr', 'tt'] as $double) {
            if (str_ends_with($rest, $double)) {
                return substr($rest, 0, -1);
            }
        }
        if ($p1 >= strlen($rest) && $this->endsShortSyllable($rest)) {
            return $rest . 'e';
        }

        return $rest;
    }

    private function step1c(string $w): string
    {
        $n = strlen($w);
        if ($n >= 3 && ($w[$n - 1] === 'y' || $w[$n - 1] === 'Y') && !$this->isVowel($w[$n - 2])) {
            return substr($w, 0, -1) . 'i';
        }

        return $w;
    }

    private function step2(string $w, int $p1): string
    {
        $s = $this->longest($w, [...array_keys(self::STEP2), 'ogi', 'li']);
        if ($s === null) {
            return $w;
        }
        $start = strlen($w) - strlen($s);
        if ($start < $p1) {
            return $w;
        }
        $rest = substr($w, 0, $start);
        if ($s === 'ogi') {
            return str_ends_with($rest, 'l') ? $rest . 'og' : $w;
        }
        if ($s === 'li') {
            return ($rest !== '' && strpos('cdeghkmnrt', $rest[-1]) !== false) ? $rest : $w;
        }

        return $rest . self::STEP2[$s];
    }

    private function step3(string $w, int $p1, int $p2): string
    {
        $s = $this->longest($w, [...array_keys(self::STEP3), 'ative']);
        if ($s === null) {
            return $w;
        }
        $start = strlen($w) - strlen($s);
        if ($start < $p1) {
            return $w;
        }
        $rest = substr($w, 0, $start);
        if ($s === 'ative') {
            return $start >= $p2 ? $rest : $w;
        }

        return $rest . self::STEP3[$s];
    }

    private function step4(string $w, int $p2): string
    {
        $s = $this->longest($w, [...self::STEP4, 'ion']);
        if ($s === null) {
            return $w;
        }
        $start = strlen($w) - strlen($s);
        if ($start < $p2) {
            return $w;
        }
        $rest = substr($w, 0, $start);
        if ($s === 'ion') {
            return ($rest !== '' && ($rest[-1] === 's' || $rest[-1] === 't')) ? $rest : $w;
        }

        return $rest;
    }

    private function step5(string $w, int $p1, int $p2): string
    {
        $n = strlen($w);
        if ($n === 0) {
            return $w;
        }
        $last = $w[$n - 1];
        if ($last === 'e') {
            $start = $n - 1;
            $rest = substr($w, 0, $start);
            if ($start >= $p2 || ($start >= $p1 && !$this->endsShortSyllable($rest))) {
                return $rest;
            }
        } elseif ($last === 'l') {
            $start = $n - 1;
            if ($start >= $p2 && $n >= 2 && $w[$n - 2] === 'l') {
                return substr($w, 0, -1);
            }
        }

        return $w;
    }
}
