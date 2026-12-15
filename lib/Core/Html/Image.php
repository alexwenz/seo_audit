<?php

declare(strict_types=1);

namespace SeoAudit\Core\Html;

final readonly class Image
{
    /** @param ?string $alt null = Attribut fehlt, '' = leer (Schmuckbild) */
    public function __construct(
        public string $src,
        public ?string $alt,
        public ?string $width,
        public ?string $height,
        public ?string $loading,
        /** Element oder Vorfahre trägt aria-hidden="true": für Screenreader nicht vorhanden. */
        public bool $ariaHidden = false,
        /** Nächste sichtbare Überschrift vor dem Bild im Geltungsbereich (höchstens 80 Zeichen). */
        public ?string $context = null,
        /** ID des Slices, in dessen Ausgabe das Bild steht (Slice-Markierung); null = außerhalb eines Slices. */
        public ?int $slice = null,
    ) {
    }
}
