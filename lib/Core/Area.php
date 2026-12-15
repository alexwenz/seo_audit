<?php

declare(strict_types=1);

namespace SeoAudit\Core;

enum Area: string
{
    case Seo = 'seo';
    case Readability = 'readability';
    case Geo = 'geo';
}
