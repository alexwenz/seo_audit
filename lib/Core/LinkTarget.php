<?php

declare(strict_types=1);

namespace SeoAudit\Core;

final readonly class LinkTarget
{
    public function __construct(
        public LinkKind $kind,
        public ?string $host = null,
        public ?PageRef $page = null,
    ) {
    }
}
