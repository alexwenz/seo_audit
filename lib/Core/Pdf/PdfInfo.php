<?php

declare(strict_types=1);

namespace SeoAudit\Core\Pdf;

/** Was sich ohne PDF-Bibliothek über den Titel einer PDF-Datei sagen lässt. */
final readonly class PdfInfo
{
    public const OK = 'ok';
    public const ENCRYPTED = 'encrypted';
    public const UNREADABLE = 'unreadable';
    public const TOO_LARGE = 'too_large';

    /** @param self::OK|self::ENCRYPTED|self::UNREADABLE|self::TOO_LARGE $status */
    public function __construct(public ?string $title, public string $status = self::OK)
    {
    }
}
