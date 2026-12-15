<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\AltText;

use SeoAudit\Core\MediaInfo;

/** Liefert Alt-Text und "dekorativ" einer Medienpool-Datei; null, wenn die Datei nicht im Medienpool ist. */
interface AltTextSource
{
    public function lookup(string $file, int $clang): ?MediaInfo;
}
