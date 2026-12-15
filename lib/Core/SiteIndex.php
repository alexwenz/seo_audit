<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** Lookup of other pages on the site. Implementations exclude the current page and pages that are offline. */
interface SiteIndex
{
    /** @return list<PageRef> */
    public function pagesWithTitle(string $title): array;

    /** @return list<PageRef> */
    public function pagesWithDescription(string $description): array;

    /** @return list<PageRef> */
    public function pagesWithKeyword(string $keyword): array;
}
