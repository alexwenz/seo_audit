<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_path;
use SeoAudit\Core\Pdf\PdfInfo;
use SeoAudit\Core\Pdf\PdfInfoReader;
use SeoAudit\Core\PdfResolver;

/** Liest PDF-Titel direkt aus dem Medienpool-Ordner; kein Netzwerk. */
final class RexPdfResolver implements PdfResolver
{
    public const MAX_BYTES = 10_485_760;

    /** @var array<string, PdfInfo> */
    private array $cache = [];

    public function __construct(private readonly MediaUrlParser $parser)
    {
    }

    public function info(string $href): ?PdfInfo
    {
        $file = $this->parser->fileName($href);
        if ($file === null || strtolower(substr($file, -4)) !== '.pdf') {
            return null;
        }
        if (isset($this->cache[$file])) {
            return $this->cache[$file];
        }
        $path = rex_path::media($file);
        if (!is_file($path)) {
            return null;
        }
        $size = filesize($path);
        if ($size !== false && $size > self::MAX_BYTES) {
            return $this->cache[$file] = new PdfInfo(null, PdfInfo::TOO_LARGE);
        }
        // Lesegrenze auch gegen eine Datei, die zwischen Größenprüfung und Lesen wächst.
        $bytes = is_readable($path) ? file_get_contents($path, false, null, 0, self::MAX_BYTES + 1) : false;
        if ($bytes === false) {
            return $this->cache[$file] = new PdfInfo(null, PdfInfo::UNREADABLE);
        }

        return $this->cache[$file] = strlen($bytes) > self::MAX_BYTES ? new PdfInfo(null, PdfInfo::TOO_LARGE) : PdfInfoReader::fromBytes($bytes);
    }
}
