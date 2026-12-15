<?php

declare(strict_types=1);

namespace SeoAudit\Core\Html;

final readonly class Heading
{
    public function __construct(
        public int $level,
        public string $text,
        /** ID des Slices, in dessen Ausgabe die Überschrift steht (Slice-Markierung); null = außerhalb eines Slices. */
        public ?int $slice = null,
    ) {
    }
}
