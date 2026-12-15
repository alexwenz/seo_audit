<?php

declare(strict_types=1);

namespace SeoAudit\Core;

use SeoAudit\Core\Pdf\PdfInfo;

interface PdfResolver
{
    /** null: keine lokale Medienpool-Datei, es gibt nichts zu prüfen. */
    public function info(string $href): ?PdfInfo;
}
