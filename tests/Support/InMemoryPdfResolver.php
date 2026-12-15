<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Support;

use SeoAudit\Core\Pdf\PdfInfo;
use SeoAudit\Core\PdfResolver;

/** PDF-Auskunft aus einer festen Liste Adresse => PdfInfo; unbekannte Adressen sind nicht lokal. */
final class InMemoryPdfResolver implements PdfResolver
{
    /** @param array<string, PdfInfo> $map */
    public function __construct(private readonly array $map = [])
    {
    }

    public function info(string $href): ?PdfInfo
    {
        return $this->map[$href] ?? null;
    }
}
