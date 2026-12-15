<?php

declare(strict_types=1);

namespace SeoAudit\Core;

interface MediaResolver
{
    public function resolve(string $src): ?MediaInfo;
}
