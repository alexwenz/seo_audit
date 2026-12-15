<?php

declare(strict_types=1);

namespace SeoAudit\Core;

final readonly class AuditResult
{
    /**
     * @param list<Finding> $findings
     * @param array<string, string> $lights keys seo, readability, geo; values red|yellow|green|grey
     * @param list<string> $mediaFiles file names of resolved images in the main area
     * @param list<int> $mentions IDs der Projekt-Keywords, die im Hauptinhalt vorkommen
     * @param list<int> $linkedArticles Artikel-IDs der internen Online-Links im Hauptinhalt
     * @param bool $coverageComplete false, wenn Erwähnungen oder Links nicht ermittelt werden konnten
     */
    public function __construct(
        public array $findings,
        public array $lights,
        public ?int $score,
        public ?string $title,
        public ?string $description,
        public array $mediaFiles,
        public array $mentions = [],
        public array $linkedArticles = [],
        public bool $coverageComplete = true,
        public ?ScoreReport $report = null,
    ) {
    }
}
