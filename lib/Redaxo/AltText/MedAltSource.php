<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\AltText;

use FriendsOfRedaxo\MetaInfoLangFields\MetainfoLangHelper;
use rex_addon;
use rex_media;
use SeoAudit\Core\MediaInfo;

/**
 * Metainfo-Feld med_alt, mit metainfo_lang_fields je Sprache.
 * "dekorativ" aus med_alt_decorative; fehlt die Spalte, ist es unbekannt (null).
 */
final class MedAltSource implements AltTextSource
{
    public const ALT_FIELD = 'med_alt';
    public const DECORATIVE_FIELD = 'med_alt_decorative';

    public function lookup(string $file, int $clang): ?MediaInfo
    {
        $media = rex_media::get($file);
        if ($media === null) {
            return null;
        }

        return new MediaInfo($media->getFileName(), self::alt($media, $clang), self::decorative($media), (string) $media->getTitle());
    }

    public static function alt(rex_media $media, int $clang): string
    {
        if (!MediaColumns::has(self::ALT_FIELD)) {
            return '';
        }
        if (rex_addon::get('metainfo_lang_fields')->isAvailable() && class_exists(MetainfoLangHelper::class)) {
            return trim((string) MetainfoLangHelper::getMediaValue($media, self::ALT_FIELD, $clang));
        }

        return trim((string) $media->getValue(self::ALT_FIELD));
    }

    private static function decorative(rex_media $media): ?bool
    {
        return MediaColumns::has(self::DECORATIVE_FIELD) ? (bool) $media->getValue(self::DECORATIVE_FIELD) : null;
    }
}
