<?php

declare(strict_types=1);

namespace SeoAudit\Core\Html;

final readonly class Link
{
    public function __construct(
        public string $href,
        public string $text,
        /** Nächste sichtbare Überschrift vor dem Link im Geltungsbereich (höchstens 80 Zeichen). */
        public ?string $context = null,
        /** ID des Slices, in dessen Ausgabe der Link steht (Slice-Markierung); null = außerhalb eines Slices. */
        public ?int $slice = null,
    ) {
    }
}
