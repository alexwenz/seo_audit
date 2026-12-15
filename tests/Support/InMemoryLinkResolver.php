<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Support;

use SeoAudit\Core\LinkKind;
use SeoAudit\Core\LinkResolver;
use SeoAudit\Core\LinkTarget;

final class InMemoryLinkResolver implements LinkResolver
{
    /** @param array<string, LinkTarget> $byHref */
    public function __construct(private readonly array $byHref = [])
    {
    }

    public function resolve(string $href): LinkTarget
    {
        return $this->byHref[$href] ?? new LinkTarget(LinkKind::External);
    }
}
