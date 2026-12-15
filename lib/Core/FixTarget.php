<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** Identifies where a fix has to be made. Plain strings so they survive JSON. */
final class FixTarget
{
    public const SEO_META = 'seo_meta';
    public const ARTICLE_META = 'article_meta';
    public const CONTENT = 'content';

    public static function media(string $file): string
    {
        return "media:$file";
    }

    public static function article(int $id): string
    {
        return "article:$id";
    }
}
