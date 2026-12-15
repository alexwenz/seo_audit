<?php

declare(strict_types=1);

namespace SeoAudit\Core;

final readonly class MediaInfo
{
    /**
     * @param ?bool $decorative null means the media has no "decorative" field
     */
    public function __construct(
        public string $fileName,
        public string $alt,
        public ?bool $decorative,
        public string $title,
    ) {
    }
}
