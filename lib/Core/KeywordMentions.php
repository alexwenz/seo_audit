<?php

declare(strict_types=1);

namespace SeoAudit\Core;

use SeoAudit\Core\Text\KeywordMatcher;

/** Findet, welche Projekt-Keywords (oder Synonyme) ein Text erwähnt. */
final class KeywordMentions
{
    /**
     * @param list<ProjectKeyword> $keywords
     * @return list<int> IDs der erwähnten Keywords, in der Reihenfolge der Liste
     */
    public static function find(string $text, array $keywords, KeywordMatcher $m): array
    {
        $ids = [];
        foreach ($keywords as $keyword) {
            if ($m->contains($text, $keyword->keyword, $keyword->synonyms)) {
                $ids[] = $keyword->id;
            }
        }

        return $ids;
    }
}
