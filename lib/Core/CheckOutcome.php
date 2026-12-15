<?php

declare(strict_types=1);

namespace SeoAudit\Core;

final readonly class CheckOutcome
{
    public function __construct(
        public string $checkId,
        public Group $group,
        public int $weight,
        public Severity $worst,
    ) {
    }
}
