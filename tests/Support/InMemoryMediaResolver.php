<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Support;

use SeoAudit\Core\MediaInfo;
use SeoAudit\Core\MediaResolver;

final class InMemoryMediaResolver implements MediaResolver
{
    /** @param array<string, MediaInfo> $bySrc */
    public function __construct(private readonly array $bySrc = [])
    {
    }

    public function resolve(string $src): ?MediaInfo
    {
        return $this->bySrc[$src] ?? null;
    }
}
