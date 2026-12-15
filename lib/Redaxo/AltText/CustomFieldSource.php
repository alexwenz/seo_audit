<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\AltText;

use rex_media;
use SeoAudit\Core\MediaInfo;

/** Freie Feldnamen für Alt-Text und "dekorativ" (sprachunabhängig). */
final class CustomFieldSource implements AltTextSource
{
    public function __construct(
        private readonly string $altField,
        private readonly ?string $decorativeField = null,
    ) {
    }

    public function lookup(string $file, int $clang): ?MediaInfo
    {
        $media = rex_media::get($file);
        if ($media === null) {
            return null;
        }
        $alt = $this->altField !== '' && MediaColumns::has($this->altField) ? trim((string) $media->getValue($this->altField)) : '';
        $decorative = $this->decorativeField !== null && $this->decorativeField !== '' && MediaColumns::has($this->decorativeField)
            ? (bool) $media->getValue($this->decorativeField)
            : null;

        return new MediaInfo($media->getFileName(), $alt, $decorative, (string) $media->getTitle());
    }
}
