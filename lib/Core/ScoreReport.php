<?php

declare(strict_types=1);

namespace SeoAudit\Core;

final readonly class ScoreReport
{
    /**
     * @param array{seo: ?int, readability: ?int, geo: ?int} $areas
     * @param array<string, CheckImpact> $impacts
     * @param list<string> $blockers checkIds der Prüfungen mit Blocker
     */
    public function __construct(
        public ?int $score,
        public array $areas,
        public array $impacts,
        public int $gain,
        public ?TopLever $top,
        public int $openCount,
        public array $blockers,
    ) {
    }
}
