<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text;

use SeoAudit\Core\Text\Stemmer\EnglishStemmer;
use SeoAudit\Core\Text\Stemmer\GermanStemmer;
use SeoAudit\Core\Text\Stemmer\NullStemmer;
use SeoAudit\Core\Text\Stemmer\Stemmer;

/**
 * Gleicht ein Fokus-Keyword (und Synonyme) mit einem Text ab.
 *
 * Regel je Keyword-Wort K (Stamm Ks, Kleinschreibung Kw) gegen Text-Wort T
 * (Stamm Ts, Tw):
 *  - Ts = Ks: Treffer.
 *  - Ks hat mindestens 5 Zeichen: Treffer, wenn Ts den Stamm Ks enthält
 *    (Komposita wie "Schwangerschaftsdiabetes", Ableitungen wie "diabetischen").
 *  - Ks kürzer: Treffer nur, wenn Tw mit Kw beginnt und Kw mindestens drei
 *    Zeichen hat ("Eisen" trifft "Eisenmangel", aber nicht "Preis" oder "Reise").
 *  - Stoppwörter (der, und, in, the, of ...) müssen als ganzes Wort vorkommen,
 *    damit "der" nicht in "oder" oder "andere" trifft.
 * Bindestrich-Wörter werden in Teile zerlegt (Keyword wie Text); im Text gilt
 * zusätzlich die zusammengezogene Form ("Myo-Inositol" trifft "Myoinositol").
 * Ein Keyword aus mehreren Wörtern trifft, wenn alle Wörter im selben Satz
 * stehen (Satzgrenzen: . ! ? und Zeilenumbruch).
 *
 * Bekannte Fehlschläge (kein Treffer, obwohl ein Mensch einen sähe): kurze
 * Stämme nur als Wortanfang ("Öl" in "Olivenöl"), unregelmäßige Formen
 * ("Zyklus" und "Zyklen"), Zusätze am Wortende ("Vitamin D" und "Vitamin D3").
 * Das ist bewusst: lieber ein Treffer zu wenig als ein falscher.
 *
 * Text und Keyword werden als bereits decodierter Klartext erwartet (DOM-Text
 * bzw. Formularfeld) und deshalb nur mit TextNormalizer::clean() behandelt,
 * nicht mit normalize(): Ein Text, der wörtlich "&amp;" enthält, soll so
 * bleiben.
 */
final class KeywordMatcher
{
    private const MIN_STEM_CONTAINMENT = 5;
    private const MIN_PREFIX_LENGTH = 3;

    private const STOPWORDS = [
        'de' => [
            'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einer', 'eines', 'einem', 'einen',
            'und', 'oder', 'in', 'im', 'ins', 'am', 'an', 'auf', 'für', 'mit', 'von', 'vom', 'zu', 'zum',
            'zur', 'bei', 'nach', 'aus',
        ],
        'en' => ['the', 'a', 'an', 'of', 'in', 'on', 'for', 'with', 'and', 'or', 'to', 'at', 'by', 'from'],
    ];

    private readonly Stemmer $stemmer;

    /** @var list<string> */
    private readonly array $stopwords;

    /** @var array<string,string> */
    private array $stemCache = [];

    public function __construct(string $language)
    {
        $code = strtolower(substr($language, 0, 2));
        $this->stemmer = match ($code) {
            'de' => new GermanStemmer(),
            'en' => new EnglishStemmer(),
            default => new NullStemmer(),
        };
        $this->stopwords = self::STOPWORDS[$code] ?? [];
    }

    /**
     * @param list<string> $synonyms
     */
    public function contains(string $text, string $keyword, array $synonyms = []): bool
    {
        return $this->countSentences($text, $keyword, $synonyms, true) > 0;
    }

    /**
     * Zählt die Sätze, in denen das Keyword oder ein Synonym vorkommt.
     *
     * @param list<string> $synonyms
     */
    public function count(string $text, string $keyword, array $synonyms = []): int
    {
        return $this->countSentences($text, $keyword, $synonyms, false);
    }

    /**
     * @param list<string> $synonyms
     */
    private function countSentences(string $text, string $keyword, array $synonyms, bool $stopAtFirst): int
    {
        $terms = [];
        foreach ([$keyword, ...$synonyms] as $term) {
            $words = $this->keywordWords($term);
            if ($words !== []) {
                $terms[] = $words;
            }
        }
        if ($terms === []) {
            return 0;
        }

        $sentences = preg_split('/[.!?\r\n]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($sentences === false) {
            return 0;
        }

        $hits = 0;
        foreach ($sentences as $sentence) {
            $textWords = $this->textWords($sentence);
            if ($textWords === []) {
                continue;
            }
            foreach ($terms as $words) {
                if ($this->sentenceMatches($textWords, $words)) {
                    $hits++;
                    if ($stopAtFirst) {
                        return $hits;
                    }
                    break;
                }
            }
        }

        return $hits;
    }

    /**
     * @return list<array{stem:string,raw:string,stop:bool}>
     */
    private function keywordWords(string $s): array
    {
        $out = [];
        foreach (Tokenizer::words(TextNormalizer::clean($s)) as $token) {
            foreach (explode('-', $token) as $part) {
                if ($part !== '') {
                    $out[] = [
                        'stem' => $this->stem($part),
                        'raw' => $part,
                        'stop' => in_array($part, $this->stopwords, true),
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * @return list<array{stem:string,raw:string}>
     */
    private function textWords(string $s): array
    {
        $out = [];
        foreach (Tokenizer::words(TextNormalizer::clean($s)) as $token) {
            $variants = explode('-', $token);
            if (count($variants) > 1) {
                $variants[] = str_replace('-', '', $token);
            }
            foreach ($variants as $part) {
                if ($part !== '') {
                    $out[] = ['stem' => $this->stem($part), 'raw' => $part];
                }
            }
        }

        return $out;
    }

    private function stem(string $word): string
    {
        return $this->stemCache[$word] ??= $this->stemmer->stem($word);
    }

    /**
     * @param list<array{stem:string,raw:string}> $textWords
     * @param list<array{stem:string,raw:string,stop:bool}> $needles
     */
    private function sentenceMatches(array $textWords, array $needles): bool
    {
        foreach ($needles as $needle) {
            $found = false;
            foreach ($textWords as $word) {
                if ($this->wordMatches($word, $needle)) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{stem:string,raw:string} $t
     * @param array{stem:string,raw:string,stop:bool} $k
     */
    private function wordMatches(array $t, array $k): bool
    {
        if ($k['stop']) {
            return $t['raw'] === $k['raw'];
        }
        if ($t['stem'] === $k['stem']) {
            return true;
        }
        if (mb_strlen($k['stem'], 'UTF-8') >= self::MIN_STEM_CONTAINMENT) {
            return str_contains($t['stem'], $k['stem']);
        }

        return mb_strlen($k['raw'], 'UTF-8') >= self::MIN_PREFIX_LENGTH && str_starts_with($t['raw'], $k['raw']);
    }
}
