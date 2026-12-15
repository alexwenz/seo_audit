<?php

declare(strict_types=1);

namespace SeoAudit\Core\Text\Stemmer;

/**
 * Reduziert ein kleingeschriebenes Wort auf seinen Wortstamm.
 */
interface Stemmer
{
    public function stem(string $word): string;
}
