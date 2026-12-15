<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Support;

use SeoAudit\Core\PageRef;
use SeoAudit\Core\SiteIndex;

final class InMemorySiteIndex implements SiteIndex
{
    /**
     * @param array<string, list<PageRef>> $titles
     * @param array<string, list<PageRef>> $descriptions
     * @param array<string, list<PageRef>> $keywords
     */
    public function __construct(
        private readonly array $titles = [],
        private readonly array $descriptions = [],
        private readonly array $keywords = [],
    ) {
    }

    public function pagesWithTitle(string $title): array
    {
        return $this->titles[$title] ?? [];
    }

    public function pagesWithDescription(string $description): array
    {
        return $this->descriptions[$description] ?? [];
    }

    public function pagesWithKeyword(string $keyword): array
    {
        return $this->keywords[$keyword] ?? [];
    }
}
