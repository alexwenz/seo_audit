<?php

declare(strict_types=1);

namespace SeoAudit\Core;

final readonly class PageSnapshot
{
    public function __construct(
        public string $url,
        public string $html,
        public int $httpStatus,
    ) {
    }
}
