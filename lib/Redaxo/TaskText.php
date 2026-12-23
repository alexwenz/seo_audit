<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Was in der Aufgabenliste unter dem Etikett einer Zeile steht: der betroffene Text der Seite, sonst der erste
 * Satz der Meldung, wenn er etwas über genau diese Seite sagt. Rein, ohne REDAXO.
 *
 * @phpstan-type Detail array{quote: string, place: string, sentence: string}
 */
final class TaskText
{
    public const MAX = 120;
    /** Grenzwerte stehen in jeder Meldung gleich und sagen nichts über die Seite. */
    private const LIMITS = ['min', 'max'];

    /**
     * @param string $locator Fundstelle: Text der Seite, Adresse, Datei oder Sprachcodes; leer ohne
     * @param array<string, scalar|null> $params Werte der Meldung
     * @param string $message Meldung als Klartext
     * @param string $label steht schon in der Zeile (Seite oder Datei)
     * @return Detail quote: wörtlich von der Seite; place: Adresse, Datei oder Sprachcodes; sentence: sonst
     */
    public static function detail(string $locator, array $params, string $message, string $label, string $locale): array
    {
        $locator = self::clean($locator);
        $text = self::clean((string) ($params['text'] ?? $params['alt'] ?? ''));
        $isPlace = self::isPlace($locator);
        $quote = $text !== '' ? $text : ($isPlace ? '' : $locator);
        $place = $isPlace && $locator !== $quote && $locator !== $label ? $locator : '';
        $sentence = '';
        if ($quote === '' && $place === '') {
            $first = Display::firstSentence($message, self::MAX, $locale);
            foreach (array_diff_key($params, array_flip(self::LIMITS)) as $value) {
                $shown = Display::number((string) $value, $locale);
                if ($shown !== '' && str_contains($first, $shown) && !str_contains($label, $shown)) {
                    $sentence = $first;
                    break;
                }
            }
        }

        return ['quote' => Display::cut($quote, self::MAX), 'place' => Display::cut($place, self::MAX), 'sentence' => $sentence];
    }

    /** Gewinn je Seite, gerundet; 0 heißt: zu klein zum Nennen. */
    public static function perPage(int $impact, int $pages): int
    {
        return $pages > 0 ? (int) round(max(0, $impact) / $pages) : 0;
    }

    /** Adresse, Datei oder eine Liste von Sprachcodes, also kein Text, den man auf der Seite liest. */
    private static function isPlace(string $value): bool
    {
        return preg_match('~^(?:\S*[/.#]\S*|[a-z]{2,3}(?:[-_]\w+)?(?:, ?[a-z]{2,3}(?:[-_]\w+)?)*)$~u', $value) === 1;
    }

    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
