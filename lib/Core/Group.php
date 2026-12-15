<?php

declare(strict_types=1);

namespace SeoAudit\Core;

enum Group: string
{
    case Meta = 'meta';
    case Index = 'index';
    case Content = 'content';
    case Media = 'media';
    case Keyword = 'keyword';
    case Readability = 'readability';
    case Geo = 'geo';

    public function area(): Area
    {
        return match ($this) {
            self::Meta, self::Index, self::Content, self::Media, self::Keyword => Area::Seo,
            self::Readability => Area::Readability,
            self::Geo => Area::Geo,
        };
    }
}
