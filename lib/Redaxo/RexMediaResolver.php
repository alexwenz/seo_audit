<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use SeoAudit\Core\MediaInfo;
use SeoAudit\Core\MediaResolver;
use SeoAudit\Redaxo\AltText\AltTextSource;
use SeoAudit\Redaxo\AltText\CustomFieldSource;
use SeoAudit\Redaxo\AltText\MedAltSource;
use SeoAudit\Redaxo\AltText\MediaSrcsetSource;

/** Ordnet Bild- und Linkadressen einer Medienpool-Datei zu und liest deren Alt-Text. */
final class RexMediaResolver implements MediaResolver
{
    /** @var array<string, ?MediaInfo> */
    private array $cache = [];

    public function __construct(
        private readonly MediaUrlParser $parser,
        private readonly AltTextSource $source,
        private readonly int $clang,
    ) {
    }

    public function resolve(string $src): ?MediaInfo
    {
        if (array_key_exists($src, $this->cache)) {
            return $this->cache[$src];
        }
        $file = $this->parser->fileName($src);

        return $this->cache[$src] = $file === null ? null : $this->source->lookup($file, $this->clang);
    }

    /** Quelle laut Einstellung alt_source; Default media_srcset, wenn verfügbar, sonst med_alt. */
    public static function sourceFromSettings(): AltTextSource
    {
        $choice = Settings::string('alt_source');
        if ($choice === 'custom' && Settings::string('alt_field') !== '') {
            $decorative = Settings::string('alt_decorative_field');

            return new CustomFieldSource(Settings::string('alt_field'), $decorative !== '' ? $decorative : null);
        }
        if ($choice === 'med_alt') {
            return new MedAltSource();
        }
        if (($choice === 'media_srcset' || $choice === '' || $choice === 'custom') && MediaSrcsetSource::isAvailable()) {
            return new MediaSrcsetSource();
        }

        return new MedAltSource();
    }
}
