<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text\Stemmer;

/**
 * Für Sprachen ohne Stemmer: das Wort bleibt, wie es ist.
 */
final class NullStemmer implements Stemmer
{
    public function stem(string $word): string
    {
        return $word;
    }
}
