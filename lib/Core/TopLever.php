<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** Die Prüfung mit dem größten Hebel samt ihrer häufigsten Meldung. */
final readonly class TopLever
{
    public function __construct(
        public string $checkId,
        public string $messageKey,
        public int $count,
        public int $impact,
    ) {
    }
}
