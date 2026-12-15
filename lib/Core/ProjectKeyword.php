<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** Ein Keyword der Projekt-Liste (Tabelle rex_seo_audit_keyword), ohne Bezug zu REDAXO. */
final readonly class ProjectKeyword
{
    /** @param list<string> $synonyms */
    public function __construct(
        public int $id,
        public string $keyword,
        public array $synonyms = [],
    ) {
    }
}
