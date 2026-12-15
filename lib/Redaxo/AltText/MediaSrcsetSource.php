<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\AltText;

use FriendsOfRedaxo\MediaSrcset\Media\AltText;
use rex_addon;
use rex_media;
use SeoAudit\Core\MediaInfo;

/**
 * Alt-Text so, wie media_srcset ihn auflöst (MediaPlace-JSON, dann
 * med_alt über metainfo_lang_fields). "dekorativ" ist unbekannt (null), wenn
 * weder med_json_data noch med_alt_decorative existiert.
 *
 * media_srcset liest med_alt nur über metainfo_lang_fields. Fehlt dieses
 * Addon, bleibt der Alt-Text dort leer, obwohl med_alt gefüllt ist. Dann
 * greift hier das einfache med_alt, damit kein falscher Fehler entsteht.
 */
final class MediaSrcsetSource implements AltTextSource
{
    public static function isAvailable(): bool
    {
        return rex_addon::get('media_srcset')->isAvailable() && class_exists(AltText::class);
    }

    public function lookup(string $file, int $clang): ?MediaInfo
    {
        $media = rex_media::get($file);
        if ($media === null) {
            return null;
        }
        $resolved = AltText::resolve($media, $clang);
        $alt = trim((string) $resolved['alt']);
        $isDecorative = (bool) $resolved['decorative'];
        if ($alt === '' && !$isDecorative && !rex_addon::get('metainfo_lang_fields')->isAvailable()) {
            $alt = MedAltSource::alt($media, $clang);
        }
        $known = MediaColumns::has('med_json_data') || MediaColumns::has(MedAltSource::DECORATIVE_FIELD);

        return new MediaInfo($media->getFileName(), $alt, $known ? $isDecorative : null, (string) $media->getTitle());
    }
}
