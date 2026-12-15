<?php

declare(strict_types=1);

namespace SeoAudit\Core;

interface LinkResolver
{
    public function resolve(string $href): LinkTarget;
}
